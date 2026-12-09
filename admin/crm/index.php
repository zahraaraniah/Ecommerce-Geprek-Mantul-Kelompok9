<?php
/**
 * FILE: admin/crm/index.php -- CRM: PENGATURAN LEADS / CALON PELANGGAN
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('crm');

$daftar_sumber = ['WhatsApp', 'Instagram', 'Walk-in / Outlet', 'GoFood / GrabFood / ShopeeFood', 'Rekomendasi Teman', 'Lainnya'];
$daftar_status = [
  'baru'              => ['Baru', 'pink'],
  'dihubungi'         => ['Dihubungi', 'biru'],
  'prospek'           => ['Prospek Katering/Order', 'kuning'],
  'menjadi_pelanggan' => ['Jadi Pelanggan', 'hijau'],
  'tidak_berminat'    => ['Tidak Berminat', 'abu']
];

// 1. Proses Simpan atau Hapus Lead
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (($_POST['aksi'] ?? '') === 'hapus') {
      $pdo->prepare("DELETE FROM crm_leads WHERE id = ?")->execute([(int)$_POST['id']]);
      set_flash('success', 'Data lead dihapus.');
    } else {
      $nama = trim($_POST['nama']);
      if ($nama === '') throw new Exception('Nama wajib diisi.');

      $status_pilih = isset($daftar_status[$_POST['status']]) ? $_POST['status'] : 'baru';
      $kontak       = trim($_POST['kontak']);
      $id_pelanggan = (int)$_POST['pengguna_id'] ?: null;

      // JANGAN DIUBAH: Penautan otomatis ke akun pelanggan jika WA/Email cocok
      if (!$id_pelanggan && $kontak !== '') {
        $cek_akun = $pdo->prepare("SELECT id FROM pengguna WHERE peran = 'pelanggan' AND (email = ? OR no_telp = ?) LIMIT 1");
        $cek_akun->execute([$kontak, $kontak]);
        $id_pelanggan = $cek_akun->fetchColumn() ?: null;
        if ($id_pelanggan) $status_pilih = 'menjadi_pelanggan';
      }

      $data_simpan = [$nama, $kontak, $_POST['sumber'], $status_pilih, $id_pelanggan, trim($_POST['catatan'])];
      if (!empty($_POST['id'])) {
        $pdo->prepare("UPDATE crm_leads SET nama=?, kontak=?, sumber=?, status=?, pengguna_id=?, catatan=? WHERE id=?")->execute([...$data_simpan, (int)$_POST['id']]);
      } else {
        $pdo->prepare("INSERT INTO crm_leads (nama, kontak, sumber, status, pengguna_id, catatan, dibuat_oleh) VALUES (?,?,?,?,?,?,?)")->execute([...$data_simpan, $_SESSION['admin_id']]);
      }
      set_flash('success', 'Data lead disimpan.' . ($id_pelanggan && $status_pilih === 'menjadi_pelanggan' ? ' Otomatis ditautkan ke akun pelanggan.' : ''));
    }
  } catch (Exception $error) {
    set_flash('danger', $error->getMessage());
  }
  redirect(ADMIN_URL . '/crm/index.php');
}

// 2. Cek Mode Edit & Ambil Daftar Leads
$data_edit = null;
if (isset($_GET['edit'])) {
  $stmt_edit = $pdo->prepare("SELECT * FROM crm_leads WHERE id = ?");
  $stmt_edit->execute([(int)$_GET['edit']]);
  $data_edit = $stmt_edit->fetch();
}

$kondisi_sql   = '1=1';
$parameter_sql = [];
if (($_GET['status'] ?? '') !== '') {
  $kondisi_sql = 'l.status = ?';
  $parameter_sql[] = $_GET['status'];
}

$stmt_leads = $pdo->prepare("
  SELECT l.*, u.nama_lengkap AS nama_pelanggan, 
         (SELECT COUNT(*) FROM crm_interaksi i WHERE i.lead_id = l.id) AS jumlah_interaksi 
  FROM crm_leads l 
  LEFT JOIN pengguna u ON l.pengguna_id = u.id 
  WHERE $kondisi_sql 
  ORDER BY l.dibuat_pada DESC
");
$stmt_leads->execute($parameter_sql);
$daftar_leads = $stmt_leads->fetchAll();

$hitung_status    = $pdo->query("SELECT status, COUNT(*) FROM crm_leads GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$total_leads      = array_sum($hitung_status);
$daftar_pelanggan = $pdo->query("SELECT id, nama_lengkap FROM pengguna WHERE peran = 'pelanggan' ORDER BY nama_lengkap")->fetchAll(PDO::FETCH_KEY_PAIR);

page_start('CRM — Ayam Geprek Mantul', 'crm', 'Kelola calon pembeli (katering, acara, harian) dan konversi menjadi pelanggan.');
$tab = 'leads';
include __DIR__ . '/_tab.php';
?>

<!-- Kartu Ringkasan Funnel -->
<div class="crm-kpi">
  <div class="crm-card"><small>Total Leads</small><strong><?= $total_leads ?></strong></div>
  <div class="crm-card blue"><small>Dalam Proses</small><strong><?= (int)($hitung_status['baru'] ?? 0) + (int)($hitung_status['dihubungi'] ?? 0) + (int)($hitung_status['prospek'] ?? 0) ?></strong></div>
  <div class="crm-card green"><small>Jadi Pelanggan</small><strong><?= (int)($hitung_status['menjadi_pelanggan'] ?? 0) ?></strong></div>
  <div class="crm-card amber"><small>Tingkat Konversi</small><strong><?= $total_leads ? round(($hitung_status['menjadi_pelanggan'] ?? 0) / $total_leads * 100) . '%' : '0%' ?></strong></div>
</div>

<!-- Form Tersembunyi (Otomatis terbuka saat klik "+ Tambah Lead Baru" atau tombol Edit) -->
<div id="boxFormLead" class="box-form-lipat <?= $data_edit ? 'terbuka' : '' ?>">
  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
    <h2 style="margin:0; font-size:16px;"><?= $data_edit ? 'Edit Data Lead' : 'Tambah Lead Baru' ?></h2>
    <?php if ($data_edit): ?>
      <a class="btn btn-abu btn-sm" href="index.php">Batal Edit</a>
    <?php else: ?>
      <button type="button" class="btn btn-abu btn-sm" onclick="tutupFormLead()">Tutup Form</button>
    <?php endif; ?>
  </div>

  <form method="POST">
    <?= csrf() ?>
    <?php if ($data_edit): ?><input type="hidden" name="id" value="<?= $data_edit['id'] ?>"><?php endif; ?>

    <div class="grid-form-2">
      <div class="form-group">
        <label>Nama Calon Pelanggan / Instansi</label>
        <input name="nama" value="<?= clean($data_edit['nama'] ?? '') ?>" placeholder="Contoh: Kak Rina / Panitia Kampus" required>
      </div>

      <div class="form-group">
        <label>Kontak (No. WhatsApp / Email)</label>
        <input name="kontak" value="<?= clean($data_edit['kontak'] ?? '') ?>" placeholder="0812xxxx">
      </div>

      <div class="form-group">
        <label>Sumber Prospek</label>
        <select name="sumber">
          <?php foreach ($daftar_sumber as $item_sumber): ?>
            <option <?= ($data_edit['sumber'] ?? '') === $item_sumber ? 'selected' : '' ?>><?= $item_sumber ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Status Prospek</label>
        <select name="status">
          <?php foreach ($daftar_status as $kode_status => [$label_status]): ?>
            <option value="<?= $kode_status ?>" <?= ($data_edit['status'] ?? 'baru') === $kode_status ? 'selected' : '' ?>><?= $label_status ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label>Tautkan ke Akun Pelanggan (Opsional — otomatis jika kontak cocok)</label>
      <select name="pengguna_id">
        <option value="0">— belum memiliki akun —</option>
        <?php foreach ($daftar_pelanggan as $id_plg => $nama_plg): ?>
          <option value="<?= $id_plg ?>" <?= (int)($data_edit['pengguna_id'] ?? 0) === (int)$id_plg ? 'selected' : '' ?>><?= clean($nama_plg) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label>Catatan Kebutuhan</label>
      <textarea name="catatan" rows="2" placeholder="Misal: Tanya paket 30 box Geprek Mozzarella untuk Jumat"><?= clean($data_edit['catatan'] ?? '') ?></textarea>
    </div>

    <div style="display:flex; gap:8px;">
      <button class="btn btn-merah">Simpan Lead</button>
      <?php if ($data_edit): ?>
        <a class="btn btn-abu" href="index.php">Batal</a>
      <?php else: ?>
        <button type="button" class="btn btn-abu" onclick="tutupFormLead()">Batal</button>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Panel Daftar Leads Lebar Penuh -->
<div class="panel">
  <div class="panel-head">
    <h2>Daftar Calon Pelanggan (Leads)</h2>
    <div style="display:flex; gap:8px; align-items:center;">
      <form method="GET" style="margin:0;">
        <select name="status" class="inline-status" data-auto="1">
          <option value="">Semua Status</option>
          <?php foreach ($daftar_status as $kode_status => [$label_status]): ?>
            <option value="<?= $kode_status ?>" <?= ($_GET['status'] ?? '') === $kode_status ? 'selected' : '' ?>><?= $label_status ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <button type="button" class="btn btn-merah btn-sm" onclick="bukaFormLead()">+ Tambah Lead Baru</button>
    </div>
  </div>

  <div class="tbl">
    <table>
      <tr>
        <th style="width:200px;">Nama</th>
        <th style="width:140px;">Kontak</th>
        <th style="width:150px;">Sumber</th>
        <th>Catatan Kebutuhan</th>
        <th class="c" style="width:130px;">Status</th>
        <th class="c" style="width:70px;">Chat</th>
        <th class="c" style="width:115px;">Aksi</th>
      </tr>
      <?php foreach ($daftar_leads as $lead): [$label_status, $warna_status] = $daftar_status[$lead['status']]; ?>
        <tr>
          <td>
            <strong><?= clean($lead['nama']) ?></strong>
            <?php if ($lead['nama_pelanggan']): ?>
              <br><small style="color:#059669">Akun: <?= clean($lead['nama_pelanggan']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= clean($lead['kontak'] ?: '-') ?></td>
          <td><?= clean($lead['sumber']) ?></td>
          <td style="color:#475569; line-height:1.45;"><?= clean($lead['catatan'] ?: '-') ?></td>
          <td class="c"><?= pill($label_status, $warna_status) ?></td>
          <td class="c"><?= $lead['jumlah_interaksi'] ?>x</td>
          <td class="c">
            <div class="aksi-grup" style="justify-content:center; gap:5px;">
              <a class="btn-soft btn-soft-blue" href="interaksi.php?lead=<?= $lead['id'] ?>" title="Catat / Lihat Interaksi"><?= $ikon_chat ?></a>
              <a class="btn-soft btn-soft-amber" href="?edit=<?= $lead['id'] ?>" title="Edit Lead"><?= $ikon_edit ?></a>
              <form method="POST" style="display:inline" onsubmit="return confirm('Hapus lead ini beserta riwayat interaksinya?')">
                <?= csrf() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?= $lead['id'] ?>">
                <button type="submit" class="btn-soft btn-soft-red" title="Hapus Lead"><?= $ikon_hapus ?></button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$daftar_leads): ?>
        <tr><td colspan="7" class="kosong">Belum ada data lead.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<script>
  function bukaFormLead() {
    const kotakForm = document.getElementById('boxFormLead');
    kotakForm.classList.add('terbuka');
    kotakForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function tutupFormLead() {
    document.getElementById('boxFormLead').classList.remove('terbuka');
  }
</script>

<?php page_end(); ?>