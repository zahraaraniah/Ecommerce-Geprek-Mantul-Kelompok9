<?php
/**
 * =====================================================================
 * FILE: admin/stok/index.php -- MANAJEMEN STOK & KARTU MUTASI
 * =====================================================================
 */
require_once __DIR__ . '/../includes/bootstrap.php';
need('stok');

// 1. Proses Mutasi / Pengosongan Stok
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $pid = (int)$_POST['produk_id'];
    if (($_POST['aksi'] ?? '') === 'kosongkan') {
      mutasi_stok($pdo, $pid, 'penyesuaian_opname', 0, 'KOSONGKAN', 'Stok dikosongkan oleh admin', $_SESSION['admin_id'], 'set');
      set_flash('success', 'Stok produk berhasil dikosongkan menjadi 0.');
    } else {
      $jenis = $_POST['jenis_mutasi'];
      $jml   = (int)$_POST['jumlah'];
      if (!in_array($jenis, ['masuk_restock', 'retur_masuk', 'penyesuaian_opname'], true)) {
        throw new Exception('Jenis mutasi tidak valid.');
      }

      if ($jenis === 'penyesuaian_opname') {
        if ($jml < 0) throw new Exception('Stok fisik tidak boleh negatif.');
        [$a, $b] = mutasi_stok($pdo, $pid, $jenis, $jml, trim($_POST['nomor_referensi']), trim($_POST['keterangan']), $_SESSION['admin_id'], 'set');
      } else {
        if ($jml <= 0) throw new Exception('Jumlah penambahan stok harus lebih dari 0.');
        [$a, $b] = mutasi_stok($pdo, $pid, $jenis, $jml, trim($_POST['nomor_referensi']), trim($_POST['keterangan']), $_SESSION['admin_id']);
      }
      set_flash('success', "Stok berhasil diperbarui: $a → $b.");
    }
  } catch (Exception $e) {
    set_flash('danger', $e->getMessage());
  }
  redirect(ADMIN_URL . '/stok/index.php');
}

// 2. Ambil Data Produk, Ringkasan Kondisi, & Riwayat Mutasi
$produk  = $pdo->query("SELECT * FROM produk ORDER BY (stok<=0) DESC, (stok<=stok_minimum) DESC, nama_produk")->fetchAll();
$habis   = array_filter($produk, fn($p) => $p['status'] === 'aktif' && $p['stok'] <= 0);
$menipis = array_filter($produk, fn($p) => $p['status'] === 'aktif' && $p['stok'] > 0 && $p['stok'] <= $p['stok_minimum']);
$aman    = array_filter($produk, fn($p) => $p['status'] === 'aktif' && $p['stok'] > $p['stok_minimum']);

