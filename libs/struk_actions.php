<?php
/**
 * Data struk untuk aksi mobile (Bluetooth / share sosmed).
 * Dipakai oleh cetak_kecil.php, cetak_transaksi.php, dan detail_transaksi.php.
 */

if (!function_exists('struk_is_token_pln')) {
    function struk_is_token_pln($produk, $ket = '')
    {
        $p = strtolower((string) $produk);
        if (strpos($p, 'pasca') !== false || strpos($p, 'taglist') !== false) {
            return false;
        }
        if (strpos($p, 'pln') === false && strpos($p, 'listrik') === false) {
            return false;
        }
        if (strpos($p, 'token') !== false || strpos($p, 'prabayar') !== false || strpos($p, 'prepaid') !== false) {
            return true;
        }
        $digits = preg_replace('/\D+/', '', (string) $ket);
        return strlen($digits) >= 10;
    }
}

if (!function_exists('struk_ket_label')) {
    function struk_ket_label($produk, $ket = '')
    {
        return struk_is_token_pln($produk, $ket) ? 'Token' : 'Keterangan';
    }
}

if (!function_exists('build_struk_actions')) {
    function build_struk_actions(array $data, $produk_display = '')
    {
        $tanggal = !empty($data['tgl']) ? strtotime((string) $data['tgl']) : time();
        if ($tanggal === false) {
            $tanggal = time();
        }

        return [
            'id' => (string) ($data['id_transaksi'] ?? ''),
            'idpel' => (string) ($data['idpel'] ?? ''),
            'nama' => (string) ($data['nama'] ?? ''),
            'produk' => (string) $produk_display,
            'ket' => (string) ($data['ket'] ?? ''),
            'ketLabel' => struk_ket_label($produk_display, (string) ($data['ket'] ?? '')),
            'harga' => 'Rp ' . number_format((float) ($data['harga'] ?? 0), 0, ',', '.'),
            'tanggal' => date('d/m/Y H:i', $tanggal),
            'footer' => [
                'Terima kasih atas pembayarannya',
                'Informasi Hubungi Call Center atau Agen Terdekat',
                'Supported by OrderKuota',
            ],
            'width' => 32,
        ];
    }
}

if (!function_exists('struk_actions_json')) {
    function struk_actions_json(array $struk_actions)
    {
        return json_encode(
            $struk_actions,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }
}
