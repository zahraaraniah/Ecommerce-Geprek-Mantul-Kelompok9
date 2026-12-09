<?php
require_once __DIR__ . '/../includes/bootstrap.php';
need('pembayaran');

// 1. Proses Perubahan Status atau Hapus Pembayaran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $id = (int)$_POST['id'];
    $stmt = $pdo->prepare("SELECT pesanan_id, bukti FROM pembayaran WHERE id = ?");
    $stmt->execute([$id]);
    $bayar = $stmt->fetch();

    if ($bayar) {
      $pdo->beginTransaction();
      $aksi = $_POST['aksi'] ?? '';

      if ($aksi === 'status' && in_array($_POST['status'], ['menunggu', 'diterima', 'ditolak'], true)) {
        $pdo->prepare("UPDATE pembayaran SET status = ? WHERE id = ?")->execute([$_POST['status'], $id]);
      }
      if ($aksi === 'hapus') {
        $pdo->prepare("DELETE FROM pembayaran WHERE id = ?")->execute([$id]);
        hapus_gambar('bukti', $bayar['bukti']);
      }

      sinkron_pembayaran($pdo, $bayar['pesanan_id'], $_SESSION['admin_id']);
      $pdo->commit();
      set_flash('success', 'Pembayaran diperbarui, status pesanan & keuangan ikut disesuaikan.');
    }
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('danger', $e->getMessage());
  }
  redirect(ADMIN_URL . '/pembayaran/index.php');
}

// 2. Filter & Paginasi
$where = '1=1';
$param = [];
if (($_GET['q'] ?? '') !== '') {
  $where .= " AND (p.no_pesanan LIKE ? OR p.nama_penerima LIKE ?)";
  $param = array_fill(0, 2, '%' . $_GET['q'] . '%');
}
if (($_GET['status'] ?? '') !== '') {
  $where .= " AND b.status = ?";
  $param[] = $_GET['status'];
}
if (($_GET['metode'] ?? '') !== '') {
  $where .= " AND b.metode = ?";
  $param[] = $_GET['metode'];
}

$total = $pdo->prepare("SELECT COUNT(*) FROM pembayaran b JOIN pesanan p ON b.pesanan_id = p.id WHERE $where");
$total->execute($param);
[$hal, $off, $nav] = paginate((int)$total->fetchColumn(), 12);

$stmt_list = $pdo->prepare("SELECT b.*, p.no_pesanan, p.nama_penerima FROM pembayaran b JOIN pesanan p ON b.pesanan_id = p.id WHERE $where ORDER BY (b.status = 'menunggu') DESC, b.tanggal_bayar DESC, b.id DESC LIMIT 12 OFFSET $off");
$stmt_list->execute($param);
$list = $stmt_list->fetchAll();

