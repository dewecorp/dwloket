<?php
/**
 * Helper produk - sumber data dari ZapUp API.
 * Produk dikelompokkan ke kategori utama seperti ZapUp (Pulsa, Paket Data,
 * Token PLN, E-Wallet, E-Money, Voucher Game, dll), bukan kategori granular API.
 */
require_once __DIR__ . '/zapup_helper.php';

function zapup_main_category_order() {
    // Urutan & nama kategori utama mengikuti tab daftar harga ZapUp
    return [
        'Pulsa',
        'Paket Data',
        'Internet',
        'Voucher Data',
        'Inject Voucher',
        'Kartu Perdana',
        'Token PLN',
        'PLN Pascabayar',
        'PLN Non Taglist',
        'E-Wallet',
        'Telepon',
        'Telepon & SMS',
        'E-Money',
        'TV',
        'Voucher Game',
        'Tagihan',
        'Lainnya',
    ];
}

function zapup_kategori_meta($kategori) {
    $k = (string)$kategori;
    // Ikon memakai kelas Font Awesome yang tersedia di web ini
    $map = [
        'Pulsa'           => ['icon' => 'fa-mobile',      'color' => '#c9245a', 'bg' => '#ffe7ef', 'desc' => 'Semua operator'],
        'Paket Data'      => ['icon' => 'fa-wifi',        'color' => '#2f5fd0', 'bg' => '#e6efff', 'desc' => 'Kuota internet seluler'],
        'Internet'        => ['icon' => 'fa-globe',       'color' => '#0369a1', 'bg' => '#e0f2fe', 'desc' => 'IndiHome, MyRepublic, dll'],
        'Voucher Data'    => ['icon' => 'fa-ticket-alt',  'color' => '#0f766e', 'bg' => '#e6fffa', 'desc' => 'Voucher kuota'],
        'Inject Voucher'  => ['icon' => 'fa-bolt',        'color' => '#a96800', 'bg' => '#fff4d6', 'desc' => 'Inject voucher'],
        'Kartu Perdana'   => ['icon' => 'fa-id-card',     'color' => '#7c3aed', 'bg' => '#f1eaff', 'desc' => 'Perdana & starter'],
        'Token PLN'       => ['icon' => 'fa-bolt',        'color' => '#a96800', 'bg' => '#fff4d6', 'desc' => 'Prabayar'],
        'PLN Pascabayar'  => ['icon' => 'fa-list-alt',    'color' => '#a96800', 'bg' => '#fff4d6', 'desc' => 'Tagihan listrik'],
        'PLN Non Taglist' => ['icon' => 'fa-list-alt',    'color' => '#a96800', 'bg' => '#fff4d6', 'desc' => 'Non taglist'],
        'E-Wallet'        => ['icon' => 'fa-credit-card', 'color' => '#2f5fd0', 'bg' => '#e6efff', 'desc' => 'DANA, OVO, GoPay...'],
        'Telepon'         => ['icon' => 'fa-tty',         'color' => '#0f766e', 'bg' => '#e6fffa', 'desc' => 'Telepon rumah / PSTN'],
        'Telepon & SMS'   => ['icon' => 'fa-phone',       'color' => '#0f766e', 'bg' => '#e6fffa', 'desc' => 'Paket telepon/SMS'],
        'E-Money'         => ['icon' => 'fa-credit-card', 'color' => '#5b45c9', 'bg' => '#ece8ff', 'desc' => 'Flazz, Brizzi, e-Toll'],
        'TV'              => ['icon' => 'fa-tv',          'color' => '#5b45c9', 'bg' => '#ece8ff', 'desc' => 'TV & parabola'],
        'Voucher Game'    => ['icon' => 'fa-gamepad',     'color' => '#5b45c9', 'bg' => '#ece8ff', 'desc' => 'FF, ML, dan lainnya'],
        'Tagihan'         => ['icon' => 'fa-list-alt',    'color' => '#0f766e', 'bg' => '#e6fffa', 'desc' => 'PDAM & tagihan'],
        'Lainnya'         => ['icon' => 'fa-box',         'color' => '#6b7280', 'bg' => '#f3f4f6', 'desc' => 'Produk lainnya'],
    ];
    return $map[$k] ?? ['icon' => 'fa-folder-open', 'color' => '#6b7280', 'bg' => '#f3f4f6', 'desc' => ''];
}

