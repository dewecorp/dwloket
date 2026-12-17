<?php
header('Content-Type: application/json');
include_once('../config/config.php');
require_once '../libs/zapup_helper.php';

if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$product_code = trim((string)($_POST['product_code'] ?? $_GET['product_code'] ?? ''));
$customer_no = trim((string)($_POST['customer_no'] ?? $_GET['customer_no'] ?? ''));

if ($product_code === '' || $customer_no === '') {
    echo json_encode(['success' => false, 'message' => 'product_code dan customer_no wajib diisi']);
    exit;
}

$res = zapup_inquiry($koneksi, $product_code, $customer_no);
if ($res['success']) {
    echo json_encode(['success' => true, 'data' => $res['data']]);
} else {
    echo json_encode(['success' => false, 'message' => $res['error'] ?? 'Inquiry gagal', 'raw' => $res['raw'] ?? null]);
}