$q = fn($sql) => $pdo->query($sql)->fetchColumn();
$belum = $pdo->query("SELECT id, no_pesanan, nama_penerima, total_bayar, metode_pembayaran FROM pesanan WHERE status_pembayaran='belum_lunas' AND status_pesanan!='dibatalkan' ORDER BY dibuat_pada")->fetchAll();
$metode = $pdo->query("SELECT kode, nama FROM metode_pembayaran ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);

// Ikon SVG Ringkas
$ico_edit  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
$ico_hapus = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
$ico_mata  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';

page_start('Manajemen Pembayaran', 'pembayaran', 'Catat dan verifikasi pembayaran pesanan.');
$tab = 'daftar';
include __DIR__ . '/_tab.php';
?>

<style>
  .byr-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 18px; }
  .byr-card { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #10b981; border-radius: 10px; padding: 15px 18px; }
  .byr-card.blue { border-left-color: #2563eb; }
  .byr-card.amber { border-left-color: #f59e0b; }
  .byr-card.red { border-left-color: #ef4444; }
  .byr-card small { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; text-transform: uppercase; }
  .byr-card strong { display: block; font-size: 21px; color: #0f172a; margin: 4px 0 2px; }
  .byr-card span { font-size: 12px; color: #64748b; }

  .row-wait { background: #fffbeb; }
  .badge-metode { display: inline-block; padding: 3px 9px; font-size: 12px; font-weight: 600; border-radius: 6px; background: #f1f5f9; color: #334155; }
  .st-menunggu { background: #fef3c7 !important; color: #b45309 !important; border-color: #f59e0b !important; font-weight: 600; }
  .st-diterima { background: #d1fae5 !important; color: #047857 !important; border-color: #10b981 !important; font-weight: 600; }
  .st-ditolak  { background: #fee2e2 !important; color: #b91c1c !important; border-color: #ef4444 !important; font-weight: 600; }

  .btn-ico { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 7px; border: 1px solid #e2e8f0; background: #fff; color: #475569; cursor: pointer; text-decoration: none; transition: 0.15s; }
  .btn-ico:hover { background: #f1f5f9; color: #0f172a; }
  .btn-ico.del:hover { background: #fee2e2; color: #dc2626; border-color: #fecaca; }

  .modal-bukti { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.75); z-index: 999; align-items: center; justify-content: center; padding: 16px; }
  .modal-bukti.aktif { display: flex; }
  .modal-box { background: #fff; padding: 16px; border-radius: 12px; max-width: 480px; width: 100%; text-align: center; }
  .modal-box img { max-width: 100%; max-height: 68vh; border-radius: 8px; margin-bottom: 12px; }
</style>

<!-- Kartu Ringkasan -->
<div class="byr-kpi">
  <div class="byr-card">
    <small>Diterima Hari Ini</small>
    <strong><?= rupiah($q("SELECT COALESCE(SUM(jumlah),0) FROM pembayaran WHERE status='diterima' AND DATE(tanggal_bayar)=CURDATE()")) ?></strong>
    <span>Kas & transfer terverifikasi</span>
  </div>
  <div class="byr-card blue">
    <small>Diterima Bulan Ini</small>
    <strong><?= rupiah($q("SELECT COALESCE(SUM(jumlah),0) FROM pembayaran WHERE status='diterima' AND YEAR(tanggal_bayar)=YEAR(CURDATE()) AND MONTH(tanggal_bayar)=MONTH(CURDATE())")) ?></strong>
    <span>Akumulasi bulan berjalan</span>
  </div>
  <div class="byr-card amber">
    <small>Menunggu Verifikasi</small>
    <strong><?= angka($q("SELECT COUNT(*) FROM pembayaran WHERE status='menunggu'")) ?></strong>
    <span>Antrean perlu dicek</span>
  </div>
  <div class="byr-card red">
    <small>Pesanan Belum Lunas</small>
    <strong><?= count($belum) ?></strong>
    <span><?= rupiah(array_sum(array_column($belum, 'total_bayar'))) ?> tertunda</span>
  </div>
</div>

<!-- Filter Pencarian -->
<form class="cari" method="GET">
  <?= icon('search') ?>
  <input name="q" placeholder="Cari no pesanan atau penerima..." value="<?= clean($_GET['q'] ?? '') ?>">
  <select name="status" style="width:auto;border:none;background:#fff;padding:9px 12px;border-radius:8px">
    <option value="">Semua Status</option>
    <?php foreach (['menunggu', 'diterima', 'ditolak'] as $st): ?>
      <option value="<?= $st ?>" <?= ($_GET['status'] ?? '') === $st ? 'selected' : '' ?>><?= status_info($st)[0] ?></option>
    <?php endforeach; ?>
  </select>
  <select name="metode" style="width:auto;border:none;background:#fff;padding:9px 12px;border-radius:8px">
    <option value="">Semua Metode</option>
    <?php foreach ($metode as $k => $n): ?>
      <option value="<?= clean($k) ?>" <?= ($_GET['metode'] ?? '') === $k ? 'selected' : '' ?>><?= clean($n) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-merah btn-sm">Cari</button>
</form>

<!-- Tabel Pembayaran -->
<div class="panel">
  <div class="panel-head">
    <h2>Daftar Pembayaran</h2>
    <a class="btn btn-merah" href="form.php">+ Tambah Pembayaran</a>
  </div>
  <div class="tbl">
    <table>
      <tr>
        <th>Tanggal</th>
        <th>No Pesanan</th>
        <th>Penerima</th>
        <th>Metode</th>
        <th class="r">Jumlah</th>
        <th class="c">Bukti</th>
        <th class="c">Status</th>
        <th class="c">Aksi</th>
      </tr>
      <?php foreach ($list as $b): ?>
        <tr class="<?= $b['status'] === 'menunggu' ? 'row-wait' : '' ?>">
          <td><?= tgl($b['tanggal_bayar'], true) ?></td>
          <td><a href="<?= ADMIN_URL ?>/pesanan/detail.php?id=<?= $b['pesanan_id'] ?>"><strong>#<?= clean($b['no_pesanan']) ?></strong></a></td>
          <td>
            <?= clean($b['nama_penerima']) ?>
            <?php if (!empty($b['catatan'])): ?>
              <small style="display:block;color:#64748b;font-size:11.5px"><?= clean($b['catatan']) ?></small>
            <?php endif; ?>
          </td>
          <td><span class="badge-metode"><?= clean($metode[$b['metode']] ?? $b['metode']) ?></span></td>
          <td class="r"><strong><?= rupiah($b['jumlah']) ?></strong></td>
          <td class="c">
            <?php if ($u = gambar_url('bukti', $b['bukti'])): ?>
              <button type="button" class="btn-ico" title="Lihat Bukti" onclick="bukaBukti('<?= $u ?>', '#<?= clean($b['no_pesanan']) ?>')"><?= $ico_mata ?></button>
            <?php else: ?>
              <span style="color:#94a3b8">-</span>
            <?php endif; ?>
          </td>
          <td class="c">
            <form method="POST" style="display:inline">
              <?= csrf() ?>
              <input type="hidden" name="aksi" value="status">
              <input type="hidden" name="id" value="<?= $b['id'] ?>">
              <select name="status" class="inline-status st-<?= clean($b['status']) ?>" data-auto="1">
                <?php foreach (['menunggu', 'diterima', 'ditolak'] as $st): ?>
                  <option value="<?= $st ?>" <?= $b['status'] === $st ? 'selected' : '' ?>><?= status_info($st)[0] ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="c">
            <div class="aksi-grup" style="justify-content:center;gap:6px">
              <a class="btn-ico" href="form.php?id=<?= $b['id'] ?>" title="Edit Pembayaran"><?= $ico_edit ?></a>
              <form method="POST" style="display:inline" onsubmit="return confirm('Hapus catatan pembayaran ini?')">
                <?= csrf() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?= $b['id'] ?>">
                <button type="submit" class="btn-ico del" title="Hapus Pembayaran"><?= $ico_hapus ?></button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?>
        <tr><td colspan="8" class="kosong">Belum ada pembayaran.</td></tr>
      <?php endif; ?>
    </table>
  </div>
  <?= $nav ?>
</div>

<!-- Tabel Pesanan Belum Lunas -->
<?php if ($belum): ?>
  <div class="panel">
    <div class="panel-head">
      <h2>Pesanan Belum Lunas</h2>
      <span style="font-size:13px;color:#64748b">Total tertunda: <strong><?= rupiah(array_sum(array_column($belum, 'total_bayar'))) ?></strong></span>
    </div>
    <div class="tbl">
      <table>
        <tr><th>No Pesanan</th><th>Penerima</th><th>Metode</th><th class="r">Total</th><th class="c">Aksi</th></tr>
        <?php foreach ($belum as $b): ?>
          <tr>
            <td><strong>#<?= clean($b['no_pesanan']) ?></strong></td>
            <td><?= clean($b['nama_penerima']) ?></td>
            <td><span class="badge-metode"><?= clean($metode[$b['metode_pembayaran']] ?? $b['metode_pembayaran']) ?></span></td>
            <td class="r"><strong><?= rupiah($b['total_bayar']) ?></strong></td>
            <td class="c"><a class="btn btn-merah btn-sm" href="form.php?pesanan_id=<?= $b['id'] ?>">Catat Pembayaran</a></td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- Modal Pratinjau Bukti -->
<div id="modalBukti" class="modal-bukti" onclick="if(event.target===this) tutupBukti()">
  <div class="modal-box">
    <h3 id="modalJudul" style="margin:0 0 12px;font-size:15px">Bukti Pembayaran</h3>
    <img id="modalGambar" src="" alt="Bukti">
    <div style="display:flex;gap:8px;justify-content:center">
      <a id="modalLink" href="#" target="_blank" class="btn btn-abu btn-sm">Buka Asli</a>
      <button type="button" class="btn btn-merah btn-sm" onclick="tutupBukti()">Tutup</button>
    </div>
  </div>
</div>

<script>
  function bukaBukti(url, judul) {
    document.getElementById('modalJudul').textContent = 'Bukti Pembayaran ' + judul;
    document.getElementById('modalGambar').src = url;
    document.getElementById('modalLink').href = url;
    document.getElementById('modalBukti').classList.add('aktif');
  }
  function tutupBukti() {
    document.getElementById('modalBukti').classList.remove('aktif');
  }
</script>

<?php page_end(); ?>