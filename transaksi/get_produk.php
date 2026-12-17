<?php
/**
 * Endpoint AJAX untuk mengambil produk berdasarkan kategori (sumber: ZapUp).
 */
header('Content-Type: application/json');
include_once('../config/koneksi.php');
require_once '../libs/produk_helper.php';

$produk_list = [];

if (isset($_GET['kategori']) && $_GET['kategori'] !== '') {
    $kategori = $_GET['kategori'];
    $produk_list = getProdukByKategori(null, $kategori, false);
    if (isset($_GET['provider']) && $_GET['provider'] !== '') {
        $provider_filter = trim((string)$_GET['provider']);
        $produk_list = array_values(array_filter($produk_list, function($p) use ($provider_filter) {
            return strcasecmp(trim((string)($p['provider'] ?? '')), $provider_filter) === 0;
        }));
    }
} elseif (isset($_GET['id_bayar']) && $_GET['id_bayar'] !== '') {
    // backward compatibility
    $id_bayar = intval($_GET['id_bayar']);
    if ($id_bayar > 0) {
        $produk_list = getProdukByIdBayar($id_bayar, true);
    } else {
        $produk_list = getProdukByKategori(null, null, true);
    }
} else {
    // Tanpa filter: kembalikan semua produk aktif
    $produk_list = getProdukByKategori(null, null, true);
}

$response = [
    'success' => true,
    'produk' => []
];

foreach ($produk_list as $produk) {
    $meta = function_exists('zapup_kategori_meta') ? zapup_kategori_meta($produk['kategori'] ?? '') : ['icon' => 'fa-box', 'color' => '#6b7280', 'bg' => '#f3f4f6'];
    $response['produk'][] = [
        'id_produk' => $produk['id_produk'] ?? $produk['kode'] ?? '',
        'kode' => $produk['kode'] ?? '',
        'keterangan' => $produk['keterangan'] ?? $produk['produk'] ?? '',
        'produk' => $produk['produk'] ?? '',
        'kategori' => $produk['kategori'] ?? '',
        'kategori_api' => $produk['kategori_api'] ?? '',
        'icon' => $meta['icon'],
        'icon_color' => $meta['color'],
        'icon_bg' => $meta['bg'],
        'provider' => $produk['provider'] ?? '',
        'harga' => (float)($produk['harga'] ?? 0),
        'id_bayar' => $produk['id_bayar'] ?? null,
        'status' => $produk['status'] ?? 1,
        'is_available' => !empty($produk['is_available']),
        'need_inquiry' => !empty($produk['need_inquiry']),
        'is_open_amount' => !empty($produk['is_open_amount']),
        'min_amount' => (float)($produk['min_amount'] ?? 0),
        'max_amount' => (float)($produk['max_amount'] ?? 0),
        'unavailable_reason' => $produk['unavailable_reason'] ?? '',
    ];
}

echo json_encode($response);
exit;
?>
