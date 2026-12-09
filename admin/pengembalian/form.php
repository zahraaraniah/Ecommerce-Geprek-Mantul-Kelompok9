<?php
/**
 * FILE: admin/pengembalian/form.php -- INPUT PENUKARAN MENU / REFUND DANA
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('pengembalian');

$id_pesanan = (int)($_GET['pesanan_id'] ?? $_POST['pesanan_id'] ?? 0);

// Hitung sisa porsi tiap menu pada pesanan yang belum dikomplain
function ambil_sisa_item($pdo, $id_pesanan) {
  $stmt = $pdo->prepare("
    SELECT d.produk_id, pr.nama_produk, d.harga_satuan,
           d.kuantitas - COALESCE((
             SELECT SUM(x.kuantitas) FROM detail_pengembalian x 
             JOIN pengembalian r ON x.pengembalian_id = r.id 
             WHERE r.pesanan_id = d.pesanan_id AND x.produk_id = d.produk_id AND r.status != 'ditolak'
           ), 0) AS sisa_porsi
    FROM detail_pesanan d 
    JOIN produk pr ON d.produk_id = pr.id 
    WHERE d.pesanan_id = ?
  ");
  $stmt->execute([$id_pesanan]);
  return $stmt->fetchAll();
}

// Proses Simpan Pengajuan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $stmt_pesanan = $pdo->prepare("SELECT * FROM pesanan WHERE id = ? AND status_pesanan IN ('dikirim', 'selesai')");
    $stmt_pesanan->execute([$id_pesanan]);
    $data_pesanan = $stmt_pesanan->fetch();
    if (!$data_pesanan) throw new Exception('Pilih pesanan yang berstatus Dikirim atau Selesai.');

    $jenis  = ($_POST['jenis'] ?? '') === 'penukaran' ? 'penukaran' : 'pengembalian';
    $alasan = trim($_POST['alasan'] ?? '');
    if ($alasan === '') throw new Exception('Alasan komplain wajib diisi.');

    $item_disimpan = [];
    foreach (ambil_sisa_item($pdo, $id_pesanan) as $item) {
      $id_produk = (int)$item['produk_id'];
      $jumlah    = (int)($_POST['qty'][$id_produk] ?? 0);
      if ($jumlah <= 0) continue;
      if ($jumlah > (int)$item['sisa_porsi']) throw new Exception('Jumlah ' . $item['nama_produk'] . ' melebihi sisa (' . $item['sisa_porsi'] . ').');

      $id_pengganti    = ($jenis === 'penukaran') ? ((int)($_POST['ganti'][$id_produk] ?? 0) ?: null) : null;
      $item_disimpan[] = [$id_produk, $jumlah, 'rusak', $id_pengganti]; // Kondisi 'rusak' agar makanan lama tidak kembali ke stok
    }

    if (empty($item_disimpan)) throw new Exception('Isi jumlah komplain minimal pada satu menu.');

    $nominal_refund = ($jenis === 'pengembalian') ? min((float)$_POST['nominal_refund'], (float)$data_pesanan['total_bayar']) : 0;

    $pdo->beginTransaction();
    $no_retur = 'RET-' . date('ymd') . '-' . strtoupper(substr(uniqid(), -4));
    $pdo->prepare("INSERT INTO pengembalian (no_pengembalian, pesanan_id, pengguna_id, jenis, alasan, nominal_refund) VALUES (?,?,?,?,?,?)")
        ->execute([$no_retur, $id_pesanan, $data_pesanan['pengguna_id'], $jenis, $alasan, $nominal_refund]);

    $id_retur    = $pdo->lastInsertId();
    $stmt_detail = $pdo->prepare("INSERT INTO detail_pengembalian (pengembalian_id, produk_id, kuantitas, kondisi, produk_pengganti_id) VALUES (?,?,?,?,?)");
    foreach ($item_disimpan as $baris) {
      $stmt_detail->execute([$id_retur, ...$baris]);
    }

    $pdo->commit();
    set_flash('success', "Pengajuan $no_retur berhasil dibuat. Silakan tinjau dan setujui.");
    redirect(ADMIN_URL . '/pengembalian/detail.php?id=' . $id_retur);
  } catch (Exception $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('danger', $error->getMessage());
    redirect(ADMIN_URL . '/pengembalian/form.php' . ($id_pesanan ? "?pesanan_id=$id_pesanan" : ''));
  }
}

$daftar_pesanan      = $pdo->query("SELECT id, no_pesanan, nama_penerima, total_bayar FROM pesanan WHERE status_pesanan IN ('dikirim', 'selesai') ORDER BY dibuat_pada DESC")->fetchAll();
$daftar_produk_aktif = $pdo->query("SELECT id, nama_produk FROM produk WHERE status = 'aktif' ORDER BY nama_produk")->fetchAll();

$pesanan_terpilih = null;
foreach ($daftar_pesanan as $pesanan) {
  if ((int)$pesanan['id'] === $id_pesanan) $pesanan_terpilih = $pesanan;
}
$daftar_item = $pesanan_terpilih ? ambil_sisa_item($pdo, $id_pesanan) : [];

page_start('Tambah Pengajuan Komplain', 'pengembalian', 'Catat penukaran menu (kirim ulang) atau pengembalian dana (refund) pelanggan.');
?>

<style>
  .step-badge { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; background: #dc2626; color: #fff; font-size: 12px; font-weight: 700; border-radius: 50%; margin-right: 8px; }
  .pilihan-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; margin-bottom: 18px; }
  .kartu-pilih { border: 2px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; cursor: pointer; background: #fff; display: flex; gap: 12px; align-items: flex-start; }
  .kartu-pilih.aktif { border-color: #dc2626; background: #fff1f2; }
  .kartu-pilih input { margin-top: 3px; accent-color: #dc2626; width: 17px; height: 17px; }
  .kartu-pilih small { display: block; color: #475569; margin-top: 4px; line-height: 1.45; }
  .chip-alasan { display: inline-block; background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155; font-size: 12px; padding: 4px 11px; border-radius: 99px; cursor: pointer; margin: 6px 4px 0 0; }
  .ringkasan-box { background: #f8fafc; border: 1px dashed #94a3b8; border-radius: 10px; padding: 14px 18px; margin-top: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
</style>

<!-- Langkah 1: Pilih Pesanan (Lebar penuh sejajar halaman index) -->
<div class="panel">
  <div class="panel-head">
    <h2><span class="step-badge">1</span> Pilih Pesanan Pelanggan</h2>
    <a class="btn btn-abu btn-sm" href="index.php">&larr; Kembali</a>
  </div>
  <form method="GET" class="filter" style="margin:0;">
    <select name="pesanan_id" style="min-width:360px;" required>
      <option value="">— Pilih pesanan berstatus Dikirim / Selesai —</option>
      <?php foreach ($daftar_pesanan as $pesanan): ?>
        <option value="<?= (int)$pesanan['id'] ?>" <?= $id_pesanan === (int)$pesanan['id'] ? 'selected' : '' ?>>
          #<?= clean($pesanan['no_pesanan']) ?> &mdash; <?= clean($pesanan['nama_penerima']) ?> (<?= rupiah($pesanan['total_bayar']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-gelap">Tampilkan Menu Pesanan</button>
  </form>
</div>

<!-- Langkah 2: Detail Pengajuan (Lebar penuh sejajar halaman index) -->
<?php if ($pesanan_terpilih): ?>
  <form method="POST">
    <?= csrf() ?>
    <input type="hidden" name="pesanan_id" value="<?= $id_pesanan ?>">

    <div class="panel">
      <h2 style="margin-bottom:16px;"><span class="step-badge">2</span> Pilih Solusi &amp; Menu Bermasalah &mdash; #<?= clean($pesanan_terpilih['no_pesanan']) ?></h2>

      <!-- Kartu Pilihan Solusi -->
      <div class="pilihan-grid">
        <label class="kartu-pilih aktif" id="cardPenukaran" onclick="pilihJenis('penukaran')">
          <input type="radio" name="jenis" value="penukaran" checked>
          <div>
            <strong>Penukaran Menu (Kirim Ulang)</strong>
            <small>Salah menu, item kurang, atau kemasan tumpah. Toko kirim ulang menu baru tanpa menarik makanan lama.</small>
          </div>
        </label>
        <label class="kartu-pilih" id="cardRefund" onclick="pilihJenis('pengembalian')">
          <input type="radio" name="jenis" value="pengembalian">
          <div>
            <strong>Pengembalian Dana (Refund)</strong>
            <small>Stok pengganti habis atau pelanggan memilih pengembalian uang (sebagian sesuai item, atau penuh).</small>
          </div>
        </label>
      </div>

      <!-- Tabel Menu Pesanan -->
      <div class="tbl" style="margin-bottom:16px;">
        <table>
          <tr>
            <th>Menu yang Dipesan</th>
            <th class="c" style="width:130px;">Sisa Porsi</th>
            <th class="c" style="width:160px;">Jumlah Komplain</th>
            <th class="kolom-ganti" style="width:280px;">Menu Pengganti (Kirim Ulang)</th>
          </tr>
          <?php foreach ($daftar_item as $item): ?>
            <tr>
              <td><strong><?= clean($item['nama_produk']) ?></strong><br><small style="color:#64748b"><?= rupiah($item['harga_satuan']) ?> / porsi</small></td>
              <td class="c"><?= (int)$item['sisa_porsi'] ?> porsi</td>
              <td class="c">
                <input type="number" class="input-qty" data-harga="<?= (float)$item['harga_satuan'] ?>"
                       min="0" max="<?= (int)$item['sisa_porsi'] ?>" name="qty[<?= (int)$item['produk_id'] ?>]" value="0"
                       oninput="hitungSimulasi()" style="width:85px; padding:7px; border:1px solid #cbd5e1; border-radius:7px; text-align:center;"
                       <?= (int)$item['sisa_porsi'] <= 0 ? 'disabled' : '' ?>>
              </td>
              <td class="kolom-ganti">
                <select name="ganti[<?= (int)$item['produk_id'] ?>]" class="inline-status" style="width:100%;">
                  <option value="">Kirim ulang menu yang sama</option>
                  <?php foreach ($daftar_produk_aktif as $produk): ?>
                    <option value="<?= (int)$produk['id'] ?>"><?= clean($produk['nama_produk']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
            </tr>
          <?php endforeach; ?>
        </table>
      </div>

      <!-- Nominal Refund (Khusus Mode Refund) -->
      <div class="form-group" id="grupRefund" style="display:none; background:#fffbeb; border:1px solid #fde68a; padding:14px 16px; border-radius:10px;">
        <label style="display:flex; justify-content:space-between; flex-wrap:wrap;">
          <span>Nominal Pengembalian Dana (Rp)</span>
          <a href="javascript:void(0)" onclick="setRefundPenuh()" style="color:#dc2626; font-weight:700;">Isi Refund Penuh (<?= rupiah($pesanan_terpilih['total_bayar']) ?>)</a>
        </label>
        <input type="number" min="0" max="<?= (float)$pesanan_terpilih['total_bayar'] ?>" name="nominal_refund" id="inputRefund" value="0">
      </div>

      <!-- Alasan Komplain -->
      <div class="form-group">
        <label>Alasan Komplain Pelanggan</label>
        <textarea name="alasan" id="inputAlasan" rows="2" required placeholder="Tuliskan keluhan pelanggan..."></textarea>
        <div>
          <span class="chip-alasan" onclick="inputAlasan.value='Salah menu yang dikirim'">Salah menu</span>
          <span class="chip-alasan" onclick="inputAlasan.value='Item pesanan kurang / tertinggal'">Item tertinggal</span>
          <span class="chip-alasan" onclick="inputAlasan.value='Kemasan tumpah / rusak di jalan'">Kemasan tumpah</span>
          <span class="chip-alasan" onclick="inputAlasan.value='Stok pengganti habis, pelanggan memilih refund'">Stok habis (Refund)</span>
        </div>
      </div>

      <!-- Ringkasan Dampak & Tombol Simpan -->
      <div class="ringkasan-box">
        <div>
          <small style="color:#64748b; display:block; font-weight:700; font-size:11px;">RINGKASAN DAMPAK SISTEM</small>
          <span id="teksSimulasi" style="font-size:13.5px; font-weight:600;">Isi jumlah porsi bermasalah pada tabel di atas.</span>
        </div>
        <div style="display:flex; gap:8px;">
          <button class="btn btn-merah">Simpan Pengajuan</button>
          <a class="btn btn-abu" href="index.php">Batal</a>
        </div>
      </div>
    </div>
  </form>
<?php endif; ?>

<script>
  const totalPesanan = <?= (float)($pesanan_terpilih['total_bayar'] ?? 0) ?>;
  let modeAktif = 'penukaran';

  function pilihJenis(jenis) {
    modeAktif = jenis;
    cardPenukaran.classList.toggle('aktif', jenis === 'penukaran');
    cardRefund.classList.toggle('aktif', jenis === 'pengembalian');
    grupRefund.style.display = (jenis === 'pengembalian') ? 'block' : 'none';
    document.querySelectorAll('.kolom-ganti').forEach(el => el.style.display = (jenis === 'pengembalian') ? 'none' : '');
    hitungSimulasi();
  }

  function hitungSimulasi() {
    let porsi = 0, harga = 0;
    document.querySelectorAll('.input-qty').forEach(el => {
      porsi += Number(el.value || 0);
      harga += Number(el.value || 0) * Number(el.dataset.harga || 0);
    });
    const refund = Math.min(harga, totalPesanan);
    inputRefund.value = refund;

    if (porsi === 0) teksSimulasi.textContent = 'Isi jumlah porsi bermasalah pada tabel di atas.';
    else if (modeAktif === 'penukaran') teksSimulasi.textContent = porsi + ' porsi pengganti dikirim ulang (makanan lama tidak ditarik).';
    else teksSimulasi.textContent = porsi + ' porsi bermasalah — Estimasi Refund: Rp ' + refund.toLocaleString('id-ID');
  }

  function setRefundPenuh() {
    inputRefund.value = totalPesanan;
    teksSimulasi.textContent = 'Refund Penuh seluruh pesanan: Rp ' + totalPesanan.toLocaleString('id-ID');
  }
</script>

<?php page_end(); ?>