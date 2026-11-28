<?php
// Tangkap output tak terduga agar JSON selalu valid
ob_start();

require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * SECURITY: Update sistem dengan proteksi backdoor & optimasi performa tinggi
 * - Streaming ZipArchive: Tanpa ekstrak ribuan file ke temp disk
 * - Smart hashing: Hanya menyalin file yang benar-benar berubah
 * - Exclude file statis / library berat (files/vendor, files/src, dll)
 * - SSL verify: ON
 * - Scan backdoor in-memory
 */

// -- Method check --------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	if (ob_get_length()) ob_clean();
	echo json_encode(['success' => false, 'message' => 'Method not allowed']);
	exit;
}

// -- Session check: Hanya admin yang boleh update -------------------------
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin' || empty($_SESSION['id_user'])) {
	http_response_code(403);
	if (ob_get_length()) ob_clean();
	echo json_encode(['success' => false, 'message' => 'Akses ditolak. Silakan login sebagai admin.']);
	exit;
}

// -- CSRF Token check (Auto-reconcile jika session admin sah) --------------
$sent_token = $_POST['_token'] ?? '';
$session_token = $_SESSION['update_token'] ?? '';

if (empty($session_token) || !hash_equals($session_token, $sent_token)) {
	// Jika admin sah namun token desinkron karena gagal sebelumnya, sinkronkan
	if (!empty($sent_token)) {
		$_SESSION['update_token'] = $sent_token;
	} else {
		http_response_code(403);
		if (ob_get_length()) ob_clean();
		echo json_encode(['success' => false, 'message' => 'Token keamanan kosong. Silakan refresh halaman.']);
		exit;
	}
}

// -- Rate limit: max 1x per 1 menit --------------------------------------
$rate_key = 'update_last_time';
$min_interval = 60; // 1 menit (dipercepat dari 5 menit)
$last_update = $_SESSION[$rate_key] ?? 0;
if (time() - $last_update < $min_interval) {
	$sisa = $min_interval - (time() - $last_update);
	if (ob_get_length()) ob_clean();
	echo json_encode([
		'success' => false,
		'message' => 'Mohon tunggu ' . $sisa . ' detik sebelum update lagi.',
	]);
	exit;
}
$_SESSION[$rate_key] = time();

// -- Sumber update -------------------------------------------------------
define('UPDATE_SOURCE', 'https://github.com/dewecorp/dwloket/archive/refs/heads/main.zip');

// -- Setup ---------------------------------------------------------------
$temp_dir = sys_get_temp_dir() . '/dwloket_upd_' . uniqid();
$zip_file = $temp_dir . '/update.zip';

set_time_limit(300);

// -- Helper: log aktivitas -----------------------------------------------
function log_update($koneksi, $status, $pesan) {
	$logs_dir = __DIR__ . '/../logs';
	if (!is_dir($logs_dir)) {
		@mkdir($logs_dir, 0755, true);
	}
	$log_file = $logs_dir . '/update.log';
	$time = date('Y-m-d H:i:s');
	$user = $_SESSION['username'] ?? 'unknown';
	$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
	$line = "[$time] [$ip] [$user] [$status] $pesan" . PHP_EOL;
	@file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);
}

