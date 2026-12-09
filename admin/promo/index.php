<?php
/**
 * =====================================================================
 * FILE: admin/promo/index.php -- KELOLA PROMO & SYARAT KETENTUAN
 * =====================================================================
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('promo');

// 1. Proses Simpan, Edit, Ubah Status, atau Hapus Promo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $aksi     = $_POST['aksi'] ?? '';
    $id_promo = (int)($_POST['id'] ?? 0);

    if ($aksi === 'hapus') {
      $pdo->prepare("DELETE FROM promo WHERE id = ?")->execute([$id_promo]);
      set_flash('success', 'Promo berhasil dihapus.');
    } elseif ($aksi === 'toggle') {
      $pdo->prepare("UPDATE promo SET status = IF(status='aktif', 'nonaktif', 'aktif') WHERE id = ?")->execute([$id_promo]);
      set_flash('success', 'Status promo berhasil diubah.');
    } else {
      $kode_promo       = strtoupper(trim($_POST['kode_promo']));
      $judul            = trim($_POST['judul']);
      $jenis_diskon     = $_POST['jenis_diskon'];
      $nilai_diskon     = (float)$_POST['nilai_diskon'];
      $maks_potongan    = ($_POST['maksimal_potongan'] !== '' && $jenis_diskon === 'persen') ? (float)$_POST['maksimal_potongan'] : null;
      $minimal_belanja  = (float)$_POST['minimal_belanja'];
      $tanggal_mulai    = $_POST['tanggal_mulai'];
      $tanggal_berakhir = $_POST['tanggal_berakhir'];
      $syarat_ketentuan = trim($_POST['syarat_ketentuan']);
      $status           = $_POST['status'];

      if ($tanggal_berakhir < $tanggal_mulai) {
        throw new Exception('Tanggal berakhir tidak boleh sebelum tanggal mulai.');
      }
      if ($jenis_diskon === 'persen' && $nilai_diskon > 100) {
        throw new Exception('Diskon persen maksimal 100%.');
      }

      $data_simpan = [
        $kode_promo, $judul, $jenis_diskon, $nilai_diskon,
        $maks_potongan, $minimal_belanja, $tanggal_mulai,
        $tanggal_berakhir, $syarat_ketentuan, $status
      ];

      if ($id_promo > 0) {
        $pdo->prepare("
          UPDATE promo 
          SET kode_promo=?, judul=?, jenis_diskon=?, nilai_diskon=?, maksimal_potongan=?, 
              minimal_belanja=?, tanggal_mulai=?, tanggal_berakhir=?, syarat_ketentuan=?, status=? 
          WHERE id=?
        ")->execute([...$data_simpan, $id_promo]);
      } else {
        $pdo->prepare("
          INSERT INTO promo (kode_promo, judul, jenis_diskon, nilai_diskon, maksimal_potongan, minimal_belanja, tanggal_mulai, tanggal_berakhir, syarat_ketentuan, status) 
          VALUES (?,?,?,?,?,?,?,?,?,?)
        ")->execute($data_simpan);
      }

      set_flash('success', 'Data promo berhasil disimpan.');
    }
  } catch (PDOException $error) {
    set_flash('danger', 'Kode promo sudah digunakan, silakan gunakan kode lain.');
  } catch (Exception $error) {
    set_flash('danger', $error->getMessage());
  }
  redirect(ADMIN_URL . '/promo/index.php');
}

// 2. Cek Mode Edit & Ambil Daftar Promo
$data_edit = null;
if (isset($_GET['edit'])) {
  $stmt_edit = $pdo->prepare("SELECT * FROM promo WHERE id = ?");
  $stmt_edit->execute([(int)$_GET['edit']]);
  $data_edit = $stmt_edit->fetch();
}

$daftar_promo = $pdo->query("SELECT * FROM promo ORDER BY (status = 'aktif') DESC, id DESC")->fetchAll();
$hari_ini     = date('Y-m-d');
$total_aktif  = count(array_filter($daftar_promo, fn($item) => $item['status'] === 'aktif' && $item['tanggal_berakhir'] >= $hari_ini));

// Helper untuk mengisi nilai default form dengan aman
function nilai_form($data, $kolom, $default = '') {
  return clean($data[$kolom] ?? $default);
}

$ketentuan_default = "1. Minimal pembelanjaan sesuai ketentuan promo.\n2. Tidak dapat digabung dengan promo lain.\n3. Satu kode promo untuk satu transaksi.\n4. Ayam Geprek Mantul berhak membatalkan promo jika ditemukan kecurangan.";

page_start('Kelola Promo', 'promo', 'Atur kode promo, potongan harga, dan syarat ketentuan untuk pelanggan.');
?>

<style>
  /* Ringkasan KPI Promo */
  .prm-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 18px; }
  .prm-card { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #dc2626; border-radius: 10px; padding: 14px 16px; }
  .prm-card.green { border-left-color: #10b981; }
  .prm-card.amber { border-left-color: #f59e0b; }
  .prm-card small { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; }
  .prm-card strong { display: block; font-size: 20px; color: #0f172a; margin-top: 3px; }

  /* Kotak Form Tersembunyi */
  .box-form-promo { display: none; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
  .box-form-promo.terbuka { display: block; }
  .prm-subjudul { font-size: 12px; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: 0.4px; margin: 16px 0 10px; padding-bottom: 6px; border-bottom: 1px solid #e2e8f0; }
  .prm-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; }
  .prm-grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }

  /* Badge Kode Promo & Status */
  .badge-kode { display: inline-block; font-family: monospace; font-size: 13px; font-weight: 700; letter-spacing: 0.5px; background: #fff1f2; color: #be123c; border: 1px dashed #fda4af; padding: 4px 10px; border-radius: 6px; }
  .btn-toggle-status { background: none; border: none; padding: 0; cursor: pointer; }
  .row-expired { opacity: 0.72; background: #f8fafc; }
</style>

<!-- Kartu Ringkasan Promo -->
<div class="prm-kpi">
  <div class="prm-card">
    <small>Total Promo</small> <strong><?= count($daftar_promo) ?></strong>
  </div>
  <div class="prm-card green">
    <small>Promo Aktif & Berlaku</small> <strong><?= $total_aktif ?></strong>
  </div>
  <div class="prm-card amber">
    <small>Nonaktif / Kedaluwarsa</small> <strong><?= count($daftar_promo) - $total_aktif ?></strong>
  </div>
</div>

<!-- FORM PROMO (Tersembunyi di awal, muncul saat klik "+ Tambah Promo" atau Edit) -->
<div id="boxFormPromo" class="box-form-promo <?= $data_edit ? 'terbuka' : '' ?>">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
    <h2 style="margin:0; font-size:16px;"><?= $data_edit ? 'Edit Promo: ' . nilai_form($data_edit, 'kode_promo') : 'Tambah Promo Baru' ?></h2>
    <?php if ($data_edit): ?>
      <a href="index.php" class="btn btn-abu btn-sm">Batal Edit</a>
    <?php else: ?>
      <button type="button" class="btn btn-abu btn-sm" onclick="tutupFormPromo()">Tutup Form</button>
    <?php endif; ?>
  </div>

  <form method="POST">
    <?= csrf() ?>
    <?php if ($data_edit): ?>
      <input type="hidden" name="id" value="<?= (int)$data_edit['id'] ?>">
    <?php endif; ?>

    <div class="prm-subjudul">1. Informasi Dasar</div>
    <div class="prm-grid-2">
      <div class="form-group">
        <label>Kode Promo</label>
        <input name="kode_promo" value="<?= nilai_form($data_edit, 'kode_promo') ?>" placeholder="Contoh: MANTUL10" required style="text-transform:uppercase">
      </div>
      <div class="form-group">
        <label>Judul Promo</label>
        <input name="judul" value="<?= nilai_form($data_edit, 'judul') ?>" placeholder="Contoh: Diskon Makan Siang Hemat" required>
      </div>
    </div>

    <div class="prm-subjudul">2. Pengaturan Diskon & Minimal Belanja</div>
    <div class="prm-grid-3">
      <div class="form-group">
        <label>Jenis Diskon</label>
        <select name="jenis_diskon" id="jenisDiskon" onchange="aturInputDiskon()">
          <option value="persen" <?= ($data_edit['jenis_diskon'] ?? 'persen') === 'persen' ? 'selected' : '' ?>>Persen (%)</option>
          <option value="nominal" <?= ($data_edit['jenis_diskon'] ?? '') === 'nominal' ? 'selected' : '' ?>>Nominal (Rp)</option>
        </select>
      </div>

      <div class="form-group">
        <label id="labelNilaiDiskon">Nilai Diskon (%)</label>
        <input type="number" step="0.01" min="1" name="nilai_diskon" value="<?= nilai_form($data_edit, 'nilai_diskon') ?>" placeholder="Contoh: 10" required>
      </div>

      <div class="form-group">
        <label>Maks. Potongan (Rp)</label>
        <input type="number" min="0" name="maksimal_potongan" id="inputMaksPotongan" value="<?= nilai_form($data_edit, 'maksimal_potongan') ?>" placeholder="Kosong = tanpa batas">
      </div>
    </div>

    <div class="prm-grid-2">
      <div class="form-group">
        <label>Minimal Belanja (Rp)</label>
        <input type="number" min="0" name="minimal_belanja" value="<?= nilai_form($data_edit, 'minimal_belanja', '0') ?>" placeholder="0">
      </div>
    </div>

    <div class="prm-subjudul">3. Periode & Status</div>
    <div class="prm-grid-3">
      <div class="form-group">
        <label>Tanggal Mulai</label>
        <input type="date" name="tanggal_mulai" value="<?= nilai_form($data_edit, 'tanggal_mulai', date('Y-m-d')) ?>" required>
      </div>

      <div class="form-group">
        <label>Tanggal Berakhir</label>
        <input type="date" name="tanggal_berakhir" value="<?= nilai_form($data_edit, 'tanggal_berakhir', date('Y-m-d', strtotime('+30 days'))) ?>" required>
      </div>

      <div class="form-group">
        <label>Status</label>
        <select name="status">
          <option value="aktif" <?= ($data_edit['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
          <option value="nonaktif" <?= ($data_edit['status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
      </div>
    </div>

    <div class="prm-subjudul">4. Syarat & Ketentuan</div>
    <div class="form-group">
      <textarea name="syarat_ketentuan" rows="4" required><?= nilai_form($data_edit, 'syarat_ketentuan', $ketentuan_default) ?></textarea>
    </div>

    <div style="display:flex; gap:8px; margin-top:14px;">
      <button type="submit" class="btn btn-merah"><?= $data_edit ? 'Simpan Perubahan' : 'Simpan Promo' ?></button>
      <?php if ($data_edit): ?>
        <a href="index.php" class="btn btn-abu">Batal</a>
      <?php else: ?>
        <button type="button" class="btn btn-abu" onclick="tutupFormPromo()">Batal</button>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- DAFTAR PROMO -->
<div class="panel">
  <div class="panel-head">
    <h2>Daftar Kode Promo</h2>
    <button type="button" class="btn btn-merah btn-sm" onclick="bukaFormPromo()">+ Tambah Promo Baru</button>
  </div>

  <div class="tbl">
    <table>
      <thead>
        <tr>
          <th>Kode Promo</th>
          <th>Judul Promo</th>
          <th>Potongan Diskon</th>
          <th class="r">Min. Belanja</th>
          <th>Periode Berlaku</th>
          <th class="c">Status</th>
          <th class="c">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftar_promo as $promo):
          $sudah_expired = $promo['tanggal_berakhir'] < $hari_ini;
        ?>
          <tr class="<?= $sudah_expired ? 'row-expired' : '' ?>">
            <td>
              <span class="badge-kode"><?= clean($promo['kode_promo']) ?></span>
            </td>
            <td><strong><?= clean($promo['judul']) ?></strong></td>
            <td>
              <strong>
                <?= $promo['jenis_diskon'] === 'persen' ? (float)$promo['nilai_diskon'] . '%' : rupiah($promo['nilai_diskon']) ?>
              </strong>
              <?php if ($promo['maksimal_potongan']): ?>
                <br><small style="color:#64748b">Maks. <?= rupiah($promo['maksimal_potongan']) ?></small>
              <?php endif; ?>
            </td>
            <td class="r"><?= rupiah($promo['minimal_belanja']) ?></td>
            <td>
              <?= tgl($promo['tanggal_mulai']) ?> &ndash; <?= tgl($promo['tanggal_berakhir']) ?>
              <?php if ($sudah_expired): ?>
                <br><small style="color:#dc2626; font-weight:600;">Kedaluwarsa</small>
              <?php endif; ?>
            </td>
            <td class="c">
              <!-- Klik pill status untuk langsung aktif/nonaktifkan promo -->
              <form method="POST" style="display:inline">
                <?= csrf() ?>
                <input type="hidden" name="aksi" value="toggle">
                <input type="hidden" name="id" value="<?= (int)$promo['id'] ?>">
                <button type="submit" class="btn-toggle-status" title="Klik untuk ubah status">
                  <?= pill_status($promo['status']) ?>
                </button>
              </form>
            </td>
            <td class="c">
              <div class="tombol-aksi-produk">
                <a href="?edit=<?= (int)$promo['id'] ?>" class="tombol-ikon-aksi tombol-edit-produk" title="Edit Promo" aria-label="Edit Promo">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>
                </a>
                <span class="tombol-hapus-produk">
                  <?= aksi('', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>', 'tombol-ikon-aksi tombol-hapus-ikon', ['aksi' => 'hapus', 'id' => $promo['id']], 'Anda yakin ingin menghapus promo ini?') ?>
                </span>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$daftar_promo): ?>
          <tr>
            <td colspan="7" class="kosong">Belum ada promo. Klik "+ Tambah Promo Baru" untuk membuat promo.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  function bukaFormPromo() {
    const kotakForm = document.getElementById('boxFormPromo');
    kotakForm.classList.add('terbuka');
    kotakForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function tutupFormPromo() {
    document.getElementById('boxFormPromo').classList.remove('terbuka');
  }
  function aturInputDiskon() {
    const jenis = document.getElementById('jenisDiskon').value;
    const label = document.getElementById('labelNilaiDiskon');
    const maks  = document.getElementById('inputMaksPotongan');
    if (jenis === 'nominal') {
      label.textContent = 'Nilai Potongan (Rp)';
      maks.value = '';
      maks.disabled = true;
      maks.placeholder = 'Tidak berlaku untuk diskon Rp';
    } else {
      label.textContent = 'Nilai Diskon (%)';
      maks.disabled = false;
      maks.placeholder = 'Kosong = tanpa batas';
    }
  }
  aturInputDiskon();
</script>
<?php page_end(); ?>