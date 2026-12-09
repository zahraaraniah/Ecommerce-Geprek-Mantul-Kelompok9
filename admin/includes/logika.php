<?php
/**
 * =====================================================================
 * FILE: admin/includes/logika.php -- ATURAN BISNIS ERP (STOK, PESANAN, PENGIRIMAN)
 * =====================================================================
 * Alur pesanan:  Menunggu -> Diproses -> Dikirim -> Selesai   (atau Batal)
 *  - Batal   : stok dikembalikan otomatis + jurnal penjualan dibalik (bila sudah lunas)
 *  - Dikirim : data pengiriman dibuat/diperbarui otomatis (Logistik)
 *  - Selesai : COD otomatis dianggap lunas + jurnal keuangan tercatat; pengiriman -> Terkirim
 * BOLEH DIEDIT : teks pesan.
 * JANGAN DIUBAH: seluruh logika transaksi. Semua halaman admin memanggil fungsi ini,
 *                sehingga stok, pengiriman, dan keuangan selalu sinkron.
 * =====================================================================
 */
function mutasi_stok($pdo, $produkId, $jenis, $nilai, $ref, $ket, $adminId, $mode = 'delta') {
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $s = $pdo->prepare("SELECT nama_produk, stok FROM produk WHERE id = ? FOR UPDATE"); $s->execute([$produkId]); $p = $s->fetch();
        if (!$p) throw new Exception('Produk tidak ditemukan.');
        $sebelum = (int)$p['stok'];
        $sesudah = $mode === 'set' ? (int)$nilai : $sebelum + (int)$nilai;
        if ($sesudah < 0) throw new Exception('Stok ' . $p['nama_produk'] . ' tidak mencukupi (tersisa ' . $sebelum . ').');
        $delta = $sesudah - $sebelum;
        $pdo->prepare("UPDATE produk SET stok = ? WHERE id = ?")->execute([$sesudah, $produkId]);
        $catat = $jenis === 'keluar_penjualan' ? abs($delta) : $delta;   // sama dengan format checkout situs user
        $pdo->prepare("INSERT INTO mutasi_stok (produk_id,jenis_mutasi,jumlah,stok_sebelum,stok_sesudah,nomor_referensi,keterangan,pengguna_id) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$produkId, $jenis, $catat, $sebelum, $sesudah, $ref ?: null, $ket ?: null, $adminId]);
        if ($own) $pdo->commit();
        return [$sebelum, $sesudah];
    } catch (Exception $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function pastikan_pengiriman($pdo, $p, $status) {
    $s = $pdo->prepare("SELECT id FROM pengiriman WHERE pesanan_id = ?"); $s->execute([$p['id']]); $id = $s->fetchColumn();
    $kirim = in_array($status, ['dikirim', 'terkirim']) ? date('Y-m-d H:i:s') : null;
    $terima = $status === 'terkirim' ? date('Y-m-d H:i:s') : null;
    if ($id) {
        $pdo->prepare("UPDATE pengiriman SET status=?, tanggal_kirim=COALESCE(tanggal_kirim,?), tanggal_terima=COALESCE(?,tanggal_terima), kurir=?, nomor_resi=COALESCE(nomor_resi,?) WHERE id=?")
            ->execute([$status, $kirim, $terima, $p['kurir'], $p['nomor_resi'], $id]);
    } else {
        $pdo->prepare("INSERT INTO pengiriman (pesanan_id,kurir,nomor_resi,biaya,status,tanggal_kirim,tanggal_terima) VALUES (?,?,?,?,?,?,?)")
            ->execute([$p['id'], $p['kurir'], $p['nomor_resi'], $p['ongkir'], $status, $kirim, $terima]);
    }
}

// Mengembalikan [berhasil(bool), pesan]
function ubah_status_pesanan($pdo, $id, $baru, $adminId, $dariPengiriman = false) {
    $valid = ['menunggu_pembayaran', 'diproses', 'dikirim', 'selesai', 'dibatalkan'];
    if (!in_array($baru, $valid, true)) return [false, 'Status tidak valid.'];
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $s = $pdo->prepare("SELECT * FROM pesanan WHERE id = ? FOR UPDATE"); $s->execute([$id]); $p = $s->fetch();
        if (!$p) throw new Exception('Pesanan tidak ditemukan.');
        if ($p['status_pesanan'] === $baru) { if ($own) $pdo->commit(); return [true, 'Status tidak berubah.']; }
        if (in_array($p['status_pesanan'], ['dibatalkan', 'selesai'], true)) throw new Exception('Pesanan yang sudah ' . status_info($p['status_pesanan'])[0] . ' tidak dapat diubah lagi.');
        if (in_array($baru, ['diproses', 'dikirim', 'selesai'], true) && WAJIB_LUNAS_TRANSFER
            && $p['metode_pembayaran'] === 'transfer_bank' && $p['status_pembayaran'] !== 'lunas')
            throw new Exception('Pembayaran transfer belum dikonfirmasi. Konfirmasi dulu di menu Pembayaran.');

        if ($baru === 'dibatalkan') {
            $it = $pdo->prepare("SELECT produk_id, kuantitas FROM detail_pesanan WHERE pesanan_id = ?"); $it->execute([$id]);
            foreach ($it->fetchAll() as $i) mutasi_stok($pdo, $i['produk_id'], 'retur_masuk', $i['kuantitas'], $p['no_pesanan'], 'Pesanan dibatalkan, stok dikembalikan', $adminId);
            jurnal_balik_penjualan($pdo, $p, $adminId);
        }
        if ($baru === 'selesai' && $p['status_pembayaran'] !== 'lunas') {            // COD dibayar saat barang diterima
            $pdo->prepare("UPDATE pesanan SET status_pesanan='diproses' WHERE id=?")->execute([$id]);   // agar sinkron_pembayaran tidak menimpa
            catat_pembayaran($pdo, $id, $p['metode_pembayaran'], $p['total_bayar'], $adminId, 'diterima', null, 'Otomatis: pesanan selesai (COD)');
        }
        $pdo->prepare("UPDATE pesanan SET status_pesanan = ? WHERE id = ?")->execute([$baru, $id]);
        if (!$dariPengiriman) {
            if ($baru === 'dikirim') pastikan_pengiriman($pdo, $p, 'dikirim');
            if ($baru === 'selesai') pastikan_pengiriman($pdo, $p, 'terkirim');
        }
        if ($own) $pdo->commit();
        return [true, 'Status pesanan diubah menjadi ' . status_info($baru)[0] . ($baru === 'dibatalkan' ? ' dan stok dikembalikan.' : '.')];
    } catch (Exception $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); return [false, $e->getMessage()]; }
}

