<?php
include_once('../config/config.php');

// Start session jika belum
if (!isset($_SESSION)) {
    session_start();
}

// Penghapusan saldo tidak diizinkan. Saldo hanya berkurang karena digunakan.
$_SESSION['hapus_message'] = 'Penghapusan saldo tidak diizinkan. Saldo hanya berkurang karena digunakan.';
$_SESSION['hapus_success'] = false;

header('Location: ' . base_url('saldo/saldo.php'));
exit;
?>
