<?php
/** FILE: admin/pembayaran/_tab.php -- tab navigasi modul Pembayaran. */
$t = $tab ?? 'daftar';
$jml_tunggu = isset($pdo) ? (int)$pdo->query("SELECT COUNT(*) FROM pembayaran WHERE status='menunggu'")->fetchColumn() : 0;
?>
<div class="tab">
  <a class="<?= $t === 'daftar' ? 'on' : '' ?>" href="index.php">
    Daftar Pembayaran<?= $jml_tunggu > 0 ? " ($jml_tunggu)" : '' ?>
  </a>
  <a class="<?= $t === 'metode' ? 'on' : '' ?>" href="metode.php">Metode Pembayaran</a>
</div>