<?php
require_once __DIR__ . '/../../config/config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/modules/cart/index.php');
}

$pengguna_id = $_SESSION['pengguna_id'];

try {
    midtrans_expire_stale_orders($pdo, null, 5);
} catch (Throwable $e) {
    error_log('[MIDTRANS] expire_stale_orders gagal: ' . $e->getMessage());
}

$stmt = $pdo->prepare("SELECT c.*, p.nama_produk, p.harga_jual, p.harga_beli, p.stok
    FROM keranjang c JOIN produk p ON c.produk_id = p.id WHERE c.pengguna_id = ?");
$stmt->execute([$pengguna_id]);
$items = $stmt->fetchAll();

if (empty($items)) {
    redirect(BASE_URL . '/modules/cart/index.php');
}

foreach ($items as $it) {
    if ($it['stok'] < $it['kuantitas']) {
        set_flash('danger', 'Stok "' . $it['nama_produk'] . '" tidak mencukupi (sisa ' . $it['stok'] . ').');
        redirect(BASE_URL . '/modules/cart/index.php');
    }
}

$metode = $_POST['metode_pembayaran'] ?? 'online';
if (!in_array($metode, ['online', 'COD'], true)) {
    $metode = 'online';
}
$isOnline = ($metode === 'online');

if ($metode === 'COD') {
    $statusPesanan    = 'diproses';
    $statusPembayaran = 'cod';
} else {
    $statusPesanan    = 'menunggu_pembayaran';
    $statusPembayaran = 'belum_lunas';
}

$subtotal = 0;
foreach ($items as $it) {
    $subtotal += $it['harga_jual'] * $it['kuantitas'];
}

$kodePromo = trim($_POST['kode_promo'] ?? '');
$potongan = 0;
$promo = null;
if ($kodePromo !== '') {
    $stmtPromo = $pdo->prepare("SELECT * FROM promo WHERE kode_promo = ? AND status='aktif' AND CURDATE() BETWEEN tanggal_mulai AND tanggal_berakhir");
    $stmtPromo->execute([$kodePromo]);
    $promo = $stmtPromo->fetch();
    if ($promo && $subtotal >= $promo['minimal_belanja']) {
        $potongan = hitung_potongan_promo($promo, $subtotal);
    } else {
        $kodePromo = null;
    }
}

$ongkir = ONGKIR_DEFAULT;
$totalBayar = $subtotal - $potongan + $ongkir;
$noPesanan = generate_no_pesanan();

$stmtUser = $pdo->prepare("SELECT nama_lengkap, email, no_telp FROM pengguna WHERE id = ?");
$stmtUser->execute([$pengguna_id]);
$user = $stmtUser->fetch();

$orderIdMidtrans = $isOnline ? midtrans_make_order_id($noPesanan) : null;

try {
    $pdo->beginTransaction();

    $stmtPesanan = $pdo->prepare("INSERT INTO pesanan
        (no_pesanan, pengguna_id, total_belanja, kode_promo, potongan_promo, ongkir, total_bayar,
         metode_pembayaran, status_pembayaran, status_pesanan, status_midtrans, order_id_midtrans,
         nama_penerima, no_telp_penerima, alamat_pengiriman, catatan)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmtPesanan->execute([
        $noPesanan, $pengguna_id, $subtotal, $kodePromo, $potongan, $ongkir, $totalBayar,
        $metode, $statusPembayaran, $statusPesanan, ($isOnline ? 'pending' : null), $orderIdMidtrans,
        clean($_POST['nama_penerima']), clean($_POST['no_telp_penerima']),
        clean($_POST['alamat_pengiriman']), clean($_POST['catatan'] ?? '')
    ]);

    $pesanan_id = $pdo->lastInsertId();

    $stmtDetail = $pdo->prepare("INSERT INTO detail_pesanan
        (pesanan_id, produk_id, kuantitas, harga_satuan, hpp_satuan, subtotal) VALUES (?,?,?,?,?,?)");

    $stmtUpdateStok = $pdo->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND stok >= ?");

    $stmtMutasi = $pdo->prepare("INSERT INTO mutasi_stok
        (produk_id, jenis_mutasi, jumlah, stok_sebelum, stok_sesudah, nomor_referensi, keterangan, pengguna_id)
        VALUES (?, 'keluar_penjualan', ?, ?, ?, ?, ?, ?)");

    foreach ($items as $it) {
        $stmtDetail->execute([
            $pesanan_id, $it['produk_id'], $it['kuantitas'],
            $it['harga_jual'], $it['harga_beli'], $it['harga_jual'] * $it['kuantitas']
        ]);

        $stokSebelum = $it['stok'];
        $stokSesudah = $stokSebelum - $it['kuantitas'];
        $stmtUpdateStok->execute([$it['kuantitas'], $it['produk_id'], $it['kuantitas']]);
        if ($stmtUpdateStok->rowCount() === 0) {
            throw new Exception('Stok "' . $it['nama_produk'] . '" tidak mencukupi.');
        }

        $keterangan = $isOnline
            ? 'Penjualan online (menunggu pembayaran Midtrans)'
            : 'Penjualan online COD (sedang diproses)';
        $stmtMutasi->execute([
            $it['produk_id'], $it['kuantitas'], $stokSebelum, $stokSesudah,
            $noPesanan, $keterangan, $pengguna_id
        ]);
    }

    if ($isOnline) {
        $itemsMidtrans = [];
        foreach ($items as $it) {
            $itemsMidtrans[] = [
                'id'       => 'P' . $it['produk_id'],
                'price'    => (int) round($it['harga_jual']),
                'quantity' => (int) $it['kuantitas'],
                'name'     => mb_substr($it['nama_produk'], 0, 50),
            ];
        }
        if ($potongan > 0) {
            $itemsMidtrans[] = [
                'id'       => 'PROMO',
                'price'    => -((int) round($potongan)),
                'quantity' => 1,
                'name'     => mb_substr('Potongan Promo ' . $kodePromo, 0, 50),
            ];
        }
        $itemsMidtrans[] = [
            'id'       => 'ONGKIR',
            'price'    => (int) $ongkir,
            'quantity' => 1,
            'name'     => 'Ongkos Kirim',
        ];

        $params = midtrans_build_snap_params(
            $orderIdMidtrans,
            (int) round($totalBayar),
            $itemsMidtrans,
            [
                'nama'  => mb_substr(trim($_POST['nama_penerima'] ?? $user['nama_lengkap']), 0, 100),
                'email' => $user['email'],
                'telp'  => trim($_POST['no_telp_penerima'] ?? $user['no_telp']),
            ]
        );

        $snap = midtrans_create_snap_token($params);

        $pdo->prepare("UPDATE pesanan SET snap_token = ? WHERE id = ?")
            ->execute([$snap['token'], $pesanan_id]);
    }

    $pdo->prepare("DELETE FROM keranjang WHERE pengguna_id = ?")->execute([$pengguna_id]);

    $pdo->commit();

    if ($isOnline) {
        redirect(BASE_URL . '/modules/checkout/bayar.php?id=' . $pesanan_id);
    }

    set_flash('success', "Pesanan COD berhasil dibuat dengan nomor $noPesanan dan sedang diproses.");
    redirect(BASE_URL . '/modules/akun/riwayat_pesanan.php');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die('<h3>ERROR CHECKOUT:</h3><pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()) . '</pre>');
}