// Mengubah status pengiriman dan menyelaraskan status pesanan (Logistik). Mengembalikan [ok, pesan]
function set_status_pengiriman($pdo, $pengirimanId, $status, $adminId) {
    if (!in_array($status, ['disiapkan', 'dikirim', 'terkirim', 'gagal'], true)) return [false, 'Status pengiriman tidak valid.'];
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $s = $pdo->prepare("SELECT * FROM pengiriman WHERE id = ? FOR UPDATE"); $s->execute([$pengirimanId]); $k = $s->fetch();
        if (!$k) throw new Exception('Data pengiriman tidak ditemukan.');
        $pdo->prepare("UPDATE pengiriman SET status=?, tanggal_kirim=IF(? IN ('dikirim','terkirim'), COALESCE(tanggal_kirim, NOW()), tanggal_kirim), tanggal_terima=IF(?='terkirim', COALESCE(tanggal_terima, NOW()), tanggal_terima) WHERE id=?")
            ->execute([$status, $status, $status, $pengirimanId]);
        $map = ['dikirim' => 'dikirim', 'terkirim' => 'selesai'];
        if (isset($map[$status])) {
            [$ok, $m] = ubah_status_pesanan($pdo, $k['pesanan_id'], $map[$status], $adminId, true);
            if (!$ok && strpos($m, 'tidak dapat diubah lagi') === false) throw new Exception($m);
        }
        if ($own) $pdo->commit();
        return [true, 'Status pengiriman diperbarui.'];
    } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return [false, $e->getMessage()]; }
}

