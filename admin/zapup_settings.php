<?php
require_once '../config/config.php';
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: " . base_url('auth/login.php'));
    exit();
}
require_once '../libs/zapup_helper.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['simpan_zapup']) || isset($_POST['test_koneksi']))) {
    $base_url = trim((string)($_POST['zapup_base_url'] ?? ''));
    $api_key = trim((string)($_POST['zapup_api_key'] ?? ''));
    $callback_secret = trim((string)($_POST['zapup_callback_secret'] ?? ''));

    if ($base_url === '') {
        $errors[] = 'Base URL ZapUp wajib diisi.';
    } elseif (!preg_match('#^https?://#i', $base_url)) {
        $errors[] = 'Base URL harus diawali http:// atau https://';
    }

    if (empty($errors)) {
        // Simpan apa adanya (hanya buang trailing slash), tanpa default/normalisasi paksa
        $base_url = rtrim($base_url, '/');

        $ok1 = zapup_set_setting($koneksi, 'zapup_base_url', $base_url);
        if (!$ok1) $errors[] = 'Gagal simpan Base URL: ' . zapup_last_error();
        $ok2 = zapup_set_setting($koneksi, 'zapup_api_key', $api_key);
        if (!$ok2) $errors[] = 'Gagal simpan API Key: ' . zapup_last_error();
        $ok3 = zapup_set_setting($koneksi, 'zapup_callback_secret', $callback_secret);
        if (!$ok3) $errors[] = 'Gagal simpan Callback Secret: ' . zapup_last_error();

        if (empty($errors) && isset($_POST['simpan_zapup'])) {
            $success = 'Pengaturan ZapUp berhasil disimpan.';
        }
    }
}

if (isset($_POST['test_koneksi']) && empty($errors)) {
    $res = zapup_get_balance($koneksi);
    if ($res['success']) {
        $saldo = $res['data']['balance'] ?? 0;
        $success = 'Koneksi ZapUp berhasil. Saldo: Rp ' . number_format((float)$saldo, 0, ',', '.');
    } else {
        $detail = $res['error'] ?? 'Unknown error';
        $http = isset($res['http_code']) ? ' (HTTP ' . $res['http_code'] . ')' : '';
        $called = !empty($res['url']) ? ' [' . $res['url'] . ']' : '';
        $errors[] = 'Tes koneksi gagal' . $http . ': ' . $detail . $called;
    }
}

$cfg = zapup_get_config($koneksi);
$page_title = 'Pengaturan ZapUp';
include_once('../header.php');

$callback_url = base_url('api/zapup_callback.php');
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <h4 class="card-title mb-1">Pengaturan ZapUp</h4>
                            <p class="text-muted mb-0">Integrasi H2H ZapUp untuk produk, transaksi, dan saldo.</p>
                        </div>
                        <a href="<?=base_url('admin/backup.php')?>" class="btn btn-sm btn-outline-secondary">Kembali</a>
                    </div>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <?php foreach ($errors as $e): ?>
                                <div><?=htmlspecialchars($e)?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success"><?=htmlspecialchars($success)?></div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <div class="form-group">
                            <label>Base URL ZapUp</label>
                            <input type="text" name="zapup_base_url" class="form-control" value="<?=htmlspecialchars($cfg['base_url'])?>" placeholder="https://api.zapup.id/api/v1/h2h" autocomplete="off" required>
                            <small class="text-muted">Bebas diubah sesuai dokumentasi/perubahan ZapUp. Contoh saat ini: <code>https://api.zapup.id/api/v1/h2h</code></small>
                        </div>
                        <div class="form-group">
                            <label>API Key</label>
                            <input type="password" name="zapup_api_key" class="form-control" value="<?=htmlspecialchars($cfg['api_key'])?>" placeholder="zk_xxxxxxxx.rahasia" autocomplete="off">
                            <small class="text-muted">Dikirim sebagai header <code>X-API-Key</code>.</small>
                        </div>
                        <div class="form-group">
                            <label>Callback Secret</label>
                            <input type="password" name="zapup_callback_secret" class="form-control" value="<?=htmlspecialchars($cfg['callback_secret'])?>" placeholder="Secret untuk verifikasi callback" autocomplete="off">
                            <small class="text-muted">Dipakai verifikasi signature <code>X-Zapup-Signature</code> (HMAC-SHA256 body mentah).</small>
                        </div>
                        <div class="form-group">
                            <label>Callback URL (set di ZapUp)</label>
                            <input type="text" class="form-control" value="<?=htmlspecialchars($callback_url)?>" readonly>
                            <small class="text-muted">Daftarkan URL ini ke admin ZapUp sebagai callback URL.</small>
                        </div>

                        <div class="d-flex" style="gap:8px;flex-wrap:wrap;">
                            <button type="submit" name="simpan_zapup" class="btn btn-primary"><i class="fa fa-save"></i> Simpan</button>
                            <button type="submit" name="test_koneksi" class="btn btn-outline-success"><i class="fa fa-plug"></i> Tes Koneksi / Cek Saldo</button>
                        </div>
                    </form>

                    <hr>
                    <div class="small text-muted">
                        <div><strong>Catatan:</strong></div>
                        <div>- Produk diambil dari endpoint <code>GET /products</code>.</div>
                        <div>- Transaksi dikirim ke <code>POST /transaction</code> dengan <code>ref_id</code> unik.</div>
                        <div>- Status akhir diterima via callback <code>transaction.final</code>.</div>
                        <div>- Saldo ditarik dari <code>GET /balance</code>.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include_once('../footer.php'); ?>