function zapup_type_to_category($type) {
    $t = strtoupper(trim((string)$type));
    $map = [
        'PULSA' => 'Pulsa',
        'PAKET_INTERNET' => 'Paket Data',
        'PAKET_DATA' => 'Paket Data',
        'DATA' => 'Paket Data',
        'INTERNET' => 'Internet',
        'HOME_INTERNET' => 'Internet',
        'BROADBAND' => 'Internet',
        'VOUCHER_DATA' => 'Voucher Data',
        'VOUCHER' => 'Inject Voucher',
        'INJECT_VOUCHER' => 'Inject Voucher',
        'PERDANA' => 'Kartu Perdana',
        'KARTU_PERDANA' => 'Kartu Perdana',
        'PLN' => 'Token PLN',
        'E-WALLET' => 'E-Wallet',
        'EWALLET' => 'E-Wallet',
        'EMONEY' => 'E-Money',
        'E-MONEY' => 'E-Money',
        'TELEPHONE' => 'Telepon & SMS',
        'TELEPON' => 'Telepon & SMS',
        'HOME_PHONE' => 'Telepon',
        'PSTN' => 'Telepon',
        'TV' => 'TV',
        'GAME' => 'Voucher Game',
        'VOUCHER_GAME' => 'Voucher Game',
        'PDAM' => 'Tagihan',
        'TAGIHAN' => 'Tagihan',
    ];
    return $map[$t] ?? '';
}

/**
 * Ambil peta code => type dari price list publik ZapUp (fallback jika
 * endpoint H2H /products tidak menyertakan field type).
 */
function zapup_public_type_map($koneksi, $force = false) {
    static $map = null;
    if (!$force && is_array($map)) return $map;
    $map = [];

    $cache_file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'zapup_price_types_v1.json';
    if (!$force && is_file($cache_file) && (time() - @filemtime($cache_file)) < 21600) {
        $cached = @json_decode((string)@file_get_contents($cache_file), true);
        if (is_array($cached)) {
            $map = $cached;
            return $map;
        }
    }

    $cfg = function_exists('zapup_get_config') ? zapup_get_config($koneksi) : [];
    $base = $cfg['base_url'] ?? '';
    $parts = $base !== '' ? parse_url($base) : [];
    $origin = (!empty($parts['scheme']) && !empty($parts['host']))
        ? $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '')
        : 'https://api.zapup.id';
    $url = $origin . '/api/open-api/v1/price_list';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body && $code >= 200 && $code < 300) {
            $decoded = json_decode($body, true);
            $items = $decoded['data']['items'] ?? null;
            if (is_array($items)) {
                foreach ($items as $it) {
                    $c = trim((string)($it['code'] ?? ''));
                    $t = trim((string)($it['type'] ?? ''));
                    if ($c !== '' && $t !== '') $map[$c] = $t;
                }
                @file_put_contents($cache_file, json_encode($map));
            }
        }
    }
    return $map;
}