$riwayat = $pdo->query("
  SELECT m.*, p.nama_produk, u.nama_lengkap 
  FROM mutasi_stok m 
  JOIN produk p ON m.produk_id = p.id 
  LEFT JOIN pengguna u ON m.pengguna_id = u.id 
  ORDER BY m.tanggal DESC, m.id DESC 
  LIMIT 40
")->fetchAll();

$jl = [
  'masuk_restock'      => ['Restock', 'hijau'],
  'keluar_penjualan' => ['Penjualan', 'biru'],
  'penyesuaian_opname' => ['Opname', 'kuning'],
  'retur_masuk'        => ['Retur', 'abu']
];

$pre      = (int)($_GET['produk'] ?? 0);
$preJenis = $_GET['jenis'] ?? 'masuk_restock';

// Ikon SVG sesuai gaya lembut (Plus, Pensil Edit, Tempat Sampah Hapus)
$ico_tambah = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
$ico_edit   = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
$ico_hapus  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>';

page_start('Manajemen Stok', 'stok', 'Pantau persediaan barang dan catat setiap riwayat keluar-masuk stok.');
?>

<style>
  /* Kartu KPI Ringkasan Stok */
  .stk-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 18px; }
  .stk-card { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 10px; padding: 14px 18px; }
  .stk-card.green { border-left-color: #10b981; }
  .stk-card.amber { border-left-color: #f59e0b; }
  .stk-card.red   { border-left-color: #ef4444; }
  .stk-card small { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; text-transform: uppercase; }
  .stk-card strong { display: block; font-size: 22px; color: #0f172a; margin: 4px 0 2px; }
  .stk-card span { font-size: 12px; color: #64748b; }

  /* Layout Grid Utama */
  .stk-grid { display: grid; grid-template-columns: minmax(310px, 400px) 1fr; gap: 20px; align-items: start; margin-bottom: 20px; }
  @media (max-width: 900px) { .stk-grid { grid-template-columns: 1fr; } }

  .stk-head { display: flex; justify-content: space-between; align-items: center; padding-bottom: 12px; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; }
  .stk-head h2 { margin: 0; font-size: 16px; color: #0f172a; }
  .badge-mode { font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 6px; background: #ecfdf5; color: #059669; }
  .badge-mode.opname { background: #fef3c7; color: #b45309; }

  /* Sorotan Baris & Angka Stok */
  .row-habis   { background: #fef2f2; }
  .row-menipis { background: #fffbeb; }
  .kode-prod   { display: inline-block; font-family: monospace; font-size: 11.5px; color: #64748b; background: #f1f5f9; padding: 1px 6px; border-radius: 4px; margin-top: 2px; }

  /* Tombol Ikon Kotak Lembut (Persis seperti contoh) */
  .btn-soft { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px; border: none; cursor: pointer; text-decoration: none; transition: transform 0.15s ease, filter 0.15s ease; }
  .btn-soft:hover { transform: translateY(-1px); filter: brightness(0.95); }
  
  .btn-soft-green { background: #dcfce7; color: #15803d; } /* Tambah / Restock */
  .btn-soft-amber { background: #fef3c7; color: #b45309; } /* Edit / Opname (Kuning lembut) */
  .btn-soft-red   { background: #fee2e2; color: #dc2626; } /* Hapus / Kosongkan (Merah lembut) */
</style>

<!-- Peringatan Stok Habis / Menipis -->
<?php if ($habis): ?>
  <div class="alert alert-danger" style="margin-bottom:14px;">
    <?= icon('alert') ?>
    <div><strong>PERINGATAN STOK HABIS:</strong> <?= clean(implode(', ', array_map(fn($p) => $p['nama_produk'], $habis))) ?>. Segera lakukan restock agar tidak kehilangan penjualan.</div>
  </div>
<?php endif; ?>

<?php if ($menipis): ?>
  <div class="alert alert-warn" style="margin-bottom:16px;">
    <?= icon('alert') ?>
    <div><strong>Stok Menipis:</strong> <?= clean(implode(', ', array_map(fn($p) => $p['nama_produk'] . ' (sisa ' . $p['stok'] . ')', $menipis))) ?>.</div>
  </div>
<?php endif; ?>

<!-- Kartu Ringkasan Kondisi Persediaan -->
<div class="stk-kpi">
  <div class="stk-card">
    <small>Total Item Produk</small>
    <strong><?= count($produk) ?></strong>
    <span>Total unit: <?= angka(array_sum(array_column($produk, 'stok'))) ?> pcs</span>
  </div>
  <div class="stk-card green">
    <small>Stok Aman</small>
    <strong><?= count($aman) ?></strong>
    <span>Di atas batas minimum</span>
  </div>
  <div class="stk-card amber">
    <small>Stok Menipis</small>
    <strong><?= count($menipis) ?></strong>
    <span>Perlu dijadwalkan restock</span>
  </div>
  <div class="stk-card red">
    <small>Stok Habis</small>
    <strong><?= count($habis) ?></strong>
    <span>Tidak dapat dipesan user</span>
  </div>
</div>

<!-- Grid Utama: Form Mutasi (Kiri) & Daftar Stok (Kanan) -->
<div class="stk-grid">
  <!-- Panel Kiri: Form Catat Perubahan Stok -->
  <div class="panel" id="formMutasiBox" style="<?= $pre ? 'border-top: 3px solid ' . ($preJenis === 'penyesuaian_opname' ? '#f59e0b' : '#10b981') . ';' : '' ?>">
    <div class="stk-head">
      <h2>Catat Perubahan Stok</h2>
      <span class="badge-mode <?= $preJenis === 'penyesuaian_opname' ? 'opname' : '' ?>">
        <?= $preJenis === 'penyesuaian_opname' ? 'Mode Opname' : 'Restock / Masuk' ?>
      </span>
    </div>

    <form method="POST">
      <?= csrf() ?>
      <div class="form-group">
        <label>Pilih Produk</label>
        <select name="produk_id" required>
          <?php foreach ($produk as $p): ?>
            <option value="<?= $p['id'] ?>" <?= $pre === (int)$p['id'] ? 'selected' : '' ?>>
              <?= clean($p['nama_produk']) ?> (Stok saat ini: <?= $p['stok'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Jenis Mutasi Stok</label>
        <select name="jenis_mutasi" id="jenisMutasi" onchange="ubahHintStok()">
          <option value="masuk_restock" <?= $preJenis === 'masuk_restock' ? 'selected' : '' ?>>Tambah Stok (Restock Masuk)</option>
          <option value="retur_masuk" <?= $preJenis === 'retur_masuk' ? 'selected' : '' ?>>Tambah Stok (Retur Pelanggan)</option>
          <option value="penyesuaian_opname" <?= $preJenis === 'penyesuaian_opname' ? 'selected' : '' ?>>Edit Stok (Opname / Set Angka Fisik)</option>
        </select>
      </div>

      <div class="form-group">
        <label id="labelJumlah">Jumlah Stok Masuk</label>
        <input type="number" name="jumlah" min="0" required placeholder="Masukkan angka...">
        <small id="hintJumlah" style="color:#64748b">Jumlah ini akan ditambahkan ke stok saat ini.</small>
      </div>

      <div class="form-group">
        <label>No. Referensi (Opsional)</label>
        <input name="nomor_referensi" placeholder="Contoh: FAKTUR-001 / OPNAME-01">
      </div>

      <div class="form-group">
        <label>Keterangan (Opsional)</label>
        <input name="keterangan" placeholder="Catatan supplier atau alasan penyesuaian">
      </div>

      <div style="display:flex; gap:8px; margin-top:16px;">
        <button class="btn btn-merah">Simpan Mutasi</button>
        <?php if ($pre): ?>
          <a class="btn btn-abu" href="index.php">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Panel Kanan: Daftar Stok Produk -->
  <div class="panel">
    <div class="stk-head">
      <h2>Daftar Persediaan Produk</h2>
      <span style="font-size:12.5px; color:#64748b">Urutan prioritas stok habis/menipis</span>
    </div>

    <div class="tbl">
      <table>
        <tr>
          <th>Produk</th>
          <th class="c">Stok</th>
          <th class="c">Min.</th>
          <th class="c">Kondisi</th>
          <th class="c">Aksi</th>
        </tr>
        <?php foreach ($produk as $p): $baris_cls = $p['stok'] <= 0 ? 'row-habis' : ($p['stok'] <= $p['stok_minimum'] ? 'row-menipis' : ''); ?>
          <tr class="<?= $baris_cls ?>">
            <td>
              <strong><?= clean($p['nama_produk']) ?></strong><br>
              <span class="kode-prod"><?= clean($p['kode_produk']) ?></span>
            </td>
            <td class="c"><strong style="font-size:15px"><?= angka($p['stok']) ?></strong></td>
            <td class="c" style="color:#64748b"><?= angka($p['stok_minimum']) ?></td>
            <td class="c">
              <?= $p['stok'] <= 0 ? pill('Habis', 'merah') : ($p['stok'] <= $p['stok_minimum'] ? pill('Menipis', 'kuning') : pill('Aman', 'hijau')) ?>
            </td>
            <td class="c">
              <div class="aksi-grup" style="justify-content:center; gap:6px;">
                <a class="btn-soft btn-soft-green" href="?produk=<?= $p['id'] ?>&jenis=masuk_restock#formMutasiBox" title="Tambah / Restock"><?= $ico_tambah ?></a>
                <a class="btn-soft btn-soft-amber" href="?produk=<?= $p['id'] ?>&jenis=penyesuaian_opname#formMutasiBox" title="Edit / Opname Fisik"><?= $ico_edit ?></a>
                <?php if ($p['stok'] > 0): ?>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Kosongkan stok <?= clean($p['nama_produk']) ?> menjadi 0?')">
                    <?= csrf() ?>
                    <input type="hidden" name="aksi" value="kosongkan">
                    <input type="hidden" name="produk_id" value="<?= $p['id'] ?>">
                    <button type="submit" class="btn-soft btn-soft-red" title="Kosongkan Stok (0)"><?= $ico_hapus ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$produk): ?>
          <tr><td colspan="5" class="kosong">Belum ada data produk.</td></tr>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>

<!-- Panel Bawah: Riwayat Mutasi Stok -->
<div class="panel">
  <div class="stk-head">
    <h2>Riwayat Mutasi Stok (40 Terakhir)</h2>
    <span style="font-size:12.5px; color:#64748b">Log kartu stok otomatis & manual</span>
  </div>

  <div class="tbl">
    <table>
      <tr>
        <th>Waktu</th>
        <th>Produk</th>
        <th>Jenis</th>
        <th class="c">Perubahan</th>
        <th class="c">Sebelum</th>
        <th class="c">Sesudah</th>
        <th>Referensi & Keterangan</th>
        <th>Oleh</th>
      </tr>
      <?php foreach ($riwayat as $m):
        [$l, $c] = $jl[$m['jenis_mutasi']];
        $tanda = $m['jenis_mutasi'] === 'keluar_penjualan' ? '−' : ($m['jumlah'] > 0 ? '+' : '');
        $warna_angka = $m['jenis_mutasi'] === 'keluar_penjualan' ? '#dc2626' : '#059669';
      ?>
        <tr>
          <td><?= tgl($m['tanggal'], true) ?></td>
          <td><strong><?= clean($m['nama_produk']) ?></strong></td>
          <td><?= pill($l, $c) ?></td>
          <td class="c"><strong style="color:<?= $warna_angka ?>"><?= $tanda . $m['jumlah'] ?></strong></td>
          <td class="c" style="color:#64748b"><?= $m['stok_sebelum'] ?></td>
          <td class="c"><strong><?= $m['stok_sesudah'] ?></strong></td>
          <td>
            <?= clean($m['nomor_referensi'] ?: '-') ?>
            <?php if (!empty($m['keterangan'])): ?>
              <small style="display:block; color:#64748b; font-size:11.5px"><?= clean($m['keterangan']) ?></small>
            <?php endif; ?>
          </td>
          <td><?= clean($m['nama_lengkap'] ?: 'Pelanggan/Sistem') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$riwayat): ?>
        <tr><td colspan="8" class="kosong">Belum ada riwayat mutasi stok.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</div>

<script>
  function ubahHintStok() {
    const jenis = document.getElementById('jenisMutasi').value;
    const label = document.getElementById('labelJumlah');
    const hint  = document.getElementById('hintJumlah');
    if (jenis === 'penyesuaian_opname') {
      label.textContent = 'Stok Fisik Baru (Opname)';
      hint.textContent  = 'Angka ini akan menggantikan jumlah stok saat ini sesuai hitungan fisik.';
    } else {
      label.textContent = 'Jumlah Stok Masuk';
      hint.textContent  = 'Jumlah ini akan ditambahkan ke stok saat ini.';
    }
  }
  ubahHintStok();
</script>

<?php page_end(); ?>