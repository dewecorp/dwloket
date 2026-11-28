<?php
include_once('../config/config.php');

// Start session jika belum
if (!isset($_SESSION)) {
    session_start();
}

$deleted_count = 0;
$error_count = 0;
$errors = [];

if (isset($_POST['id_pelanggan']) && is_array($_POST['id_pelanggan'])) {
    foreach ($_POST['id_pelanggan'] as $id_pelanggan) {
        $id_pelanggan = intval($id_pelanggan);

        if ($id_pelanggan > 0) {
            // Ambil data sebelum hapus untuk log
            $stmt_select = $koneksi->prepare("SELECT nama FROM pelanggan WHERE id_pelanggan = ? LIMIT 1");
            $stmt_select->bind_param("i", $id_pelanggan);
            $stmt_select->execute();
            $pel_nama = null;
            $stmt_select->bind_result($pel_nama);
            $nama_pelanggan = '';
            if ($stmt_select->fetch()) {
                $nama_pelanggan = !empty($pel_nama) ? $pel_nama : 'ID: ' . $id_pelanggan;
            }
            $stmt_select->close();

            $stmt_delete = $koneksi->prepare("DELETE FROM pelanggan WHERE id_pelanggan = ?");
            $stmt_delete->bind_param("i", $id_pelanggan);
            
            if ($stmt_delete->execute()) {
                $deleted_count++;
                // Log aktivitas
                if (!empty($nama_pelanggan)) {
                    require_once '../libs/log_activity.php';
                    @log_activity('delete', 'pelanggan', 'Menghapus pelanggan: ' . $nama_pelanggan);
                }
            } else {
                $error_count++;
                $errors[] = "Gagal menghapus pelanggan ID $id_pelanggan: " . $koneksi->error;
            }
            $stmt_delete->close();
        }
    }

    if ($deleted_count > 0) {
        $_SESSION['hapus_message'] = "Berhasil menghapus $deleted_count pelanggan" . ($error_count > 0 ? " (gagal: $error_count)" : "");
        $_SESSION['hapus_success'] = true;
    } else {
        $_SESSION['hapus_message'] = "Gagal menghapus pelanggan. " . implode("; ", $errors);
        $_SESSION['hapus_success'] = false;
    }
} else {
    $_SESSION['hapus_message'] = 'Tidak ada pelanggan yang dipilih untuk dihapus';
    $_SESSION['hapus_success'] = false;
}

header('Location: ' . base_url('pelanggan/pelanggan.php'));
exit;
?>

