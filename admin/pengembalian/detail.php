<?php
/**
 * FILE: admin/pengembalian/detail.php -- TINJAU & PROSES PENGAJUAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
if (file_exists(__DIR__ . '/../../includes/logika.php')) {
  require_once __DIR__ . '/../../includes/logika.php';
} elseif (file_exists(__DIR__ . '/../includes/logika.php')) {
  require_once __DIR__ . '/../includes/logika.php';
}
need('pengembalian');

$id_pengajuan = (int)($_GET['id'] ?? 0);
$query_pengajuan = $pdo->prepare("
  SELECT r.*, p.no_pesanan, p.total_bayar, p.status_pembayaran, u.nama_lengkap, u.no_telp 
  FROM pengembalian r 
  JOIN pesanan p ON r.pesanan_id = p.id 
  JOIN pengguna u ON r.pengguna_id = u.id 
  WHERE r.id = ?
");
$query_pengajuan->execute([$id_pengajuan]);
$pengajuan = $query_pengajuan->fetch();

if (!$pengajuan) redirect(ADMIN_URL . '/pengembalian/index.php');
// Proses Tindakan Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $aksi          = $_POST['aksi'] ?? '';
  $catatan_admin = trim($_POST['catatan_admin'] ?? '');
  if ($aksi === 'setuju' || $aksi === 'tolak') {
    if ($pengajuan['status'] !== 'diajukan') {
      set_flash('danger', 'Hanya pengajuan berstatus Diajukan yang bisa disetujui/ditolak.');
    } else {
      $status_baru = ($aksi === 'setuju') ? 'disetujui' : 'ditolak';
      $pdo->prepare("UPDATE pengembalian SET status = ?, catatan_admin = ?, diproses_oleh = ? WHERE id = ?")
          ->execute([$status_baru, $catatan_admin ?: null, $_SESSION['admin_id'], $id_pengajuan]);
      set_flash('success', $aksi === 'setuju' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.');
    }
  } elseif ($aksi === 'selesai') {
    try {
      // JANGAN DIUBAH: Memproses stok pengganti & jurnal keuangan otomatis
      [$berhasil, $pesan] = proses_pengembalian($pdo, $id_pengajuan, $_SESSION['admin_id']);
      set_flash($berhasil ? 'success' : 'danger', $pesan);
    } catch (Throwable $error) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      set_flash('danger', 'Gagal menyelesaikan pengajuan: ' . $error->getMessage());
    }
  }
  redirect(ADMIN_URL . '/pengembalian/detail.php?id=' . $id_pengajuan);
}

$query_item = $pdo->prepare("
  SELECT d.*, pr.nama_produk, g.nama_produk AS nama_pengganti 
  FROM detail_pengembalian d 
  JOIN produk pr ON d.produk_id = pr.id 
  LEFT JOIN produk g ON d.produk_pengganti_id = g.id 
  WHERE d.pengembalian_id = ?
");
$query_item->execute([$id_pengajuan]);
$daftar_item = $query_item->fetchAll();

$query_jurnal = $pdo->prepare("SELECT kode_akun, debit, kredit FROM jurnal_keuangan WHERE no_jurnal = ?");
$query_jurnal->execute(['JT-' . $pengajuan['no_pengembalian']]);
$daftar_jurnal = $query_jurnal->fetchAll();

page_start('Detail Pengajuan', 'pengembalian', $pengajuan['no_pengembalian']);
?>
<a href="index.php" class="btn btn-abu btn-sm" style="margin-bottom:16px;">&larr; Kembali</a>
<div class="grid2">
  <!-- Panel Informasi -->
  <div class="panel">
    <h2>Informasi <?= pill_status($pengajuan['status']) ?></h2>
    <dl class="ket">
      <dt>Jenis</dt>
      <dd><?= $pengajuan['jenis'] === 'penukaran' ? 'Penukaran Menu (Kirim Ulang)' : 'Pengembalian Dana (Refund)' ?></dd>

      <dt>Pesanan</dt>
      <dd><a href="<?= ADMIN_URL ?>/pesanan/detail.php?id=<?= (int)$pengajuan['pesanan_id'] ?>">#<?= clean($pengajuan['no_pesanan']) ?></a> (<?= rupiah($pengajuan['total_bayar']) ?>)</dd>

      <dt>Pelanggan</dt>
      <dd><?= clean($pengajuan['nama_lengkap']) ?> &mdash; <?= clean($pengajuan['no_telp'] ?: '-') ?></dd>

      <dt>Tanggal</dt>
      <dd><?= tgl($pengajuan['dibuat_pada'], true) ?></dd>

      <dt>Alasan</dt>
      <dd><?= nl2br(clean($pengajuan['alasan'])) ?></dd>

      <?php if ($pengajuan['jenis'] === 'pengembalian'): ?>
        <dt>Nominal Refund</dt>
        <dd><strong><?= rupiah($pengajuan['nominal_refund']) ?></strong></dd>
      <?php endif; ?>

      <dt>Catatan Admin</dt>
      <dd><?= clean($pengajuan['catatan_admin'] ?: '-') ?></dd>
    </dl>
  </div>

  <!-- Panel Tindakan -->
  <div class="panel">
    <h2>Tindakan Admin</h2>

    <?php if ($pengajuan['status'] === 'diajukan'): ?>
      <form method="POST">
        <?= csrf() ?>
        <div class="form-group">
          <label>Catatan untuk pelanggan (opsional)</label>
          <input name="catatan_admin" placeholder="Contoh: Menu pengganti segera dikirim">
        </div>
        <button name="aksi" value="setuju" class="btn btn-merah">Setujui</button>
        <button name="aksi" value="tolak" class="btn btn-bahaya" onclick="return confirm('Tolak pengajuan ini?')">Tolak</button>
      </form>

    <?php elseif ($pengajuan['status'] === 'disetujui'): ?>
      <p style="margin-bottom:12px;">Klik tombol di bawah setelah menu pengganti dikirim atau dana refund ditransfer agar stok dan jurnal keuangan diperbarui.</p>
      <?= aksi('', 'Selesaikan & Perbarui Stok/Keuangan', 'btn-merah', ['aksi' => 'selesai'], 'Selesaikan pengajuan ini?') ?>

    <?php else: ?>
      <p>Pengajuan <?= $pengajuan['status'] === 'selesai' ? 'sudah selesai diproses.' : 'ditolak.' ?></p>
    <?php endif; ?>

    <?php if ($pengajuan['status'] === 'diajukan' || $pengajuan['status'] === 'ditolak'): ?>
      <div style="margin-top:14px;">
        <?= aksi('', 'Hapus Pengajuan', 'btn-abu', ['aksi' => 'hapus'], 'Hapus pengajuan ini?') ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Rincian Menu -->
<div class="panel">
  <h2>Rincian Menu</h2>
  <div class="tbl">
    <table>
      <tr>
        <th>Menu</th>
        <th class="c">Jumlah</th>
        <th>Penanganan Makanan Lama</th>
        <?php if ($pengajuan['jenis'] === 'penukaran'): ?>
          <th>Menu Pengganti</th>
        <?php endif; ?>
      </tr>
      <?php foreach ($daftar_item as $item): ?>
        <tr>
          <td><?= clean($item['nama_produk']) ?></td>
          <td class="c"><?= (int)$item['kuantitas'] ?></td>
          <td><?= pill('Tidak Ditarik Kembali', 'abu') ?></td>
          <?php if ($pengajuan['jenis'] === 'penukaran'): ?>
            <td><?= clean($item['nama_pengganti'] ?: $item['nama_produk']) ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>

<!-- Jurnal Keuangan -->
<?php if (!empty($daftar_jurnal)): ?>
  <div class="panel">
    <h2>Jurnal Keuangan (JT-<?= clean($pengajuan['no_pengembalian']) ?>)</h2>
    <div class="tbl">
      <table>
        <tr>
          <th>Kode Akun</th>
          <th class="r">Debit</th>
          <th class="r">Kredit</th>
        </tr>
        <?php foreach ($daftar_jurnal as $jurnal): ?>
          <tr>
            <td><?= clean($jurnal['kode_akun']) ?></td>
            <td class="r"><?= $jurnal['debit'] > 0 ? rupiah($jurnal['debit']) : '' ?></td>
            <td class="r"><?= $jurnal['kredit'] > 0 ? rupiah($jurnal['kredit']) : '' ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php page_end(); ?>