function zapup_refine_category($category, $type, $name, $code, $provider, $api_category) {
    $hay = strtolower($name . ' ' . $code . ' ' . $api_category . ' ' . $provider . ' ' . $type);

    // PLN: pisahkan pascabayar / prabayar (token) / non taglist
    $code_l = strtolower(trim((string)$code));
    $isPln = ($category === 'Token PLN')
        || strpos($hay, 'pln') !== false
        || strpos($hay, 'token listrik') !== false
        || strpos($hay, 'tagihan listrik') !== false
        || strpos($code_l, 'pln') === 0;
    if ($isPln) {
        if (strpos($hay, 'non taglist') !== false || strpos($hay, 'non-taglist') !== false || strpos($hay, 'nontaglist') !== false || strpos($hay, 'non_taglist') !== false) {
            return 'PLN Non Taglist';
        }
        $isPasca = strpos($hay, 'pasca') !== false
            || strpos($hay, 'tagihan listrik') !== false
            || strpos($hay, 'taglist') !== false
            || strpos($hay, 'bill') !== false;
        if ($isPasca && strpos($hay, 'prabayar') === false && strpos($hay, 'pra bayar') === false && strpos($hay, 'prepaid') === false) {
            return 'PLN Pascabayar';
        }
        return 'Token PLN';
    }

    // Internet rumah / broadband (IndiHome, MyRepublic, dll) — deteksi walau type/category sudah diisi
    if (preg_match('/\b(indihome|myrepublic|my republic|biznet|first ?media|mnc ?play|oxygen|iconnet|hifi|hinet|wifi\.id|broadband|home internet|internet rumah|gigabit)\b/', $hay)
        || (preg_match('/\binternet\b/', $hay) && strpos($hay, 'paket data') === false && strpos($hay, 'voucher data') === false)) {
        return 'Internet';
    }

    if ($category !== '') return $category;

    // Fallback keyword jika type tidak tersedia (dari nama/kategori/provider)
    $prov_l = strtolower(trim((string)$provider));
    $api_l = strtolower(trim((string)$api_category));
    $mobile_operator = preg_match('/\b(telkomsel|indosat|xl|axis|tri|three|smartfren|by\.u|byu)\b/', $prov_l);

    // Internet rumah / broadband (IndiHome, MyRepublic, Biznet, dll)
    if (preg_match('/\b(indihome|myrepublic|my republic|biznet|first ?media|mnc ?play|oxygen|iconnet|hifi|hinet|wifi\.id|orbit|broadband|home internet|internet rumah|gigabit)\b/', $hay)) {
        return 'Internet';
    }
    if (!$mobile_operator && preg_match('/\b(internet)\b/', $api_l . ' ' . $prov_l)
        && strpos($api_l, 'paket') === false && strpos($api_l, 'kuota') === false) {
        return 'Internet';
    }

    // Telepon rumah / PSTN
    if (preg_match('/\b(telepon rumah|telkom rumah|pstn|fixed line|home phone|fixed voice)\b/', $hay)) {
        return 'Telepon';
    }
    if (strpos($prov_l, 'telkom') !== false && !$mobile_operator
        && strpos($hay, 'indihome') === false && preg_match('/\b(telepon|telephone|telp|nelpon|rumah)\b/', $hay)) {
        return 'Telepon';
    }
    if (!$mobile_operator && preg_match('/\b(telepon|telephone)\b/', $api_l)
        && strpos($hay, 'paket') === false && strpos($hay, 'pulsa') === false && strpos($hay, 'sms') === false) {
        return 'Telepon';
    }

    if (preg_match('/\b(dana|ovo|gopay|go-pay|shopeepay|shopee pay|linkaja|sakuku|grabpay|e-wallet|ewallet)\b/', $hay)) return 'E-Wallet';
    if (preg_match('/\b(e-?money|emoney|flazz|brizzi|tapcash|e-toll|etoll|e-money)\b/', $hay)) return 'E-Money';
    if (preg_match('/\b(free fire|mobile legends|pubg|genshin|roblox|steam|garena|diamond|diamonds|uc|voucher game|game)\b/', $hay)) return 'Voucher Game';
    if (preg_match('/\b(k-?vision|mola|nex parabola|transvision|indovision|tv|televisi)\b/', $hay)) return 'TV';
    if (preg_match('/\b(voucher data)\b/', $hay)) return 'Voucher Data';
    if (preg_match('/\b(inject voucher)\b/', $hay)) return 'Inject Voucher';
    if (preg_match('/\b(paket internet|paket data|kuota|internet|freedom|happy|bronet|aigo|unlimited|harian|bulanan)\b/', $hay)) return 'Paket Data';
    if (preg_match('/\b(kartu perdana|perdana|starter)\b/', $hay)) return 'Kartu Perdana';
    if (preg_match('/\b(pdam|pertagas|tagihan)\b/', $hay)) return 'Tagihan';
    if (preg_match('/\b(telkomsel|indosat|xl|axis|tri|three|smartfren|smart|by\.u|byu|pulsa|telepon|telephone|sms)\b/', $hay)) {
        if (preg_match('/\b(telepon|telephone|sms)\b/', $hay) && strpos($hay, 'pulsa') === false) return 'Telepon & SMS';
        return 'Pulsa';
    }
    return 'Lainnya';
}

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

    $raw_items = [];
    $need_type_map = false;
    foreach ($res['data'] as $p) {
        $code = trim((string)($p['code'] ?? ''));
        if ($code === '') continue;
        $raw_items[] = $p;
        if (trim((string)($p['type'] ?? '')) === '') $need_type_map = true;
    }
    $type_map = $need_type_map ? zapup_public_type_map($koneksi) : [];

    foreach ($raw_items as $p) {
        $code = trim((string)($p['code'] ?? ''));
        $name = (string)($p['name'] ?? $code);
        $api_category = trim((string)($p['category'] ?? ''));
        $provider = trim((string)($p['provider'] ?? ''));
        $type = trim((string)($p['type'] ?? ''));
        if ($type === '' && isset($type_map[$code])) $type = $type_map[$code];

        $category = zapup_type_to_category($type);
        $category = zapup_refine_category($category, $type, $name, $code, $provider, $api_category);

        $cache[] = [
            'id_produk' => $code,
            'kode' => $code,
            'keterangan' => $name,
            'produk' => $name,
            'kategori' => $category,          // kategori utama (mirip ZapUp)
            'kategori_api' => $api_category,  // kategori granular dari API
            'type' => $type,
            'provider' => $provider,
            'harga' => (float)($p['price'] ?? 0),
            'status' => !empty($p['is_available']) ? 1 : 0,
            'is_available' => !empty($p['is_available']),
            'unavailable_reason' => (string)($p['unavailable_reason'] ?? ''),
            'need_inquiry' => !empty($p['need_inquiry']),
            'is_open_amount' => !empty($p['is_open_amount']),
            'min_amount' => (float)($p['min_amount'] ?? 0),
            'max_amount' => (float)($p['max_amount'] ?? 0),
            'id_bayar' => null,
        ];
    }

    $order = array_flip(zapup_main_category_order());
    usort($cache, function($a, $b) use ($order) {
        $oa = $order[$a['kategori']] ?? 999;
        $ob = $order[$b['kategori']] ?? 999;
        if ($oa !== $ob) return $oa <=> $ob;
        $ka = strtolower($a['provider'] . '|' . $a['kategori_api'] . '|' . $a['produk'] . '|' . $a['kode']);
        $kb = strtolower($b['provider'] . '|' . $b['kategori_api'] . '|' . $b['produk'] . '|' . $b['kode']);
        if ($ka === $kb) return 0;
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
        $cat = trim((string)$p['kategori']);
        if ($cat === '') $cat = 'Lainnya';
        if (!isset($map[$cat])) $map[$cat] = 0;
        $map[$cat]++;
    }
    $order = array_flip(zapup_main_category_order());
    $out = [];
    foreach ($map as $cat => $jumlah) {
        $out[] = [
            'kategori' => $cat,
            'jumlah_produk' => $jumlah,
            '_order' => $order[$cat] ?? 999,
        ];
    }
    usort($out, function($a, $b) {
        if ($a['_order'] !== $b['_order']) return $a['_order'] <=> $b['_order'];
        return strcmp($a['kategori'], $b['kategori']);
    });
    foreach ($out as &$row) { unset($row['_order']); }
    unset($row);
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
        $hay = strtolower($p['kode'] . ' ' . $p['produk'] . ' ' . $p['kategori'] . ' ' . ($p['kategori_api'] ?? '') . ' ' . ($p['provider'] ?? ''));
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
        $cat = $p['kategori'] ?: 'Lainnya';
        if (!isset($per[$cat])) $per[$cat] = ['kategori' => $cat, 'jumlah' => 0, 'aktif' => 0];
        $per[$cat]['jumlah']++;
        if ($isAktif) $per[$cat]['aktif']++;
    }
    $order = array_flip(zapup_main_category_order());
    uasort($per, function($a, $b) use ($order) {
        $oa = $order[$a['kategori']] ?? 999;
        $ob = $order[$b['kategori']] ?? 999;
        if ($oa !== $ob) return $oa <=> $ob;
        return strcmp($a['kategori'], $b['kategori']);
    });
    $stats['per_kategori'] = array_values($per);
    return $stats;
}
?>