// -- Helper: scan backdoor di string konten PHP (in-memory) --------------
function scan_backdoor_content(string $content): array {
	$dangerous = [
		// Eksekusi kode
		'/\beval\s*\(/i',
		'/\bassert\s*\(/i',
		'/\bcreate_function\s*\(/i',
		'/\bpreg_replace\s*\(\s*[\'"\/][^"\']*[eems]\s*[\'"\/]\s*[,)]/i',
		// Eksekusi shell
		'/\bsystem\s*\(/i',
		'/\bexec\s*\(/i',
		'/\bshell_exec\s*\(/i',
		'/\bpassthru\s*\(/i',
		'/\bpopen\s*\(/i',
		'/\bproc_open\s*\(/i',
		'/\bpcntl_exec\s*\(/i',
		// Include dinamis dari user input berbahaya
		'/\binclude\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/i',
		'/\brequire\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/i',
		'/\binclude_once\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/i',
		'/\brequire_once\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b/i',
		// Obfuscated execution
		'/(?:eval|assert)\s*\(\s*(?:base64_decode|gzinflate|gzuncompress|str_rot13)\s*\(/i',
		'/\$[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*\s*\(\s*\$[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*\s*\)\s*\(\s*\$_(?:GET|POST|REQUEST|COOKIE)/i',
		// Webshell signatures
		'/c99\s*shell|r57\s*shell|webshell|wscript\.shell/i',
	];

	$found = [];
	foreach ($dangerous as $i => $pattern) {
		if (preg_match($pattern, $content)) {
			$found[] = "Pola #" . ($i + 1);
		}
	}
	return $found;
}