if (!function_exists('proses_pengembalian')) {
  function proses_pengembalian($pdo, $id_pengajuan, $id_admin) {
    // 1. Cek data pengajuan harus berstatus 'disetujui'
    $query = $pdo->prepare("SELECT * FROM pengembalian WHERE id = ?");
    $query->execute([$id_pengajuan]);
    $pengajuan = $query->fetch();

    if (!$pengajuan || $pengajuan['status'] !== 'disetujui') {
      return [false, 'Pengajuan harus berstatus Disetujui sebelum diselesaikan.'];
    }
    $pdo->beginTransaction();
    try {
      // 2. Ambil daftar menu yang dikomplain
      $query_item = $pdo->prepare("SELECT * FROM detail_pengembalian WHERE pengembalian_id = ?");
      $query_item->execute([$id_pengajuan]);
      $daftar_item = $query_item->fetchAll();
      foreach ($daftar_item as $item) {
        $jumlah = (int)$item['kuantitas'];
        // Jika Penukaran Menu: kurangi stok menu pengganti yang dikirim ulang
        if ($pengajuan['jenis'] === 'penukaran') {
          $id_produk_pengganti = !empty($item['produk_pengganti_id'])
            ? (int)$item['produk_pengganti_id']
            : (int)$item['produk_id'];
          $pdo->prepare("UPDATE produk SET stok = GREATEST(0, stok - ?) WHERE id = ?")
              ->execute([$jumlah, $id_produk_pengganti]);
        }
        // Jika barang layak jual: kembalikan ke stok (untuk makanan matang selalu 'rusak')
        if ($item['kondisi'] === 'layak_jual') {
          $pdo->prepare("UPDATE produk SET stok = stok + ? WHERE id = ?")
              ->execute([$jumlah, (int)$item['produk_id']]);
        }
      }
      // 3. Catat jurnal otomatis jika Pengembalian Dana
      $nominal_refund = (float)$pengajuan['nominal_refund'];
      if ($pengajuan['jenis'] === 'pengembalian' && $nominal_refund > 0) {
        try {
          $cek_tabel = $pdo->query("SHOW TABLES LIKE 'jurnal_keuangan'")->fetch();
          if ($cek_tabel) {
            $no_jurnal  = 'JT-' . $pengajuan['no_pengembalian'];
            $keterangan = 'Refund pengembalian ' . $pengajuan['no_pengembalian'];

            $query_jurnal = $pdo->prepare("
              INSERT INTO jurnal_keuangan (no_jurnal, tanggal, kode_akun, keterangan, debit, kredit) 
              VALUES (?, CURDATE(), ?, ?, ?, ?)
            ");
            $query_jurnal->execute([$no_jurnal, '4102', $keterangan, $nominal_refund, 0]);
            $query_jurnal->execute([$no_jurnal, '1101', $keterangan, 0, $nominal_refund]);
          }
        } catch (Throwable $error_jurnal) {
          
        }
      }
      // 4. Ubah status pengajuan menjadi 'selesai'
      $pdo->prepare("UPDATE pengembalian SET status = 'selesai', diproses_oleh = ? WHERE id = ?")
          ->execute([$id_admin, $id_pengajuan]);

      $pdo->commit();
      return [true, 'Pengajuan selesai diproses. Stok dan data sistem telah diperbarui.'];

    } catch (Throwable $error) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      return [false, 'Gagal memproses pengajuan: ' . $error->getMessage()];
    }
  }
}