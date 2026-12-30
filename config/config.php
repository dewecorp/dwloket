<?php
date_default_timezone_set('Asia/Jakarta');

// Environment setting (development/production)
// Ubah ke 'production' saat deploy ke hosting
defined('ENVIRONMENT') or define('ENVIRONMENT', 'development');

if (ENVIRONMENT === 'production') {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../logs/php_errors.log');
} else {
    // Tampilkan error kecuali Notice dan Deprecated agar tidak mengganggu tampilan
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', 1);
}

// Idle timeout: logout hanya jika tidak ada aktivitas > 2 jam
defined('SESSION_IDLE_TIMEOUT') or define('SESSION_IDLE_TIMEOUT', 7200);

// Simpan file session di folder sendiri. Di shared hosting, save_path global dipakai
// bersama aplikasi lain; GC mereka (gc_maxlifetime pendek) bisa menghapus session kita.
$session_dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dwloket_sessions';
if (!is_dir($session_dir)) {
	@mkdir($session_dir, 0700, true);
}
if (is_dir($session_dir) && is_writable($session_dir)) {
	session_save_path($session_dir);
}

// File session disimpan 24 jam; batas idle 2 jam dicek manual di bawah
ini_set('session.gc_maxlifetime', 86400);
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 100);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_lifetime', 86400);

// Nama session unik supaya cookie tidak bentrok dengan aplikasi lain di domain yang sama
session_name('DWLOKETSESSID');
session_set_cookie_params([
	'lifetime' => 86400,
	'path'     => '/',
	'httponly' => true,
	'samesite' => 'Lax',
	'secure'   => !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off',
]);

// Pastikan session_start hanya dipanggil sekali
if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

// Idle timeout: satu-satunya tempat session diinvalidasi karena diam terlalu lama
if (!empty($_SESSION['id_user'])) {
	if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
		$_SESSION = [];
		session_destroy();
		if (PHP_SAPI !== 'cli' && !headers_sent()) {
			header('Location: ' . base_url('auth/login.php') . '?timeout=1');
			exit();
		}
	} elseif (session_status() === PHP_SESSION_ACTIVE) {
		// Refresh waktu aktivitas -> file session tetap segar, tidak kena GC
		$_SESSION['last_activity'] = time();
	}
}

include_once "koneksi.php";

function base_url($url = null) {
    // Deteksi protocol (http/https)
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https://" : "http://";

    // Deteksi host
    $host = $_SERVER['HTTP_HOST'];

    // Hitung subfolder dari SCRIPT_NAME secara dinamis
    // Contoh SCRIPT_NAME: /auth/login.php atau /index.php
    // __DIR__ dari config.php = /home/.../public_html/loket.hdmedia.my.id/config
    // DOCUMENT_ROOT          = /home/.../public_html
    $docroot     = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $project_dir = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

    if ($docroot !== '' && stripos($project_dir, $docroot) === 0) {
        $base_path = substr($project_dir, strlen($docroot));
    } else {
        $base_path = '';
    }

    $root_url = $protocol . $host . $base_path;

    if ($url != null) {
        $url = ltrim((string) $url, '/');
        return $root_url . "/" . $url;
    } else {
        return $root_url;
    }
}

function tgl_indo($tgl) {
$tanggal = substr($tgl, 8, 2);
$bulan = substr($tgl, 5, 2);
$tahun = substr($tgl, 0, 4);
return $tanggal."/".$bulan."/".$tahun;
}

function format_hari_tanggal($waktu)
{
$hari_array = array(
'Minggu',
'Senin',
'Selasa',
'Rabu',
'Kamis',
'Jumat',
'Sabtu'
);
$hr = date('w', strtotime($waktu));
$hari = $hari_array[$hr];
$tanggal = date('j', strtotime($waktu));
$bulan_array = array(
1 => 'Januari',
2 => 'Februari',
3 => 'Maret',
4 => 'April',
5 => 'Mei',
6 => 'Juni',
7 => 'Juli',
8 => 'Agustus',
9 => 'September',
10 => 'Oktober',
11 => 'November',
12 => 'Desember',
);
$bl = date('n', strtotime($waktu));
$bulan = $bulan_array[$bl];
$tahun = date('Y', strtotime($waktu));
$jam = date( 'H:i:s', strtotime($waktu));

//untuk menampilkan hari, tanggal bulan tahun jam
//return "$hari, $tanggal $bulan $tahun $jam";
//untuk menampilkan hari, tanggal bulan tahun
return "$hari, $tanggal $bulan $tahun";
}

function penyebut($nilai) {
		$nilai = abs($nilai);
		$huruf = array("", "Satu", "Dua", "Tiga", "Empat", "Lima", "Enam", "Tujuh", "Delapan", "Sembilan", "Sepuluh", "Sebelas");
		$temp = "";
		if ($nilai < 12) {
			$temp = " ". $huruf[$nilai];
		} else if ($nilai <20) {
			$temp = penyebut($nilai - 10). " Belas";
		} else if ($nilai < 100) {
			$temp = penyebut($nilai/10)." Puluh". penyebut($nilai % 10);
		} else if ($nilai < 200) {
			$temp = " Seratus" . penyebut($nilai - 100);
		} else if ($nilai < 1000) {
			$temp = penyebut($nilai/100) . " Ratus" . penyebut($nilai % 100);
		} else if ($nilai < 2000) {
			$temp = " Seribu" . penyebut($nilai - 1000);
		} else if ($nilai < 1000000) {
			$temp = penyebut($nilai/1000) . " Ribu" . penyebut($nilai % 1000);
		} else if ($nilai < 1000000000) {
			$temp = penyebut($nilai/1000000) . " Juta" . penyebut($nilai % 1000000);
		} else if ($nilai < 1000000000000) {
			$temp = penyebut($nilai/1000000000) . " Milyar" . penyebut(fmod($nilai,1000000000));
		} else if ($nilai < 1000000000000000) {
			$temp = penyebut($nilai/1000000000000) . " Trilyun" . penyebut(fmod($nilai,1000000000000));
		}
		return $temp;
	}

	function terbilang($nilai) {
		if($nilai<0) {
			$hasil = "minus ". trim(penyebut($nilai));
		} else {
			$hasil = trim(penyebut($nilai));
				}
		return $hasil;
	}
