<?php
function catat_kunjungan($pdo) {
  // 1. Jangan catat jika sedang mengakses area admin atau request AJAX/API
  $uri = $_SERVER['REQUEST_URI'] ?? '/';
  $path = parse_url($uri, PHP_URL_PATH) ?: '/';
  if (strpos($path, '/admin') !== false || strpos($path, '/api') !== false) {
    return;
  }

  // 2. Abaikan halaman utilitas/sistem (login, logout, proses form, dll)
  $halaman_diabaikan = ['login', 'logout', 'register', 'daftar', 'proses', 'callback', 'notifikasi'];
  foreach ($halaman_diabaikan as $kata) {
    if (stripos($path, $kata) !== false) {
      return;
    }
  }

  // 3. Jangan catat jika yang login adalah akun admin/staff
  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
  $role = $_SESSION['role'] ?? $_SESSION['user']['role'] ?? '';
  if (in_array(strtolower($role), ['admin', 'superadmin', 'staff', 'owner'], true)) {
    return;
  }

  // 4. Cooldown 15 menit per halaman agar refresh berulang tidak dihitung ganda
  $kunci_sesi = 'kunjungan_' . md5($path);
  $sekarang = time();
  if (isset($_SESSION[$kunci_sesi]) && ($sekarang - $_SESSION[$kunci_sesi]) < 900) {
    return;
  }
  $_SESSION[$kunci_sesi] = $sekarang;

  // 5. Simpan data kunjungan yang valid ke database
  $tanggal = date('Y-m-d');
  $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
  $pengunjung_hash = hash('sha256', $tanggal . '|' . $ip . '|' . $ua);
  $pengguna_id = $_SESSION['pengguna_id'] ?? $_SESSION['user_id'] ?? $_SESSION['user']['id'] ?? null;

  $nama_halaman = $path;
  if ($path === '/' || $path === '/index.php') {
    $nama_halaman = 'Beranda';
  } elseif (strpos($path, 'katalog/index.php') !== false) {
    $nama_halaman = 'Katalog Menu';
  } elseif (strpos($path, 'katalog/detail.php') !== false) {
    $nama_halaman = 'Detail Produk';
  } elseif (strpos($path, 'cart/index.php') !== false) {
    $nama_halaman = 'Keranjang Belanja';
  } elseif (strpos($path, 'checkout/index.php') !== false) {
    $nama_halaman = 'Halaman Checkout';
  } elseif (strpos($path, 'checkout/bayar.php') !== false) {
    $nama_halaman = 'Pembayaran Midtrans';
  }

  try {
    $stmt = $pdo->prepare("INSERT INTO kunjungan (tanggal, pengunjung_hash, halaman, pengguna_id) VALUES (?, ?, ?, ?)");
    $stmt->execute([$tanggal, $pengunjung_hash, $nama_halaman, $pengguna_id]);
  } catch (Throwable $e) {
    // Biarkan gagal secara diam-diam agar tidak mengganggu tampilan user
  }
}