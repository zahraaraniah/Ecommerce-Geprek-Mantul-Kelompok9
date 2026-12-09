<?php
/** FILE: admin/crm/_tab.php -- Tab Navigasi & Gaya CSS Modul CRM */
$tab_aktif = $tab ?? 'leads';
$jumlah_jatuh_tempo = isset($pdo) ? (int)$pdo->query("SELECT COUNT(*) FROM crm_interaksi WHERE tindak_lanjut IS NOT NULL AND tindak_lanjut <= CURDATE()")->fetchColumn() : 0;

// Ikon SVG
$ikon_chat  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
$ikon_edit  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
$ikon_hapus = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
$ikon_cek   = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
?>

<style>
  .crm-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 18px; }
  .crm-card { background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #dc2626; border-radius: 10px; padding: 14px 16px; }
  .crm-card.blue { border-left-color: #2563eb; }
  .crm-card.green { border-left-color: #10b981; }
  .crm-card.amber { border-left-color: #f59e0b; }
  .crm-card small { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; }
  .crm-card strong { display: block; font-size: 20px; color: #0f172a; margin-top: 3px; }

  /* Kotak Form Tersembunyi (Collapsible) */
  .box-form-lipat { display: none; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px; margin-bottom: 20px; }
  .box-form-lipat.terbuka { display: block; }
  .grid-form-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; }

  /* Tombol Ikon Lembut */
  .btn-soft { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; border: none; cursor: pointer; text-decoration: none; }
  .btn-soft-blue  { background: #dbeafe; color: #1d4ed8; }
  .btn-soft-amber { background: #fef3c7; color: #b45309; }
  .btn-soft-green { background: #dcfce7; color: #15803d; }
  .btn-soft-red   { background: #fee2e2; color: #dc2626; }
  .row-due { background: #fffbeb; }
</style>

<div class="tab">
  <a class="<?= $tab_aktif === 'leads' ? 'on' : '' ?>" href="index.php">Leads / Calon Pembeli</a>
  <a class="<?= $tab_aktif === 'interaksi' ? 'on' : '' ?>" href="interaksi.php">
    Riwayat Interaksi<?= $jumlah_jatuh_tempo > 0 ? " ($jumlah_jatuh_tempo)" : '' ?>
  </a>
  <a class="<?= $tab_aktif === 'analisis' ? 'on' : '' ?>" href="analisis.php">Analisis & Tiering Pelanggan</a>
</div>