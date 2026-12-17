<?php
// Callback ZapUp (transaction.final)
// Harus verifikasi signature HMAC-SHA256 dari body mentah + balas 2xx cepat.

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../libs/zapup_helper.php';

// Baca body mentah SEBELUM apapun
$raw = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_ZAPUP_SIGNATURE'] ?? ($_SERVER['HTTP_X_ZAPUP_SIGNATURE'.''] ?? '');
$event = $_SERVER['HTTP_X_ZAPUP_EVENT'] ?? '';

$cfg = function_exists('zapup_get_config') ? zapup_get_config($koneksi) : [];
$secret = $cfg['callback_secret'] ?? '';

// Jika secret diset, wajib verifikasi signature
if ($secret !== '') {
    $okSig = zapup_verify_callback_signature($raw, $signature, $secret);
    if (!$okSig) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid signature']);
        exit;
    }
}

// Parse payload
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

$ref_id = trim((string)($payload['ref_id'] ?? ''));
$order_no = trim((string)($payload['order_no'] ?? ''));
$status = trim((string)($payload['status'] ?? '')); // success|failed
$sn = isset($payload['sn']) ? (string)$payload['sn'] : null;
$price = isset($payload['price']) ? (float)$payload['price'] : null;
$product_code = trim((string)($payload['product_code'] ?? ''));
$customer_no = trim((string)($payload['customer_no'] ?? ''));

if ($ref_id === '') {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'ref_id missing']);
    exit;
}

// Tentukan status lokal
$localStatus = 'Belum';
if (strtolower($status) === 'success') $localStatus = 'Lunas';
if (strtolower($status) === 'failed') $localStatus = 'Belum';

$zapup_status = strtolower($status);

// Update transaksi berdasarkan ref_id
$stmt = $koneksi->prepare("UPDATE transaksi 
    SET zapup_status = ?, 
        zapup_order_no = COALESCE(NULLIF(?, ''), zapup_order_no),
        zapup_sn = COALESCE(?, zapup_sn),
        zapup_price = COALESCE(?, zapup_price),
        harga_modal = COALESCE(harga_modal, ?),
        status = ?,
        ket = CASE 
            WHEN (ket IS NULL OR ket = '' OR ket LIKE ? ) AND ? <> '' THEN ?
            ELSE ket
        END
    WHERE zapup_ref_id = ? LIMIT 1");

if ($stmt) {
    $ket_like = '%- ' . $product_code . '%';
    $sn_val = $sn !== null ? $sn : '';
    $stmt->bind_param(
        'sssdssssss',
        $zapup_status,
        $order_no,
        $sn_val,
        $price,
        $price,
        $localStatus,
        $ket_like,
        $sn_val,
        $sn_val,
        $ref_id
    );
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
} else {
    $affected = 0;
}

// Log sederhana (opsional)
@file_put_contents(__DIR__ . '/../logs/zapup_callback.log', date('c') . ' ' . $ref_id . ' ' . $zapup_status . ' affected=' . $affected . "\n", FILE_APPEND);

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['success' => true]);
exit;
