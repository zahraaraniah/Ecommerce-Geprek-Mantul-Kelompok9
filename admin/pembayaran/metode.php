<?php
/**
 * FILE: admin/pembayaran/metode.php -- PENGATURAN METODE PEMBAYARAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('pembayaran');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (($_POST['aksi'] ?? '') === 'hapus') {
      $stmt = $pdo->prepare("SELECT kode FROM metode_pembayaran WHERE id = ?");
      $stmt->execute([(int)$_POST['id']]);
      $kode = $stmt->fetchColumn();

      $cek = $pdo->prepare("SELECT (SELECT COUNT(*) FROM pesanan WHERE metode_pembayaran = ?) + (SELECT COUNT(*) FROM pembayaran WHERE metode = ?)");
      $cek->execute([$kode, $kode]);
      if ($cek->fetchColumn() > 0 || in_array($kode, ['transfer_bank', 'COD'], true)) {
        throw new Exception('Metode ini masih dipakai atau merupakan metode bawaan. Nonaktifkan saja.');
      }

      $pdo->prepare("DELETE FROM metode_pembayaran WHERE id = ?")->execute([(int)$_POST['id']]);
      set_flash('success', 'Metode pembayaran dihapus.');
    } else {
      $nama = trim($_POST['nama']);
      if ($nama === '') throw new Exception('Nama metode wajib diisi.');

      if (!empty($_POST['id'])) {
        $pdo->prepare("UPDATE metode_pembayaran SET nama = ?, keterangan = ?, aktif = ? WHERE id = ?")
            ->execute([$nama, trim($_POST['keterangan']), (int)$_POST['aktif'], (int)$_POST['id']]);
      } else {
        $kode = preg_replace('/[^a-z0-9_]+/', '_', strtolower(trim($_POST['kode'])));
        if ($kode === '') throw new Exception('Kode metode wajib diisi (huruf kecil/angka).');
        $pdo->prepare("INSERT INTO metode_pembayaran (kode, nama, keterangan, aktif) VALUES (?, ?, ?, ?)")
            ->execute([$kode, $nama, trim($_POST['keterangan']), (int)$_POST['aktif']]);
      }
      set_flash('success', 'Metode pembayaran berhasil disimpan.');
    }
  } catch (PDOException $e) {
    set_flash('danger', 'Kode metode sudah ada.');
  } catch (Exception $e) {
    set_flash('danger', $e->getMessage());
  }
  redirect(ADMIN_URL . '/pembayaran/metode.php');
}

$e = null;
if (isset($_GET['edit'])) {
  $stmt = $pdo->prepare("SELECT * FROM metode_pembayaran WHERE id = ?");
  $stmt->execute([(int)$_GET['edit']]);
  $e = $stmt->fetch();
}

$list = $pdo->query("
  SELECT m.*, 
         (SELECT COUNT(*) FROM pesanan WHERE metode_pembayaran = m.kode) + 
         (SELECT COUNT(*) FROM pembayaran WHERE metode = m.kode) AS total_pakai
  FROM metode_pembayaran m 
  ORDER BY m.id
")->fetchAll();

// Ikon SVG
$ico_edit  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
$ico_hapus = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

page_start('Metode Pembayaran', 'pembayaran', 'Atur saluran pembayaran dan informasi rekening tujuan.');
$tab = 'metode';
include __DIR__ . '/_tab.php';
?>

<style>
  .mtd-grid { display: grid; grid-template-columns: minmax(300px, 390px) 1fr; gap: 20px; align-items: start; }
  @media (max-width: 860px) { .mtd-grid { grid-template-columns: 1fr; } }

  .mtd-form-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0; }
  .mtd-form-head h2 { margin: 0; font-size: 16px; }
  .badge-mode { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 6px; background: #eff6ff; color: #2563eb; }
  .badge-mode.edit { background: #fef3c7; color: #b45309; }

  .kode-pill { background: #f1f5f9; color: #334155; padding: 3px 8px; border-radius: 6px; font-family: monospace; font-size: 12.5px; font-weight: 600; }
  .tag-sistem { display: inline-block; font-size: 10.5px; color: #64748b; background: #f8fafc; border: 1px solid #e2e8f0; padding: 1px 6px; border-radius: 4px; margin-top: 3px; }
  .ket-text { font-size: 13px; color: #475569; line-height: 1.5; }

  .btn-ico { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 7px; border: 1px solid #e2e8f0; background: #fff; color: #475569; cursor: pointer; text-decoration: none; transition: 0.15s; }
  .btn-ico:hover { background: #f1f5f9; color: #0f172a; }
  .btn-ico.del:hover { background: #fee2e2; color: #dc2626; border-color: #fecaca; }
</style>

<div class="mtd-grid">
  <!-- Panel Kiri: Form Tambah / Edit -->
  <div class="panel" style="<?= $e ? 'border-top: 3px solid #f59e0b;' : '' ?>">
    <div class="mtd-form-head">
      <h2><?= $e ? 'Edit Metode' : 'Tambah Metode Baru' ?></h2>
      <span class="badge-mode <?= $e ? 'edit' : '' ?>"><?= $e ? 'Mode Edit' : 'Baru' ?></span>
    </div>

    <form method="POST">
      <?= csrf() ?>
      <?php if ($e): ?>
        <input type="hidden" name="id" value="<?= $e['id'] ?>">
      <?php endif; ?>

      <div class="form-group">
        <label>Kode Unik Metode</label>
        <input name="kode" value="<?= clean($e['kode'] ?? '') ?>" <?= $e ? 'disabled' : 'required' ?> placeholder="contoh: qris atau midtrans">
        <?php if ($e): ?>
          <small style="color:#64748b">Kode metode tidak dapat diubah setelah dibuat.</small>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label>Nama Tampilan Metode</label>
        <input name="nama" value="<?= clean($e['nama'] ?? '') ?>" required placeholder="contoh: QRIS & Virtual Account">
      </div>

      <div class="form-group">
        <label>Keterangan / Info Rekening</label>
        <textarea name="keterangan" rows="3" placeholder="Contoh: BCA 1234567890 a.n. Nama Toko (Konfirmasi otomatis / manual)"><?= clean($e['keterangan'] ?? '') ?></textarea>
      </div>

      <div class="form-group">
        <label>Status Aktif</label>
        <select name="aktif">
          <option value="1" <?= ($e['aktif'] ?? 1) ? 'selected' : '' ?>>Aktif (Tersedia)</option>
          <option value="0" <?= isset($e) && !$e['aktif'] ? 'selected' : '' ?>>Nonaktif (Disembunyikan)</option>
        </select>
      </div>

      <div style="display:flex; gap:8px; margin-top:16px;">
        <button class="btn btn-merah"><?= $e ? 'Simpan Perubahan' : 'Tambah Metode' ?></button>
        <?php if ($e): ?>
          <a class="btn btn-abu" href="metode.php">Batal</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Panel Kanan: Daftar Metode -->
  <div class="panel">
    <div class="mtd-form-head">
      <h2>Daftar Metode Pembayaran</h2>
      <span style="font-size:12.5px; color:#64748b"><?= count($list) ?> metode terdaftar</span>
    </div>

    <div class="tbl">
      <table>
        <tr>
          <th>Kode</th>
          <th>Metode</th>
          <th>Keterangan</th>
          <th class="c">Transaksi</th>
          <th class="c">Status</th>
          <th class="c">Aksi</th>
        </tr>
        <?php foreach ($list as $m): $is_bawaan = in_array($m['kode'], ['transfer_bank', 'COD'], true); ?>
          <tr>
            <td><span class="kode-pill"><?= clean($m['kode']) ?></span></td>
            <td>
              <strong><?= clean($m['nama']) ?></strong>
              <?php if ($is_bawaan): ?>
                <br><span class="tag-sistem">Bawaan Sistem</span>
              <?php endif; ?>
            </td>
            <td class="ket-text"><?= $m['keterangan'] ? nl2br(clean($m['keterangan'])) : '<span style="color:#94a3b8">-</span>' ?></td>
            <td class="c"><?= angka($m['total_pakai']) ?>x</td>
            <td class="c"><?= pill_status($m['aktif'] ? 'aktif' : 'nonaktif') ?></td>
            <td class="c">
              <div class="aksi-grup" style="justify-content:center; gap:6px;">
                <a class="btn-ico" href="?edit=<?= $m['id'] ?>" title="Edit Metode"><?= $ico_edit ?></a>
                <?php if (!$is_bawaan && $m['total_pakai'] == 0): ?>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Hapus metode pembayaran ini?')">
                    <?= csrf() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                    <button type="submit" class="btn-ico del" title="Hapus Metode"><?= $ico_hapus ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>

<?php page_end(); ?>