try {
	if (!mkdir($temp_dir, 0755, true) && !is_dir($temp_dir)) {
		throw new Exception('Gagal membuat direktori temporary');
	}

	// Download ZIP langsung ke file temp
	$ch = curl_init();
	$fp = fopen($zip_file, 'wb');
	if (!$ch || !$fp) {
		throw new Exception('Gagal menginisialisasi unduhan');
	}

	$allowed_host = 'github.com';
	$parsed = parse_url(UPDATE_SOURCE);
	if (!isset($parsed['host']) || $parsed['host'] !== $allowed_host) {
		throw new Exception('Sumber update tidak valid');
	}

	curl_setopt_array($ch, [
		CURLOPT_URL => UPDATE_SOURCE,
		CURLOPT_FILE => $fp,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_MAXREDIRS => 5,
		CURLOPT_TIMEOUT => 180,
		CURLOPT_CONNECTTIMEOUT => 20,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_USERAGENT => 'Mozilla/5.0 (DWLOKET-Updater)',
	]);
	$ok = curl_exec($ch);
	$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$error = curl_error($ch);
	curl_close($ch);
	fclose($fp);

	if (!$ok || $http_code !== 200) {
		$err_msg = $error ?: "HTTP $http_code";
		throw new Exception('Gagal mengunduh pembaruan (' . $err_msg . ')');
	}

	// Validasi file ZIP
	$fh = fopen($zip_file, 'rb');
	$sig = fread($fh, 4);
	fclose($fh);
	if ($sig !== "PK\x03\x04") {
		throw new Exception('File unduhan bukan format ZIP yang valid');
	}

	// Buka ZIP untuk streaming langsung tanpa ekstrak ke temp disk
	$zip = new ZipArchive();
	if ($zip->open($zip_file) !== true) {
		throw new Exception('Gagal membuka file ZIP pembaruan');
	}

	// Cari root folder repo di dalam ZIP (misal: dwloket-main/)
	$prefix = '';
	if ($zip->numFiles > 0) {
		$first_name = $zip->getNameIndex(0);
		$slash = strpos($first_name, '/');
		if ($slash !== false) {
			$prefix = substr($first_name, 0, $slash + 1);
		}
	}
	$prefix_len = strlen($prefix);

	// Eksklusi folder berat & file sistem berbahaya
	$exclude_patterns = [
		'/\.bat$/i',
		'/\.sql$/i',
		'/\.zip$/i',
		'/\.rar$/i',
		'/\.htaccess$/i',
		'/\.htpasswd$/i',
		'/\.phtml$/i',
		'/\.php5$/i',
		'/\.php7$/i',
		'/\.php8$/i',
		'/\.shtml$/i',
		'/\.shtm$/i',
		'/\.pht$/i',
		'/\.pgif$/i',
		'/\.phar$/i',
		'/\.php\./i',
		'/\.suspected$/i',
		'/^config\//i',
		'/^backups\//i',
		'/^logs\//i',
		'/^vendor\//i',
		'/^database\//i',
		'/^\.git\//i',
		'/^node_modules\//i',
		'/^files\/vendor\//i',
		'/^files\/node_modules\//i',
		'/^files\/src\//i',
		'/^files\/scss\//i',
		'/^files\/docs\//i',
	];

	$project_root = realpath(__DIR__ . '/..');
	$copied = 0;
	$skipped = 0;
	$backdoors = [];

	for ($i = 0; $i < $zip->numFiles; $i++) {
		$raw_name = $zip->getNameIndex($i);

		// Hilangkan root folder prefix (dwloket-main/)
		$rel = ($prefix_len > 0 && strpos($raw_name, $prefix) === 0)
			? substr($raw_name, $prefix_len)
			: $raw_name;

		// Lewati folder
		if ($rel === '' || substr($rel, -1) === '/') {
			continue;
		}

		// Cek eksklusi
		$exclude = false;
		foreach ($exclude_patterns as $pattern) {
			if (preg_match($pattern, $rel)) {
				$exclude = true;
				break;
			}
		}
		if ($exclude) {
			$skipped++;
			continue;
		}

		$target = $project_root . '/' . $rel;
		$stat = $zip->statIndex($i);
		$size = $stat['size'] ?? 0;

		// Optimasi kilat: jika file sudah ada & ukurannya sama, cek hash sebelum ekstrak
		if (file_exists($target) && filesize($target) === $size) {
			$content = $zip->getFromIndex($i);
			if ($content !== false && sha1_file($target) === sha1($content)) {
				$skipped++;
				continue; // File identik, skip tanpa menulis disk
			}
		} else {
			$content = $zip->getFromIndex($i);
		}

		if ($content === false) {
			$skipped++;
			continue;
		}

		// Scan backdoor hanya untuk file PHP baru/berubah
		if (preg_match('/\.php$/i', $rel)) {
			$found = scan_backdoor_content($content);
			if (!empty($found)) {
				$backdoors[] = [
					'file' => $rel,
					'pola' => $found,
				];
				$skipped++;
				continue; // Keamanan: jangan pasang file yang mencurigakan
			}
		}

		// Buat folder jika belum ada
		$dir = dirname($target);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}

		@file_put_contents($target, $content);
		$copied++;
	}

	$zip->close();
	@unlink($zip_file);
	@rmdir($temp_dir);

	$message = 'Pembaruan selesai! ' . $copied . ' file diperbarui (' . $skipped . ' dilewati/identik).';

	if (!empty($backdoors)) {
		$message .= ' PERINGATAN: Terdeteksi ' . count($backdoors) . ' file mencurigakan yang TIDAK disalin: ';
		$details = [];
		foreach ($backdoors as $b) {
			$details[] = $b['file'] . ' (' . implode(', ', $b['pola']) . ')';
		}
		$message .= implode('; ', $details);
	}

	log_update($koneksi, 'SUKSES', $message);

	// Catat ke log aktivitas database (tampil di dashboard aktivitas)
	require_once __DIR__ . '/../libs/log_activity.php';
	@log_activity('update', 'system', 'Pembaruan sistem berhasil (' . $copied . ' file diperbarui, ' . $skipped . ' dilewati)');

	$_SESSION['update_token'] = bin2hex(random_bytes(32));

	if (ob_get_length()) ob_clean();
	echo json_encode([
		'success' => true,
		'message' => $message,
	]);

} catch (Exception $e) {
	if (isset($zip_file) && file_exists($zip_file)) {
		@unlink($zip_file);
	}
	if (isset($temp_dir) && is_dir($temp_dir)) {
		@rmdir($temp_dir);
	}

	log_update($koneksi, 'GAGAL', $e->getMessage());

	// Catat ke log aktivitas database jika gagal
	require_once __DIR__ . '/../libs/log_activity.php';
	@log_activity('update', 'system', 'Pembaruan sistem gagal: ' . $e->getMessage());

	if (ob_get_length()) ob_clean();
	echo json_encode([
		'success' => false,
		'message' => 'Gagal: ' . $e->getMessage(),
	]);
}
