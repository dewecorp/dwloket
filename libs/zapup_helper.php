<?php
/**
 * Helper ZapUp H2H.
 * Simpan config di tb_settings: zapup_base_url, zapup_api_key, zapup_callback_secret.
 */

function zapup_ensure_settings_table($koneksi) {
    $sql = "CREATE TABLE IF NOT EXISTS tb_settings (
        id INT NOT NULL AUTO_INCREMENT,
        setting_key VARCHAR(100) NOT NULL,
        setting_value TEXT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_setting_key (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    @$koneksi->query($sql);
}

function zapup_get_setting($koneksi, $key, $default = '') {
    if (!$koneksi) return $default;
    zapup_ensure_settings_table($koneksi);
    $stmt = $koneksi->prepare("SELECT setting_value FROM tb_settings WHERE setting_key = ? LIMIT 1");
    if (!$stmt) return $default;
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) return $default;
    $val = $row['setting_value'];
    return ($val === null || $val === '') ? $default : $val;
}

function zapup_set_setting($koneksi, $key, $value) {
    if (!$koneksi) return false;
    zapup_ensure_settings_table($koneksi);
    $stmt = $koneksi->prepare("INSERT INTO tb_settings (setting_key, setting_value) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    if (!$stmt) return false;
    $stmt->bind_param('ss', $key, $value);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function zapup_get_config($koneksi) {
    $base = trim((string)zapup_get_setting($koneksi, 'zapup_base_url', 'https://api.zapup.id/api/open-api/v1/h2h'));
    $base = rtrim($base, '/');
    return [
        'base_url' => $base,
        'api_key' => trim((string)zapup_get_setting($koneksi, 'zapup_api_key', '')),
        'callback_secret' => trim((string)zapup_get_setting($koneksi, 'zapup_callback_secret', '')),
    ];
}

function zapup_is_configured($koneksi) {
    $cfg = zapup_get_config($koneksi);
    return $cfg['base_url'] !== '' && $cfg['api_key'] !== '';
}

function zapup_http_request($method, $url, $api_key, $payload = null, $timeout = 30) {
    $ch = curl_init();
    $headers = [
        'Accept: application/json',
        'X-API-Key: ' . $api_key,
    ];
    $method = strtoupper($method);
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    if ($payload !== null) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    }

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno) {
        return [
            'success' => false,
            'http_code' => 0,
            'error' => 'cURL error: ' . $error,
            'data' => null,
            'raw' => null,
            'url' => $url,
        ];
    }

    $decoded = json_decode((string)$body, true);
    $api_error = null;
    $api_data = null;
    if (is_array($decoded)) {
        $api_data = $decoded['data'] ?? null;
        $api_error = $decoded['error'] ?? null;
    }

    $ok = $http_code >= 200 && $http_code < 300 && $api_error === null;
    $err_msg = null;
    if (!$ok) {
        if (is_array($api_error)) {
            $err_msg = $api_error['message'] ?? json_encode($api_error, JSON_UNESCAPED_UNICODE);
        } elseif (is_string($api_error) && $api_error !== '') {
            $err_msg = $api_error;
        } elseif (is_array($decoded) && isset($decoded['message'])) {
            $err_msg = $decoded['message'];
        } else {
            $err_msg = 'HTTP ' . $http_code;
        }
    }

    return [
        'success' => $ok,
        'http_code' => $http_code,
        'error' => $err_msg,
        'data' => $api_data,
        'raw' => $decoded,
        'body' => $body,
        'url' => $url,
    ];
}

function zapup_api_get($koneksi, $path, $timeout = 30) {
    $cfg = zapup_get_config($koneksi);
    if ($cfg['api_key'] === '') {
        return ['success' => false, 'http_code' => 0, 'error' => 'API key ZapUp belum diatur', 'data' => null];
    }
    $url = $cfg['base_url'] . '/' . ltrim($path, '/');
    return zapup_http_request('GET', $url, $cfg['api_key'], null, $timeout);
}

function zapup_api_post($koneksi, $path, $payload, $timeout = 30) {
    $cfg = zapup_get_config($koneksi);
    if ($cfg['api_key'] === '') {
        return ['success' => false, 'http_code' => 0, 'error' => 'API key ZapUp belum diatur', 'data' => null];
    }
    $url = $cfg['base_url'] . '/' . ltrim($path, '/');
    return zapup_http_request('POST', $url, $cfg['api_key'], $payload, $timeout);
}

function zapup_get_balance($koneksi) {
    return zapup_api_get($koneksi, '/balance');
}

function zapup_get_products($koneksi) {
    return zapup_api_get($koneksi, '/products');
}

function zapup_inquiry($koneksi, $product_code, $customer_no) {
    return zapup_api_post($koneksi, '/inquiry', [
        'product_code' => $product_code,
        'customer_no' => $customer_no,
    ]);
}

function zapup_create_transaction($koneksi, $product_code, $customer_no, $ref_id, $amount = null, $max_price = null) {
    $payload = [
        'product_code' => $product_code,
        'customer_no' => $customer_no,
        'ref_id' => $ref_id,
    ];
    if ($amount !== null && $amount !== '' && (float)$amount > 0) {
        $payload['amount'] = (float)$amount;
    }
    if ($max_price !== null && $max_price !== '' && (float)$max_price > 0) {
        $payload['max_price'] = (float)$max_price;
    }
    return zapup_api_post($koneksi, '/transaction', $payload);
}

function zapup_get_transaction_status($koneksi, $ref_id) {
    return zapup_api_get($koneksi, '/transaction/' . rawurlencode($ref_id));
}

function zapup_verify_callback_signature($raw_body, $signature_header, $secret) {
    $secret = (string)$secret;
    $signature_header = trim((string)$signature_header);
    if ($secret === '' || $signature_header === '') return false;
    $expected = 'sha256=' . hash_hmac('sha256', $raw_body, $secret);
    if (function_exists('hash_equals')) {
        return hash_equals($expected, $signature_header);
    }
    return $expected === $signature_header;
}

function zapup_generate_ref_id($prefix = 'DW') {
    try {
        $rand = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    } catch (Exception $e) {
        $rand = strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 6));
    }
    return $prefix . '-' . date('YmdHis') . '-' . $rand;
}

function zapup_map_status($zapup_status) {
    $s = strtolower(trim((string)$zapup_status));
    if ($s === 'success') return ['status' => 'Lunas', 'label' => 'Sukses'];
    if ($s === 'failed') return ['status' => 'Belum', 'label' => 'Gagal'];
    return ['status' => 'Belum', 'label' => 'Pending'];
}
