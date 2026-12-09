<?php
/**
 * FILE: admin/pembayaran/form.php -- TAMBAH & EDIT PEMBAYARAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('pembayaran');

$id = (int)($_GET['id'] ?? 0);
$b = null;

if ($id) {
  $stmt = $pdo->prepare("
    SELECT b.*, p.no_pesanan, p.nama_penerima, p.total_bayar,
           COALESCE((SELECT SUM(jumlah) FROM pembayaran WHERE pesanan_id = p.id AND status = 'diterima' AND id != b.id), 0) AS dibayar_lain
    FROM pembayaran b 
    JOIN pesanan p ON b.pesanan_id = p.id 
    WHERE b.id = ?
  ");
  $stmt->execute([$id]);
  $b = $stmt->fetch();
  if (!$b) redirect(ADMIN_URL . '/pembayaran/index.php');
}

$metode = $pdo->query("SELECT kode, nama FROM metode_pembayaran WHERE aktif = 1 ORDER BY id")->fetchAll();

// Proses Simpan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $jml = (float)$_POST['jumlah'];
    if ($jml <= 0) throw new Exception('Jumlah pembayaran harus lebih dari 0.');

    $bukti = upload_gambar('bukti', 'bukti');
    $tgl   = str_replace('T', ' ', $_POST['tanggal_bayar']) . ':00';

    if ($b) {
      $pdo->beginTransaction();
      $pdo->prepare("UPDATE pembayaran SET metode=?, jumlah=?, status=?, tanggal_bayar=?, bukti=?, catatan=? WHERE id=?")
          ->execute([$_POST['metode'], $jml, $_POST['status'], $tgl, $bukti ?: $b['bukti'], trim($_POST['catatan']) ?: null, $id]);
      if ($bukti) hapus_gambar('bukti', $b['bukti']);

      sinkron_pembayaran($pdo, $b['pesanan_id'], $_SESSION['admin_id']);
      $pdo->commit();
    } else {
      $ps = $pdo->prepare("SELECT id FROM pesanan WHERE id = ? AND status_pesanan != 'dibatalkan'");
      $ps->execute([(int)$_POST['pesanan_id']]);
      if (!$ps->fetch()) throw new Exception('Pesanan tidak valid atau sudah dibatalkan.');

      catat_pembayaran($pdo, (int)$_POST['pesanan_id'], $_POST['metode'], $jml, $_SESSION['admin_id'], $_POST['status'], $bukti, trim($_POST['catatan']) ?: null, $tgl);
    }

    set_flash('success', 'Pembayaran disimpan. Status pesanan & keuangan telah disesuaikan.');
    redirect(ADMIN_URL . '/pembayaran/index.php');
  } catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('danger', $e->getMessage());
  }
  redirect(ADMIN_URL . '/pembayaran/form.php' . ($id ? "?id=$id" : ''));
}

// Ambil opsi pesanan untuk mode Tambah
$pre = (int)($_GET['pesanan_id'] ?? 0);
$opsi = $b ? [] : $pdo->query("
  SELECT p.id, p.no_pesanan, p.nama_penerima, p.total_bayar, p.metode_pembayaran,
         COALESCE((SELECT SUM(jumlah) FROM pembayaran WHERE pesanan_id = p.id AND status = 'diterima'), 0) AS sudah_bayar
  FROM pesanan p
  WHERE p.status_pesanan != 'dibatalkan'
  ORDER BY (p.status_pembayaran = 'lunas'), p.dibuat_pada DESC
")->fetchAll();

$preRow = null;
foreach ($opsi as $o) {
  if ((int)$o['id'] === $pre) $preRow = $o;
}

page_start($b ? 'Edit Pembayaran' : 'Tambah Pembayaran', 'pembayaran', 'Catat transaksi masuk atau perbarui status verifikasi pembayaran.');
?>

<style>
  .fm-wrap { max-width: 780px; }
  .fm-header { display: flex; justify-content: space-between; align-items: center; padding-bottom: 14px; margin-bottom: 18px; border-bottom: 1px solid #e2e8f0; }
  .fm-header h2 { margin: 0; font-size: 17px; color: #0f172a; }
  
  /* Kotak Ringkasan Tagihan */
  .tagihan-box { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin-bottom: 20px; }
  .tagihan-item small { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; color: #64748b; }
  .tagihan-item strong { display: block; font-size: 16px; color: #0f172a; margin-top: 3px; }
  .tagihan-item.sisa strong { color: #dc2626; }
  .tagihan-item.lunas strong { color: #059669; }

  .label-flex { display: flex; justify-content: space-between; align-items: center; }
  .btn-isi-cepat { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; padding: 2px 8px; border-radius: 5px; font-size: 11.5px; font-weight: 600; cursor: pointer; }
  .btn-isi-cepat:hover { background: #dbeafe; }

  .preview-bukti { display: inline-block; padding: 6px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; margin-bottom: 8px; }
  .preview-bukti img { max-height: 140px; border-radius: 6px; display: block; }
  .fm-footer { display: flex; gap: 10px; margin-top: 22px; padding-top: 16px; border-top: 1px solid #e2e8f0; }
</style>

<div class="panel fm-wrap">
  <div class="fm-header">
    <h2><?= $b ? 'Edit Data Pembayaran #' . clean($b['no_pesanan']) : 'Form Pencatatan Pembayaran Baru' ?></h2>
    <a class="btn btn-abu btn-sm" href="index.php">&larr; Kembali</a>
  </div>

  <form method="POST" enctype="multipart/form-data">
    <?= csrf() ?>

    <?php if (!$b): ?>
      <div class="form-group">
        <label>Pilih Pesanan Pelanggan</label>
        <select name="pesanan_id" id="pilihPesanan" required onchange="perbaruiInfo()">
          <?php foreach ($opsi as $o): $sisa = max(0, $o['total_bayar'] - $o['sudah_bayar']); ?>
            <option value="<?= $o['id'] ?>"
                    data-total="<?= (int)$o['total_bayar'] ?>"
                    data-bayar="<?= (int)$o['sudah_bayar'] ?>"
                    data-sisa="<?= (int)$sisa ?>"
                    data-metode="<?= clean($o['metode_pembayaran']) ?>"
                    <?= $pre === (int)$o['id'] ? 'selected' : '' ?>>
              #<?= clean($o['no_pesanan']) ?> &mdash; <?= clean($o['nama_penerima']) ?> <?= $sisa == 0 ? '(Lunas)' : '(Sisa: ' . rupiah($sisa) . ')' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <!-- Ringkasan Tagihan Otomatis -->
    <div class="tagihan-box">
      <div class="tagihan-item">
        <small>Total Tagihan Pesanan</small>
        <strong id="txtTotal"><?= $b ? rupiah($b['total_bayar']) : 'Rp 0' ?></strong>
      </div>
      <div class="tagihan-item lunas">
        <small>Sudah Terverifikasi</small>
        <strong id="txtBayar"><?= $b ? rupiah($b['dibayar_lain']) : 'Rp 0' ?></strong>
      </div>
      <div class="tagihan-item sisa">
        <small>Sisa Tagihan</small>
        <strong id="txtSisa"><?= $b ? rupiah(max(0, $b['total_bayar'] - $b['dibayar_lain'])) : 'Rp 0' ?></strong>
      </div>
    </div>

    <div class="baris">
      <div class="form-group">
        <label>Metode Pembayaran</label>
        <select name="metode" id="pilihMetode">
          <?php foreach ($metode as $m): ?>
            <option value="<?= clean($m['kode']) ?>" <?= ($b['metode'] ?? ($preRow['metode_pembayaran'] ?? '')) === $m['kode'] ? 'selected' : '' ?>>
              <?= clean($m['nama']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="label-flex">
          <span>Jumlah Pembayaran (Rp)</span>
          <button type="button" class="btn-isi-cepat" onclick="isiSisa()">Isi Sesuai Sisa</button>
        </label>
        <input type="number" min="1" name="jumlah" id="inputJumlah" value="<?= (int)($b['jumlah'] ?? 0) ?>" required>
      </div>
    </div>

    <div class="baris">
      <div class="form-group">
        <label>Status Verifikasi</label>
        <select name="status">
          <?php foreach (['diterima', 'menunggu', 'ditolak'] as $st): ?>
            <option value="<?= $st ?>" <?= ($b['status'] ?? 'diterima') === $st ? 'selected' : '' ?>><?= status_info($st)[0] ?></option>
          <?php endforeach; ?>
        </select>
        <small style="color:#64748b">Status <strong>Diterima</strong> otomatis mencatat uang masuk ke jurnal.</small>
      </div>

      <div class="form-group">
        <label>Tanggal & Waktu Bayar</label>
        <input type="datetime-local" name="tanggal_bayar" value="<?= date('Y-m-d\TH:i', strtotime($b['tanggal_bayar'] ?? 'now')) ?>" required>
      </div>
    </div>

    <div class="baris">
      <div class="form-group">
        <label>Bukti Pembayaran (Gambar)</label>
        <?php if ($b && gambar_url('bukti', $b['bukti'])): ?>
          <div class="preview-bukti"><?= img_tag('bukti', $b['bukti']) ?></div>
        <?php endif; ?>
        <input type="file" name="bukti" accept="image/*">
      </div>

      <div class="form-group">
        <label>Catatan / Keterangan Tambahan</label>
        <input name="catatan" placeholder="Contoh: Transfer BCA a.n. Budi / DP 50%" value="<?= clean($b['catatan'] ?? '') ?>">
        <small style="color:#64748b">Akan tampil sebagai catatan kecil di tabel daftar pembayaran.</small>
      </div>
    </div>

    <div class="fm-footer">
      <button class="btn btn-merah">Simpan Pembayaran</button>
      <a class="btn btn-abu" href="index.php">Batal</a>
    </div>
  </form>
</div>

<script>
  let nilaiSisaSaatIni = <?= $b ? (int)max(0, $b['total_bayar'] - $b['dibayar_lain']) : 0 ?>;

  function perbaruiInfo() {
    const sel = document.getElementById('pilihPesanan');
    if (!sel || !sel.selectedOptions.length) return;
    const opt = sel.selectedOptions[0];
    const total = Number(opt.dataset.total || 0);
    const bayar = Number(opt.dataset.bayar || 0);
    const sisa  = Number(opt.dataset.sisa || 0);

    nilaiSisaSaatIni = sisa > 0 ? sisa : total;
    document.getElementById('txtTotal').textContent = 'Rp ' + total.toLocaleString('id-ID');
    document.getElementById('txtBayar').textContent = 'Rp ' + bayar.toLocaleString('id-ID');
    document.getElementById('txtSisa').textContent  = 'Rp ' + sisa.toLocaleString('id-ID');
    document.getElementById('inputJumlah').value    = nilaiSisaSaatIni;

    if (opt.dataset.metode) {
      document.getElementById('pilihMetode').value = opt.dataset.metode;
    }
  }

  function isiSisa() {
    if (nilaiSisaSaatIni > 0) {
      document.getElementById('inputJumlah').value = nilaiSisaSaatIni;
    }
  }

  <?php if (!$b): ?>
    perbaruiInfo();
  <?php endif; ?>
</script>

<?php page_end(); ?>