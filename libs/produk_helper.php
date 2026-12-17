<?php
/**
 * Helper produk - sumber data dari ZapUp API.
 * Fungsi tetap sama agar halaman transaksi tetap kompatibel.
 */
require_once __DIR__ . '/zapup_helper.php';

function zapup_produk_cache($koneksi, $force = false) {
    static $cache = null;
    static $cache_key = null;

    $cfg = function_exists('zapup_get_config') ? zapup_get_config($koneksi) : [];
    $key = ($cfg['base_url'] ?? '') . '|' . (($cfg['api_key'] ?? '') !== '' ? '1' : '0');

    if (!$force && $cache !== null && $cache_key === $key) {
        return $cache;
    }

    $cache_key = $key;
    $cache = [];

    if (!function_exists('zapup_get_products') || !zapup_is_configured($koneksi)) {
        return $cache;
    }

    $res = zapup_get_products($koneksi);
    if (!$res['success'] || !is_array($res['data'])) {
        return $cache;
    }

    foreach ($res['data'] as $p) {
        $code = trim((string)($p['code'] ?? ''));
        if ($code === '') continue;
        $name = (string)($p['name'] ?? $code);
        $category = trim((string)($p['category'] ?? ''));
        if ($category === '') $category = trim((string)($p['provider'] ?? 'LAINNYA'));
        if ($category === '') $category = 'LAINNYA';

        $cache[] = [
            'id_produk' => $code,
            'kode' => $code,
            'keterangan' => $name,
            'produk' => $name,
            'kategori' => $category,
            'provider' => (string)($p['provider'] ?? ''),
            'harga' => (float)($p['price'] ?? 0),
            'status' => !empty($p['is_available']) ? 1 : 0,
            'is_available' => !empty($p['is_available']),
            'unavailable_reason' => (string)($p['unavailable_reason'] ?? ''),
            'need_inquiry' => !empty($p['need_inquiry']),
            'is_open_amount' => !empty($p['is_open_amount']),
            'min_amount' => (float)($p['min_amount'] ?? 0),
            'max_amount' => (float)($p['max_amount'] ?? 0),
            // backward compat
            'id_bayar' => null,
        ];
    }

    usort($cache, function($a, $b) {
        $ka = $a['kategori'].'|'.$a['kode'].'|'.$a['produk'];
        $kb = $b['kategori'].'|'.$b['kode'].'|'.$b['produk'];
        if ($ka == $kb) return 0;
        return ($ka < $kb) ? -1 : 1;
    });

    return $cache;
}

function getProdukByKategori($id_bayar = null, $kategori = null, $only_active = true) {
    global $koneksi;
    $all = zapup_produk_cache($koneksi);
    $out = [];
    foreach ($all as $p) {
        if ($only_active && empty($p['status'])) continue;
        if ($kategori !== null && $kategori !== '') {
            // Cocokkan kategori persis (case-insensitive) agar produk tidak tercampur
            if (strcasecmp(trim((string)$p['kategori']), trim((string)$kategori)) !== 0) continue;
        }
        $out[] = $p;
    }
    return $out;
}

function getProdukByKode($kode) {
    global $koneksi;
    $kode = trim((string)$kode);
    if ($kode === '') return null;
    $all = zapup_produk_cache($koneksi);
    foreach ($all as $p) {
        if (strcasecmp((string)$p['kode'], $kode) === 0) return $p;
    }
    return null;
}

function getAllKategori() {
    global $koneksi;
    $all = zapup_produk_cache($koneksi);
    $map = [];
    foreach ($all as $p) {
        if (empty($p['status'])) continue;
        $cat = (string)$p['kategori'];
        if ($cat === '') $cat = 'LAINNYA';
        if (!isset($map[$cat])) $map[$cat] = 0;
        $map[$cat]++;
    }
    ksort($map);
    $out = [];
    foreach ($map as $cat => $jumlah) {
        $out[] = ['kategori' => $cat, 'jumlah_produk' => $jumlah];
    }
    return $out;
}

function getProdukByIdBayar($id_bayar, $only_active = true) {
    return getProdukByKategori($id_bayar, null, $only_active);
}

function searchProduk($keyword, $only_active = true) {
    global $koneksi;
    $keyword = strtolower(trim((string)$keyword));
    $all = zapup_produk_cache($koneksi);
    $out = [];
    foreach ($all as $p) {
        if ($only_active && empty($p['status'])) continue;
        $hay = strtolower($p['kode'] . ' ' . $p['produk'] . ' ' . $p['kategori'] . ' ' . ($p['provider'] ?? ''));
        if ($keyword === '' || strpos($hay, $keyword) !== false) {
            $out[] = $p;
        }
        if (count($out) >= 100) break;
    }
    return $out;
}

function getProdukStats() {
    global $koneksi;
    $all = zapup_produk_cache($koneksi);
    $stats = [
        'total' => count($all),
        'aktif' => 0,
        'tidak_aktif' => 0,
        'per_kategori' => []
    ];
    $per = [];
    foreach ($all as $p) {
        $isAktif = !empty($p['status']);
        if ($isAktif) $stats['aktif']++; else $stats['tidak_aktif']++;
        $cat = $p['kategori'] ?: 'LAINNYA';
        if (!isset($per[$cat])) $per[$cat] = ['kategori' => $cat, 'jumlah' => 0, 'aktif' => 0];
        $per[$cat]['jumlah']++;
        if ($isAktif) $per[$cat]['aktif']++;
    }
    ksort($per);
    $stats['per_kategori'] = array_values($per);
    return $stats;
}
?>
