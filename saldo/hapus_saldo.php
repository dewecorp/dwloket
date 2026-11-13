<?php
// Bersihkan semua output buffer SEBELUM apapun
while (ob_get_level()) {
    ob_end_clean();
}

include_once('../config/config.php');

// Penghapusan saldo tidak diizinkan. Saldo hanya berkurang karena digunakan.
header('Location: ' . base_url('saldo'));
exit;
?>
