<?php
/**
 * FILE: admin/crm/analisis.php -- CRM: ANALISIS & SEGMENTASI PELANGGAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('crm');

// Parameter Tiering Ayam Geprek Mantul
const VIP_MIN_BELANJA = 100000, LOYAL_MIN_PESANAN = 3, TIDAK_AKTIF_HARI = 30;

$daftar_pelanggan = $pdo->query("
  SELECT u.id, u.nama_lengkap, u.email, u.no_telp, u.dibuat_pada, 
         COUNT(p.id) AS jumlah_order, 
         COALESCE(SUM(p.total_bayar), 0) AS total_belanja, 
         MAX(p.tanggal_pesanan) AS order_terakhir
  FROM pengguna u 
  LEFT JOIN pesanan p ON p.pengguna_id = u.id AND p.status_pesanan != 'dibatalkan' 
  WHERE u.peran = 'pelanggan' 
  GROUP BY u.id, u.nama_lengkap, u.email, u.no_telp, u.dibuat_pada
")->fetchAll();

// Penentuan Segmen Pelanggan
$tentukan_segmen = function ($pelanggan) {
  if ($pelanggan['jumlah_order'] == 0) return ['Belum Beli', 'abu'];
  $selisih_hari = (time() - strtotime($pelanggan['order_terakhir'])) / 86400;
  if ($pelanggan['total_belanja'] >= VIP_MIN_BELANJA) return ['VIP', 'merah'];
  if ($pelanggan['jumlah_order'] >= LOYAL_MIN_PESANAN) return ['Loyal', 'hijau'];
  if ($selisih_hari > TIDAK_AKTIF_HARI) return ['Tidak Aktif', 'kuning'];
  return $pelanggan['jumlah_order'] == 1 ? ['Baru', 'biru'] : ['Reguler', 'pink'];
};

$jumlah_per_segmen = [];
foreach ($daftar_pelanggan as &$pelanggan) {
  [$pelanggan['segmen'], $pelanggan['warna']] = $tentukan_segmen($pelanggan);
  $jumlah_per_segmen[$pelanggan['segmen']] = ($jumlah_per_segmen[$pelanggan['segmen']] ?? 0) + 1;
}
unset($pelanggan);

$filter_segmen = $_GET['segmen'] ?? '';
$data_tampil   = array_values(array_filter($daftar_pelanggan, fn($item) => $filter_segmen === '' || $item['segmen'] === $filter_segmen));
usort($data_tampil, fn($a, $b) => $b['total_belanja'] <=> $a['total_belanja']);

$pernah_beli   = array_filter($daftar_pelanggan, fn($item) => $item['jumlah_order'] >= 1);
$repeat_order  = array_filter($daftar_pelanggan, fn($item) => $item['jumlah_order'] >= 2);
$total_omzet   = array_sum(array_column($daftar_pelanggan, 'total_belanja'));
$rata_order    = $pernah_beli ? $total_omzet / array_sum(array_column($pernah_beli, 'jumlah_order')) : 0;

$top_pelanggan = array_slice(array_filter($data_tampil, fn($item) => $item['total_belanja'] > 0), 0, 5);
$belanja_maks  = max(1, (float)($top_pelanggan[0]['total_belanja'] ?? 1));

page_start('CRM — Ayam Geprek Mantul', 'crm', 'Segmentasi pelanggan otomatis berdasarkan frekuensi dan nilai belanja.');
$tab = 'analisis';
include __DIR__ . '/_tab.php';
?>

<!-- Ringkasan Retensi Pelanggan -->
<div class="crm-kpi">
  <div class="crm-card blue"><small>Total Akun Pelanggan</small><strong><?= count($daftar_pelanggan) ?></strong></div>
  <div class="crm-card"><small>Pernah Transaksi</small><strong><?= count($pernah_beli) ?></strong></div>
  <div class="crm-card green"><small>Repeat Order (≥2x)</small><strong><?= count($repeat_order) ?> (<?= $pernah_beli ? round(count($repeat_order) / count($pernah_beli) * 100) : 0 ?>%)</strong></div>
  <div class="crm-card amber"><small>Rata-rata Order</small><strong><?= rupiah($rata_order) ?></strong></div>
</div>

<div class="grid2">
  <!-- Sebaran Segmen -->
  <div class="panel">
    <h2>Sebaran Segmen Pelanggan</h2>
    <?php $maks_segmen = max(1, ...array_values($jumlah_per_segmen ?: [1])); foreach (['VIP', 'Loyal', 'Reguler', 'Baru', 'Tidak Aktif', 'Belum Beli'] as $nama_segmen): $jumlah = $jumlah_per_segmen[$nama_segmen] ?? 0; ?>
      <div class="hbar">
        <div class="t"><a href="?segmen=<?= urlencode($nama_segmen) ?>"><?= $nama_segmen ?></a><strong><?= $jumlah ?> orang</strong></div>
        <div class="g"><i style="width:<?= round($jumlah / $maks_segmen * 100) ?>%"></i></div>
      </div>
    <?php endforeach; ?>
    <small style="color:#64748b">VIP ≥ <?= rupiah(VIP_MIN_BELANJA) ?> | Loyal ≥ <?= LOYAL_MIN_PESANAN ?>x order | Tidak aktif &gt; <?= TIDAK_AKTIF_HARI ?> hari.</small>
  </div>

  <!-- Top 5 Pelanggan -->
  <div class="panel">
    <h2>Top 5 Pelanggan Terloyal</h2>
    <?php foreach ($top_pelanggan as $urutan => $item): ?>
      <div class="hbar">
        <div class="t"><span><strong><?= $urutan + 1 ?>.</strong> <?= clean($item['nama_lengkap']) ?> (<?= $item['jumlah_order'] ?>x order)</span><strong><?= rupiah($item['total_belanja']) ?></strong></div>
        <div class="g"><i style="width:<?= round($item['total_belanja'] / $belanja_maks * 100) ?>%"></i></div>
      </div>
    <?php endforeach; ?>
    <?php if (!$top_pelanggan) echo '<div class="kosong">Belum ada transaksi pelanggan.</div>'; ?>
  </div>
</div>

<!-- Daftar Pelanggan per Segmen -->
<div class="panel">
  <div class="panel-head">
    <h2>Daftar Pelanggan <?= $filter_segmen ? '— Segmen ' . clean($filter_segmen) : '' ?></h2>
    <?php if ($filter_segmen): ?><a class="btn btn-abu btn-sm" href="analisis.php">Tampilkan Semua</a><?php endif; ?>
  </div>
  <div class="tbl">
    <table>
      <tr><th>Pelanggan</th><th class="c">Segmen / Tier</th><th class="c">Total Order</th><th class="r">Total Belanja</th><th>Order Terakhir</th><th class="c">Aksi</th></tr>
      <?php foreach ($data_tampil as $item): ?>
        <tr>
          <td><strong><?= clean($item['nama_lengkap']) ?></strong><br><small style="color:#64748b"><?= clean($item['no_telp'] ?: $item['email']) ?></small></td>
          <td class="c"><?= pill($item['segmen'], $item['warna']) ?></td>
          <td class="c"><?= $item['jumlah_order'] ?>x</td>
          <td class="r"><strong><?= rupiah($item['total_belanja']) ?></strong></td>
          <td><?= $item['order_terakhir'] ? tgl($item['order_terakhir']) : '-' ?></td>
          <td class="c">
            <a class="btn-soft btn-soft-blue" href="interaksi.php?pelanggan=<?= $item['id'] ?>" title="Catat Interaksi / Follow-up"><?= $ikon_chat ?></a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$data_tampil): ?>
        <tr><td colspan="6" class="kosong">Tidak ada pelanggan pada segmen ini.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php page_end(); ?>