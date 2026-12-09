<?php
require_once __DIR__ . '/../includes/bootstrap.php';
need('analitik');

// 1. Ambil filter tanggal & tab aktif
[$dari, $sampai] = periode_get(29);
$daftar_tab = ['pengunjung', 'penjualan', 'produk'];
$tab = in_array($_GET['tab'] ?? '', $daftar_tab, true) ? $_GET['tab'] : 'pengunjung';

// 2. Fungsi bantu membuat kalender harian
function buat_kalender($dari, $sampai, $nilai_awal) {
  $hasil = [];
  for ($t = strtotime($dari); $t <= strtotime($sampai) && count($hasil) < 62; $t += 86400) {
    $hasil[date('Y-m-d', $t)] = $nilai_awal;
  }
  return $hasil;
}

// 3. Fungsi bantu menjalankan query
function jalankan_query($pdo, $sql, $param = []) {
  $stmt = $pdo->prepare($sql);
  $stmt->execute($param);
  return $stmt;
}

page_start('Analitik & Statistik', 'analitik', 'Ringkasan performa pengunjung, konversi penjualan, dan profitabilitas produk.');
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
  .an-wrap { font-family: inherit; color: #1e293b; }
  .an-tabs { display: flex; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
  .an-tabs a { padding: 8px 16px; border-radius: 8px; text-decoration: none; color: #64748b; font-weight: 600; font-size: 14px; }
  .an-tabs a.on { background: #dc2626; color: #fff; }
  
  .an-grid4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin: 18px 0; }
  .an-card { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #dc2626; border-radius: 10px; padding: 16px; }
  .an-card.blue { border-left-color: #2563eb; }
  .an-card.green { border-left-color: #059669; }
  .an-card.amber { border-left-color: #d97706; }
  .an-card small { display: block; color: #64748b; font-size: 11.5px; font-weight: 700; text-transform: uppercase; }
  .an-card strong { display: block; font-size: 22px; margin: 4px 0; color: #0f172a; }
  .an-card span { display: block; font-size: 12px; color: #64748b; }

  .an-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 18px; }
  .an-box h2 { margin: 0 0 16px; font-size: 16px; color: #0f172a; }
  .an-grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; }
  .an-bar { margin-bottom: 12px; }
  .an-bar-label { display: flex; justify-content: space-between; font-size: 13.5px; margin-bottom: 5px; }
  .an-bar-bg { background: #f1f5f9; height: 8px; border-radius: 99px; overflow: hidden; }
  .an-bar-fill { background: #dc2626; height: 100%; border-radius: 99px; }
  .an-bar-fill.green { background: #059669; }
  .an-bar-fill.blue { background: #2563eb; }
</style>

<div class="an-wrap">
  <div class="an-tabs">
    <a class="<?= $tab === 'pengunjung' ? 'on' : '' ?>" href="?tab=pengunjung&dari=<?= clean($dari) ?>&sampai=<?= clean($sampai) ?>">Pengunjung & Konversi</a>
    <a class="<?= $tab === 'penjualan' ? 'on' : '' ?>" href="?tab=penjualan&dari=<?= clean($dari) ?>&sampai=<?= clean($sampai) ?>">Penjualan & Laba</a>
    <a class="<?= $tab === 'produk' ? 'on' : '' ?>" href="?tab=produk&dari=<?= clean($dari) ?>&sampai=<?= clean($sampai) ?>">Produk Terlaris</a>
  </div>

  <?= periode_form($dari, $sampai, ['tab' => $tab]) ?>

  <?php if ($tab === 'pengunjung'): ?>
    <?php
    $harian = buat_kalender($dari, $sampai, ['v' => 0, 'u' => 0]);
    $rows = jalankan_query($pdo, "SELECT tanggal, COUNT(*) v, COUNT(DISTINCT pengunjung_hash) u FROM kunjungan WHERE tanggal BETWEEN ? AND ? GROUP BY tanggal", [$dari, $sampai])->fetchAll();
    foreach ($rows as $r) {
      $harian[$r['tanggal']] = ['v' => (int)$r['v'], 'u' => (int)$r['u']];
    }

    $totV  = array_sum(array_column($harian, 'v'));
    $uniq  = (int)jalankan_query($pdo, "SELECT COUNT(DISTINCT pengunjung_hash) FROM kunjungan WHERE tanggal BETWEEN ? AND ?", [$dari, $sampai])->fetchColumn();
    $login = (int)jalankan_query($pdo, "SELECT COUNT(*) FROM kunjungan WHERE pengguna_id IS NOT NULL AND tanggal BETWEEN ? AND ?", [$dari, $sampai])->fetchColumn();
    
    // Hitung jumlah pesanan berhasil pada periode yang sama untuk Conversion Rate
    $order_valid = (int)jalankan_query($pdo, "SELECT COUNT(*) FROM pesanan WHERE status_pesanan!='dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?", [$dari, $sampai])->fetchColumn();
    $konversi = $uniq > 0 ? round(($order_valid / $uniq) * 100, 1) : 0;

    // Filter halaman terpopuler agar mengabaikan halaman login/logout/proses
    $hal = jalankan_query($pdo, "
      SELECT halaman, COUNT(*) n 
      FROM kunjungan 
      WHERE tanggal BETWEEN ? AND ? 
        AND halaman NOT LIKE '%login%' 
        AND halaman NOT LIKE '%logout%' 
        AND halaman NOT LIKE '%register%'
        AND halaman NOT LIKE '%proses%'
      GROUP BY halaman 
      ORDER BY n DESC 
      LIMIT 10
    ", [$dari, $sampai])->fetchAll();
    $max_hal = max(1, (int)($hal[0]['n'] ?? 1));
    ?>

    <?php if (!$totV): ?>
      <div class="alert alert-warn" style="margin-top:14px;">
        <?= icon('alert') ?>
        <div><strong>Belum ada data pengunjung valid.</strong> Pastikan <code>catat_kunjungan($pdo);</code> sudah terpasang di <code>includes/header.php</code> situs user.</div>
      </div>
    <?php endif; ?>

    <div class="an-grid4">
      <div class="an-card blue">
        <small>Pengunjung Unik</small>
        <strong><?= angka($uniq) ?></strong>
        <span>Calon pembeli berbeda</span>
      </div>
      <div class="an-card">
        <small>Total Halaman Dilihat</small>
        <strong><?= angka($totV) ?></strong>
        <span>Rata-rata <?= angka(round($totV / max(1, count($harian)))) ?> / hari</span>
      </div>
      <div class="an-card green">
        <small>Tingkat Konversi</small>
        <strong><?= $konversi ?>%</strong>
        <span><?= angka($order_valid) ?> pesanan dari <?= angka($uniq) ?> pengunjung</span>
      </div>
      <div class="an-card amber">
        <small>Sesi Member Login</small>
        <strong><?= angka($login) ?></strong>
        <span><?= $totV > 0 ? round(($login / $totV) * 100) : 0 ?>% dari total kunjungan</span>
      </div>
    </div>

    <div class="an-box">
      <h2>Tren Pengunjung Unik vs Halaman Dilihat</h2>
      <div style="height:250px;"><canvas id="grafikPengunjung"></canvas></div>
    </div>

    <div class="an-box">
      <h2>Halaman Konten & Produk Terpopuler</h2>
      <?php foreach ($hal as $x): ?>
        <div class="an-bar">
          <div class="an-bar-label">
            <span><?= clean($x['halaman'] ?: '/') ?></span>
            <strong><?= angka($x['n']) ?>x dilihat</strong>
          </div>
          <div class="an-bar-bg"><div class="an-bar-fill blue" style="width:<?= round($x['n'] / $max_hal * 100) ?>%"></div></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$hal) echo '<div class="kosong">Belum ada data halaman yang dikunjungi.</div>'; ?>
    </div>

    <script>
      new Chart(document.getElementById('grafikPengunjung'), {
        type: 'line',
        data: {
          labels: <?= json_encode(array_map(fn($d) => date('d/m', strtotime($d)), array_keys($harian))) ?>,
          datasets: [
            {
              label: 'Halaman Dilihat',
              data: <?= json_encode(array_column($harian, 'v')) ?>,
              borderColor: '#dc2626',
              backgroundColor: 'rgba(220, 38, 38, 0.08)',
              fill: true,
              tension: 0.3
            },
            {
              label: 'Pengunjung Unik',
              data: <?= json_encode(array_column($harian, 'u')) ?>,
              borderColor: '#2563eb',
              backgroundColor: 'transparent',
              borderDash: [5, 5],
              tension: 0.3
            }
          ]
        },
        options: { responsive: true, maintainAspectRatio: false }
      });
    </script>

  <?php elseif ($tab === 'penjualan'): ?>
    <?php
    $harian = buat_kalender($dari, $sampai, ['n' => 0, 't' => 0]);
    $rows = jalankan_query($pdo, "SELECT DATE(tanggal_pesanan) d, COUNT(*) n, SUM(total_bayar) t FROM pesanan WHERE status_pesanan!='dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ? GROUP BY DATE(tanggal_pesanan)", [$dari, $sampai])->fetchAll();
    foreach ($rows as $r) {
      $harian[$r['d']] = ['n' => (int)$r['n'], 't' => (float)$r['t']];
    }

    $omzet = array_sum(array_column($harian, 't'));
    $jml   = array_sum(array_column($harian, 'n'));
    
    // Hitung total laba kotor dari detail pesanan pada periode terpilih
    $laba_kotor = (float)jalankan_query($pdo, "
      SELECT COALESCE(SUM((d.harga_satuan - d.hpp_satuan) * d.kuantitas), 0)
      FROM detail_pesanan d
      JOIN pesanan p ON d.pesanan_id = p.id
      WHERE p.status_pesanan != 'dibatalkan' AND DATE(p.tanggal_pesanan) BETWEEN ? AND ?
    ", [$dari, $sampai])->fetchColumn();
    $margin = $omzet > 0 ? round(($laba_kotor / $omzet) * 100, 1) : 0;

    $batal = (int)jalankan_query($pdo, "SELECT COUNT(*) FROM pesanan WHERE status_pesanan='dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ?", [$dari, $sampai])->fetchColumn();
    $st    = jalankan_query($pdo, "SELECT status_pesanan s, COUNT(*) n FROM pesanan WHERE DATE(tanggal_pesanan) BETWEEN ? AND ? GROUP BY status_pesanan", [$dari, $sampai])->fetchAll(PDO::FETCH_KEY_PAIR);
    $mt    = jalankan_query($pdo, "SELECT metode_pembayaran m, COUNT(*) n FROM pesanan WHERE status_pesanan!='dibatalkan' AND DATE(tanggal_pesanan) BETWEEN ? AND ? GROUP BY metode_pembayaran", [$dari, $sampai])->fetchAll(PDO::FETCH_KEY_PAIR);
    ?>

    <div class="an-grid4">
      <div class="an-card green">
        <small>Total Omzet</small>
        <strong><?= rupiah($omzet) ?></strong>
        <span>Dari <?= angka($jml) ?> pesanan berhasil</span>
      </div>
      <div class="an-card blue">
        <small>Estimasi Laba Kotor</small>
        <strong><?= rupiah($laba_kotor) ?></strong>
        <span>Margin keuntungan <?= $margin ?>%</span>
      </div>
      <div class="an-card amber">
        <small>Rata-rata Nilai Order</small>
        <strong><?= rupiah($jml ? $omzet / $jml : 0) ?></strong>
        <span>Belanja per transaksi</span>
      </div>
      <div class="an-card">
        <small>Pesanan Dibatalkan</small>
        <strong><?= angka($batal) ?></strong>
        <span>Tidak dihitung dalam omzet</span>
      </div>
    </div>

    <div class="an-box">
      <h2>Grafik Penjualan Harian</h2>
      <div style="height:250px;"><canvas id="grafikPenjualan"></canvas></div>
    </div>

    <div class="an-grid2">
      <div class="an-box">
        <h2>Status Pesanan</h2>
        <?php $max_st = max(1, ...array_values($st ?: [1])); foreach ($st as $s => $n): ?>
          <div class="an-bar">
            <div class="an-bar-label"><span><?= status_info($s)[0] ?></span><strong><?= angka($n) ?> pesanan</strong></div>
            <div class="an-bar-bg"><div class="an-bar-fill" style="width:<?= round($n / $max_st * 100) ?>%"></div></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$st) echo '<div class="kosong">Belum ada data.</div>'; ?>
      </div>

      <div class="an-box">
        <h2>Metode Pembayaran</h2>
        <?php $tot_mt = max(1, array_sum($mt)); foreach ($mt as $m => $n): $persen = round($n / $tot_mt * 100); ?>
          <div class="an-bar">
            <div class="an-bar-label"><span><?= $m === 'COD' ? 'COD' : 'Transfer Bank' ?></span><strong><?= $persen ?>% (<?= angka($n) ?>)</strong></div>
            <div class="an-bar-bg"><div class="an-bar-fill green" style="width:<?= $persen ?>%"></div></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$mt) echo '<div class="kosong">Belum ada data.</div>'; ?>
      </div>
    </div>

    <script>
      new Chart(document.getElementById('grafikPenjualan'), {
        type: 'bar',
        data: {
          labels: <?= json_encode(array_map(fn($d) => date('d/m', strtotime($d)), array_keys($harian))) ?>,
          datasets: [{
            label: 'Omzet (Rp)',
            data: <?= json_encode(array_column($harian, 't')) ?>,
            backgroundColor: '#059669',
            borderRadius: 5
          }]
        },
        options: { responsive: true, maintainAspectRatio: false }
      });
    </script>

  <?php else: ?>
    <?php
    $produk = jalankan_query($pdo, "SELECT pr.nama_produk, kt.nama_kategori, SUM(d.kuantitas) qty, SUM(d.subtotal) omzet, SUM((d.harga_satuan-d.hpp_satuan)*d.kuantitas) laba FROM detail_pesanan d JOIN pesanan p ON d.pesanan_id=p.id JOIN produk pr ON d.produk_id=pr.id JOIN kategori kt ON pr.kategori_id=kt.id WHERE p.status_pesanan!='dibatalkan' AND DATE(p.tanggal_pesanan) BETWEEN ? AND ? GROUP BY pr.id,pr.nama_produk,kt.nama_kategori ORDER BY qty DESC, omzet DESC LIMIT 10", [$dari, $sampai])->fetchAll();
    $max_qty = max(1, (int)($produk[0]['qty'] ?? 1));
    ?>

    <div class="an-grid2" style="margin-top:18px;">
      <div class="an-box">
        <h2>10 Produk Terlaris (Kuantitas)</h2>
        <?php foreach ($produk as $i => $x): ?>
          <div class="an-bar">
            <div class="an-bar-label">
              <span><strong><?= $i + 1 ?>.</strong> <?= clean($x['nama_produk']) ?></span>
              <strong><?= angka($x['qty']) ?> pcs</strong>
            </div>
            <div class="an-bar-bg"><div class="an-bar-fill" style="width:<?= round($x['qty'] / $max_qty * 100) ?>%"></div></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$produk) echo '<div class="kosong">Belum ada penjualan pada periode ini.</div>'; ?>
      </div>

      <div class="an-box">
        <h2>Rincian Omzet & Laba per Produk</h2>
        <div class="tbl">
          <table>
            <tr><th>Produk</th><th class="c">Terjual</th><th class="r">Omzet</th><th class="r">Laba Kotor</th></tr>
            <?php foreach ($produk as $x): ?>
              <tr>
                <td><strong><?= clean($x['nama_produk']) ?></strong><br><small style="color:#64748b"><?= clean($x['nama_kategori']) ?></small></td>
                <td class="c"><?= angka($x['qty']) ?></td>
                <td class="r"><?= rupiah($x['omzet']) ?></td>
                <td class="r" style="color:#059669; font-weight:600;"><?= rupiah($x['laba']) ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php page_end(); ?>