<?php
/**
 * FILE: admin/pengembalian/index.php -- DAFTAR PENGEMBALIAN & PENUKARAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('pengembalian');

// 1. Filter Pencarian
$kondisi_where   = '1=1';
$parameter_query = [];

$kata_kunci    = trim($_GET['q'] ?? '');
$filter_status = $_GET['status'] ?? '';
$filter_jenis  = $_GET['jenis'] ?? '';

if ($kata_kunci !== '') {
  $kondisi_where .= " AND (r.no_pengembalian LIKE ? OR p.no_pesanan LIKE ? OR u.nama_lengkap LIKE ?)";
  $parameter_query = ['%' . $kata_kunci . '%', '%' . $kata_kunci . '%', '%' . $kata_kunci . '%'];
}
if ($filter_status !== '') {
  $kondisi_where .= " AND r.status = ?";
  $parameter_query[] = $filter_status;
}
if ($filter_jenis !== '') {
  $kondisi_where .= " AND r.jenis = ?";
  $parameter_query[] = $filter_jenis;
}

$query_daftar = $pdo->prepare("
  SELECT r.*, p.no_pesanan, u.nama_lengkap 
  FROM pengembalian r 
  JOIN pesanan p ON r.pesanan_id = p.id 
  JOIN pengguna u ON r.pengguna_id = u.id 
  WHERE $kondisi_where 
  ORDER BY (r.status = 'diajukan') DESC, r.dibuat_pada DESC
");
$query_daftar->execute($parameter_query);
$daftar_pengajuan = $query_daftar->fetchAll();

// 2. Hitung Statistik Kotak Atas
$jumlah_diajukan  = (int)$pdo->query("SELECT COUNT(*) FROM pengembalian WHERE status = 'diajukan'")->fetchColumn();
$jumlah_disetujui = (int)$pdo->query("SELECT COUNT(*) FROM pengembalian WHERE status = 'disetujui'")->fetchColumn();
$jumlah_selesai   = (int)$pdo->query("SELECT COUNT(*) FROM pengembalian WHERE status = 'selesai'")->fetchColumn();
$total_refund     = (float)$pdo->query("SELECT COALESCE(SUM(nominal_refund), 0) FROM pengembalian WHERE status = 'selesai' AND YEAR(diperbarui_pada) = YEAR(CURDATE()) AND MONTH(diperbarui_pada) = MONTH(CURDATE())")->fetchColumn();

$ikon_mata = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';

page_start('Pengembalian & Penukaran', 'pengembalian', 'Kelola penukaran menu baru dan pengembalian dana pelanggan.');
?>

<style>
  /* Kotak Ringkasan dengan List Warna Kiri */
  .grid-kartu { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 18px; }
  .kartu-info { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #dc2626; border-radius: 10px; padding: 14px 16px; }
  .kartu-info.kuning { border-left-color: #f59e0b; }
  .kartu-info.hijau  { border-left-color: #10b981; }
  .kartu-info.biru   { border-left-color: #2563eb; }
  .kartu-info small  { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; }
  .kartu-info strong { display: block; font-size: 20px; color: #0f172a; margin-top: 3px; }

  .tombol-detail { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; background: #dbeafe; color: #1d4ed8; text-decoration: none; }
</style>

<!-- 4 Kotak Ringkasan Berlist Warna -->
<div class="grid-kartu">
  <div class="kartu-info">
    <small>Perlu Ditinjau</small>
    <strong><?= $jumlah_diajukan ?></strong>
  </div>
  <div class="kartu-info kuning">
    <small>Proses Penggantian</small>
    <strong><?= $jumlah_disetujui ?></strong>
  </div>
  <div class="kartu-info hijau">
    <small>Selesai Diproses</small>
    <strong><?= $jumlah_selesai ?></strong>
  </div>
  <div class="kartu-info biru">
    <small>Refund Bulan Ini</small>
    <strong><?= rupiah($total_refund) ?></strong>
  </div>
</div>

<!-- Filter Pencarian -->
<form class="cari" method="GET">
  <?= icon('search') ?>
  <input name="q" placeholder="Cari no pengajuan, no pesanan, pelanggan..." value="<?= clean($kata_kunci) ?>">
  <select name="status" style="width:auto; border:none; background:#fff; padding:9px 12px; border-radius:8px;">
    <option value="">Semua Status</option>
    <?php foreach (['diajukan', 'disetujui', 'ditolak', 'selesai'] as $kode_status): ?>
      <option value="<?= $kode_status ?>" <?= $filter_status === $kode_status ? 'selected' : '' ?>><?= status_info($kode_status)[0] ?></option>
    <?php endforeach; ?>
  </select>
  <select name="jenis" style="width:auto; border:none; background:#fff; padding:9px 12px; border-radius:8px;">
    <option value="">Semua Jenis</option>
    <option value="penukaran" <?= $filter_jenis === 'penukaran' ? 'selected' : '' ?>>Penukaran Menu</option>
    <option value="pengembalian" <?= $filter_jenis === 'pengembalian' ? 'selected' : '' ?>>Refund Uang</option>
  </select>
  <button class="btn btn-merah btn-sm">Cari</button>
</form>

<!-- Tabel Daftar Pengajuan -->
<div class="panel">
  <div class="panel-head">
    <h2>Daftar Pengajuan</h2>
    <a class="btn btn-merah btn-sm" href="form.php">+ Tambah Pengajuan</a>
  </div>

  <div class="tbl">
    <table>
      <tr>
        <th>No. Pengajuan</th>
        <th>Tanggal</th>
        <th>Pesanan</th>
        <th>Pelanggan</th>
        <th>Jenis</th>
        <th class="r">Refund</th>
        <th class="c">Status</th>
        <th class="c">Aksi</th>
      </tr>
      <?php foreach ($daftar_pengajuan as $pengajuan): ?>
        <tr style="<?= $pengajuan['status'] === 'diajukan' ? 'background:#fffbeb;' : '' ?>">
          <td><strong><?= clean($pengajuan['no_pengembalian']) ?></strong></td>
          <td><?= tgl($pengajuan['dibuat_pada']) ?></td>
          <td>#<?= clean($pengajuan['no_pesanan']) ?></td>
          <td><?= clean($pengajuan['nama_lengkap']) ?></td>
          <td><?= $pengajuan['jenis'] === 'penukaran' ? pill('Penukaran Menu', 'biru') : pill('Refund Uang', 'kuning') ?></td>
          <td class="r"><?= $pengajuan['jenis'] === 'pengembalian' ? rupiah($pengajuan['nominal_refund']) : '-' ?></td>
          <td class="c"><?= pill_status($pengajuan['status']) ?></td>
          <td class="c">
            <a class="tombol-detail" href="detail.php?id=<?= (int)$pengajuan['id'] ?>" title="Lihat Detail"><?= $ikon_mata ?></a>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($daftar_pengajuan)): ?>
        <tr><td colspan="8" class="kosong">Belum ada pengajuan.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php page_end(); ?>