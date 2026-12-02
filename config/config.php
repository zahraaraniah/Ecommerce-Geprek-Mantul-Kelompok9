<?php
/**
 * =====================================================================
 * FILE INI: KONFIGURASI SITUS
 * =====================================================================
 */

// Webhook Midtrans (api/notification.php) mendefinisikan NO_SESSION
// agar request server-ke-server tidak membuat file session sia-sia.
if (!defined('NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    $sessionDir = sys_get_temp_dir();
    if (!empty($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    ini_set('session.gc_maxlifetime', 86400);
    session_set_cookie_params([
        'lifetime' => 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Otomatis deteksi nama folder proyek di localhost dan '' (root) di Wasmer
$rootDir = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$baseUrl = ($docRoot && strpos($rootDir, $docRoot) === 0) ? substr($rootDir, strlen($docRoot)) : '';
define('BASE_URL', rtrim($baseUrl, '/'));

define('SITE_NAME', 'Geprek Mantul');
define('WHATSAPP_ADMIN', '6281234567890');
define('ONGKIR_DEFAULT', 8000);

date_default_timezone_set('Asia/Jakarta');

/**
 * =====================================================================
 * KONFIGURASI MIDTRANS
 * =====================================================================
 */
// Kunci Sandbox dari dashboard baru
define('MIDTRANS_SERVER_KEY', 'SB-Mid-server-XAjCAkeKwAtw6xV1isqELHiz'); 
define('MIDTRANS_CLIENT_KEY', 'SB-Mid-client-iYb.slkhezygFd0w6cYaWWiA');

// WAJIB false karena kita pakai kunci SB- (Sandbox / Uji Coba)
define('MIDTRANS_IS_PRODUCTION', false); 

// Verifikasi sertifikat SSL saat memanggil API Midtrans.
define('MIDTRANS_SSL_VERIFY', false);

define('MIDTRANS_DEBUG', true);
define('MIDTRANS_EXPIRY_MINUTES', 60);

define('MIDTRANS_ENABLED_PAYMENTS', [
    'gopay', 'shopeepay', 'other_qris',
    'bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel', 'other_va',
]);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/midtrans.php';
