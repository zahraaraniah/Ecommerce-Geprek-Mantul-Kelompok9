<?php
/**
 * FILE: admin/crm/interaksi.php -- CRM: RIWAYAT INTERAKSI & TINDAK LANJUT
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('crm');

$daftar_jenis = [
  'whatsapp'   => 'WhatsApp',
  'telepon'    => 'Telepon',
  'tatap_muka' => 'Langsung di Outlet',
  'email'      => 'Email / DM Sosmed',
  'lainnya'    => 'Lainnya'
];

// 1. Proses Simpan, Selesai, atau Hapus Interaksi
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $aksi         = $_POST['aksi'] ?? '';
    $id_interaksi = (int)($_POST['id'] ?? 0);

    if ($aksi === 'hapus') {
      $pdo->prepare("DELETE FROM crm_interaksi WHERE id = ?")->execute([$id_interaksi]);
      set_flash('success', 'Catatan interaksi dihapus.');
    } elseif ($aksi === 'selesai') {
      $pdo->prepare("UPDATE crm_interaksi SET tindak_lanjut = NULL WHERE id = ?")->execute([$id_interaksi]);
      set_flash('success', 'Tindak lanjut ditandai selesai.');
    } else {
      $id_pelanggan = (int)($_POST['pengguna_id'] ?? 0) ?: null;
      $id_lead      = (int)($_POST['lead_id'] ?? 0) ?: null;

      if (($id_pelanggan === null) === ($id_lead === null)) {
        throw new Exception('Pilih salah satu: Pelanggan ATAU Lead.');
      }

      $ringkasan = trim($_POST['ringkasan'] ?? '');
      if ($ringkasan === '') {
        throw new Exception('Ringkasan interaksi wajib diisi.');
      }

      $jenis_pilih = isset($daftar_jenis[$_POST['jenis'] ?? '']) ? $_POST['jenis'] : 'lainnya';
      $tgl_lanjut  = !empty($_POST['tindak_lanjut']) ? $_POST['tindak_lanjut'] : null;

      $pdo->prepare("INSERT INTO crm_interaksi (pengguna_id, lead_id, jenis, ringkasan, tindak_lanjut, dibuat_oleh) VALUES (?,?,?,?,?,?)")
          ->execute([$id_pelanggan, $id_lead, $jenis_pilih, $ringkasan, $tgl_lanjut, $_SESSION['admin_id']]);
      set_flash('success', 'Interaksi berhasil dicatat.');
    }
  } catch (Exception $error) {
    set_flash('danger', $error->getMessage());
  }

  $query_balik = !empty($_POST['kembali']) ? '?' . ltrim($_POST['kembali'], '?') : '';
  redirect(ADMIN_URL . '/crm/interaksi.php' . $query_balik);
}

// 2. Filter Data Interaksi
$filter_pelanggan = (int)($_GET['pelanggan'] ?? 0);
$filter_lead      = (int)($_GET['lead'] ?? 0);
$kondisi_sql      = '1=1';
$parameter_sql    = [];

if ($filter_pelanggan > 0) {
  $kondisi_sql .= ' AND i.pengguna_id = ?';
  $parameter_sql[] = $filter_pelanggan;
}
if ($filter_lead > 0) {
  $kondisi_sql .= ' AND i.lead_id = ?';
  $parameter_sql[] = $filter_lead;
}

$stmt_interaksi = $pdo->prepare("
  SELECT i.*, u.nama_lengkap AS nama_pelanggan, l.nama AS nama_lead, a.nama_lengkap AS nama_admin 
  FROM crm_interaksi i 
  LEFT JOIN pengguna u ON i.pengguna_id = u.id 
  LEFT JOIN crm_leads l ON i.lead_id = l.id 
  LEFT JOIN pengguna a ON i.dibuat_oleh = a.id 
  WHERE $kondisi_sql 
  ORDER BY i.dibuat_pada DESC LIMIT 100
");
$stmt_interaksi->execute($parameter_sql);
$daftar_interaksi = $stmt_interaksi->fetchAll();

// 3. Ambil Pengingat & Dropdown Pilihan
$daftar_pengingat = $pdo->query("
  SELECT i.*, COALESCE(u.nama_lengkap, l.nama) AS nama_subjek 
  FROM crm_interaksi i 
  LEFT JOIN pengguna u ON i.pengguna_id = u.id 
  LEFT JOIN crm_leads l ON i.lead_id = l.id 
  WHERE i.tindak_lanjut IS NOT NULL AND i.tindak_lanjut <= CURDATE() 
  ORDER BY i.tindak_lanjut
")->fetchAll();

$daftar_pelanggan = $pdo->query("SELECT id, nama_lengkap FROM pengguna WHERE peran = 'pelanggan' ORDER BY nama_lengkap")->fetchAll(PDO::FETCH_KEY_PAIR);
$daftar_leads     = $pdo->query("SELECT id, nama FROM crm_leads ORDER BY nama")->fetchAll(PDO::FETCH_KEY_PAIR);
$query_sekarang   = $_SERVER['QUERY_STRING'] ?? '';
$form_terbuka     = ($filter_pelanggan > 0 || $filter_lead > 0);

page_start('CRM — Ayam Geprek Mantul', 'crm', 'Log komunikasi, penawaran katering, dan jadwal tindak lanjut pelanggan.');
$tab = 'interaksi';
include __DIR__ . '/_tab.php';
?>

<?php if ($daftar_pengingat): ?>
  <div class="alert alert-warn" style="margin-bottom:16px;">
    <?= icon('alert') ?>
    <div>
      <strong><?= count($daftar_pengingat) ?> Tindak Lanjut Jatuh Tempo:</strong>
      <?= clean(implode(', ', array_map(fn($item) => $item['nama_subjek'] . ' (' . tgl($item['tindak_lanjut']) . ')', $daftar_pengingat))) ?>
    </div>
  </div>
<?php endif; ?>

<div id="boxFormInteraksi" class="box-form-lipat <?= $form_terbuka ? 'terbuka' : '' ?>">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
    <h2 style="margin:0; font-size:16px;">Catat Interaksi Baru</h2>
    <button type="button" class="btn btn-abu btn-sm" onclick="tutupFormInteraksi()">Tutup Form</button>
  </div>

  <form method="POST">
    <?= csrf() ?>
    <input type="hidden" name="kembali" value="<?= clean($query_sekarang) ?>">

    <div class="grid-form-2">
      <div class="form-group">
        <label>Pelanggan Terdaftar</label>
        <select name="pengguna_id">
          <option value="0">— bukan pelanggan terdaftar —</option>
          <?php foreach ($daftar_pelanggan as $id_plg => $nama_plg): ?>
            <option value="<?= $id_plg ?>" <?= $filter_pelanggan === (int)$id_plg ? 'selected' : '' ?>><?= clean($nama_plg) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Atau Calon Pembeli (Lead)</label>
        <select name="lead_id">
          <option value="0">— bukan lead —</option>
          <?php foreach ($daftar_leads as $id_ld => $nama_ld): ?>
            <option value="<?= $id_ld ?>" <?= $filter_lead === (int)$id_ld ? 'selected' : '' ?>><?= clean($nama_ld) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Saluran Komunikasi</label>
        <select name="jenis">
          <?php foreach ($daftar_jenis as $kode_jenis => $label_jenis): ?>
            <option value="<?= $kode_jenis ?>"><?= $label_jenis ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Jadwal Tindak Lanjut (Opsional)</label>
        <input type="date" name="tindak_lanjut">
      </div>
    </div>

    <div class="form-group">
      <label>Ringkasan Pembicaraan / Catatan</label>
      <textarea name="ringkasan" rows="2" required placeholder="Contoh: Konfirmasi pesanan 30 box Geprek Mozzarella, minta sambal dipisah"></textarea>
    </div>

    <div style="display:flex; gap:8px;">
      <button class="btn btn-merah">Simpan Interaksi</button>
      <button type="button" class="btn btn-abu" onclick="tutupFormInteraksi()">Batal</button>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-head">
    <h2>Riwayat Interaksi <?= ($filter_pelanggan || $filter_lead) ? '(Terfilter)' : '' ?></h2>
    <div style="display:flex; gap:8px; align-items:center;">
      <?php if ($filter_pelanggan || $filter_lead): ?>
        <a class="btn btn-abu btn-sm" href="interaksi.php">Tampilkan Semua</a>
      <?php endif; ?>
      <button type="button" class="btn btn-merah btn-sm" onclick="bukaFormInteraksi()">+ Catat Interaksi Baru</button>
    </div>
  </div>

  <div class="tbl">
    <table>
      <tr>
        <th style="width:150px;">Waktu</th>
        <th style="width:180px;">Pelanggan / Lead</th>
        <th style="width:130px;">Saluran</th>
        <th>Ringkasan Pembicaraan</th>
        <th style="width:140px;">Tindak Lanjut</th>
        <th class="c" style="width:90px;">Aksi</th>
      </tr>
      <?php foreach ($daftar_interaksi as $item):
        $sudah_jatuh_tempo = !empty($item['tindak_lanjut']) && $item['tindak_lanjut'] <= date('Y-m-d');
      ?>
        <tr class="<?= $sudah_jatuh_tempo ? 'row-due' : '' ?>">
          <td>
            <?= tgl($item['dibuat_pada'], true) ?><br>
            <small style="color:#64748b">Admin: <?= clean($item['nama_admin'] ?? 'Sistem') ?></small>
          </td>
          <td>
            <strong><?= clean($item['nama_pelanggan'] ?: ($item['nama_lead'] ?: '-')) ?></strong><br>
            <small style="color:#64748b"><?= $item['nama_pelanggan'] ? 'Pelanggan' : 'Lead' ?></small>
          </td>
          <td><?= pill($daftar_jenis[$item['jenis']] ?? $item['jenis'], 'biru') ?></td>
          <td style="line-height:1.5;"><?= nl2br(clean($item['ringkasan'])) ?></td>
          <td>
            <?php if (!empty($item['tindak_lanjut'])): ?>
              <?= tgl($item['tindak_lanjut']) ?>
              <?= $sudah_jatuh_tempo ? '<br>' . pill('Jatuh tempo', 'merah') : '' ?>
            <?php else: ?>
              <span style="color:#94a3b8">-</span>
            <?php endif; ?>
          </td>
          <td class="c">
            <div class="aksi-grup" style="justify-content:center; gap:5px;">
              <?php if (!empty($item['tindak_lanjut'])): ?>
                <form method="POST" style="display:inline">
                  <?= csrf() ?>
                  <input type="hidden" name="aksi" value="selesai">
                  <input type="hidden" name="id" value="<?= $item['id'] ?>">
                  <input type="hidden" name="kembali" value="<?= clean($query_sekarang) ?>">
                  <button type="submit" class="btn-soft btn-soft-green" title="Tandai Selesai"><?= $ikon_cek ?? '✓' ?></button>
                </form>
              <?php endif; ?>
              <form method="POST" style="display:inline" onsubmit="return confirm('Hapus catatan interaksi ini?')">
                <?= csrf() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?= $item['id'] ?>">
                <input type="hidden" name="kembali" value="<?= clean($query_sekarang) ?>">
                <button type="submit" class="btn-soft btn-soft-red" title="Hapus Catatan"><?= $ikon_hapus ?? '×' ?></button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$daftar_interaksi): ?>
        <tr><td colspan="6" class="kosong">Belum ada riwayat interaksi yang tercatat.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<script>
  function bukaFormInteraksi() {
    const kotakForm = document.getElementById('boxFormInteraksi');
    kotakForm.classList.add('terbuka');
    kotakForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function tutupFormInteraksi() {
    document.getElementById('boxFormInteraksi').classList.remove('terbuka');
  }
</script>

<?php page_end(); ?>