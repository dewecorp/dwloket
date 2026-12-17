<?php
require_once '../config/config.php';
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: " . base_url('auth/login.php'));
    exit();
}
require_once '../libs/zapup_helper.php';

$page_title = 'Produk ZapUp';
include_once('../header.php');

$products = [];
$error = '';
$cfg = zapup_get_config($koneksi);

if (!zapup_is_configured($koneksi)) {
    $error = 'ZapUp belum dikonfigurasi. Isi Base URL dan API Key dulu.';
} else {
    $res = zapup_get_products($koneksi);
    if ($res['success'] && is_array($res['data'])) {
        $products = $res['data'];
    } else {
        $error = 'Gagal mengambil produk ZapUp: ' . ($res['error'] ?? 'Unknown error');
    }
}

$kategori = [];
foreach ($products as $p) {
    $cat = trim((string)($p['category'] ?? 'LAINNYA'));
    if ($cat === '') $cat = 'LAINNYA';
    $kategori[$cat] = ($kategori[$cat] ?? 0) + 1;
}
ksort($kategori);
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap" style="gap:8px;">
                        <div>
                            <h4 class="card-title mb-1">Produk ZapUp</h4>
                            <p class="text-muted mb-0">Produk diambil langsung dari ZapUp (read-only).</p>
                        </div>
                        <div>
                            <a href="<?=base_url('admin/zapup_settings.php')?>" class="btn btn-sm btn-outline-primary"><i class="fa fa-cog"></i> Pengaturan ZapUp</a>
                        </div>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-warning"><?=htmlspecialchars($error)?></div>
                    <?php endif; ?>

                    <?php if (!$error): ?>
                        <div class="row mb-3">
                            <div class="col-md-4 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Total Produk</div>
                                    <div class="h4 mb-0"><?=count($products)?></div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Kategori</div>
                                    <div class="h4 mb-0"><?=count($kategori)?></div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Sumber</div>
                                    <div class="small mb-0"><code><?=htmlspecialchars($cfg['base_url'])?></code></div>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <input type="text" id="filterProduk" class="form-control" placeholder="Cari kode / nama / kategori / provider...">
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-bordered table-striped" id="tableProdukZapup">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Nama</th>
                                        <th>Kategori</th>
                                        <th>Provider</th>
                                        <th>Harga</th>
                                        <th>Open Amount</th>
                                        <th>Tersedia</th>
                                        <th>Inquiry</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($products as $p): 
                                        $code = (string)($p['code'] ?? '');
                                        $name = (string)($p['name'] ?? '');
                                        $cat = (string)($p['category'] ?? '');
                                        $prov = (string)($p['provider'] ?? '');
                                        $price = (float)($p['price'] ?? 0);
                                        $open = !empty($p['is_open_amount']);
                                        $avail = !empty($p['is_available']);
                                        $need = !empty($p['need_inquiry']);
                                        $reason = (string)($p['unavailable_reason'] ?? '');
                                        $search = strtolower($code.' '.$name.' '.$cat.' '.$prov);
                                    ?>
                                    <tr data-search="<?=htmlspecialchars($search, ENT_QUOTES, 'UTF-8')?>">
                                        <td><code><?=htmlspecialchars($code)?></code></td>
                                        <td><?=htmlspecialchars($name)?></td>
                                        <td><?=htmlspecialchars($cat)?></td>
                                        <td><?=htmlspecialchars($prov)?></td>
                                        <td>Rp <?=number_format($price, 0, ',', '.')?></td>
                                        <td><?=$open ? '<span class="badge badge-info">Ya</span>' : '<span class="badge badge-secondary">Tidak</span>'?></td>
                                        <td>
                                            <?php if ($avail): ?>
                                                <span class="badge badge-success">Ya</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger" title="<?=htmlspecialchars($reason)?>">Tidak</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?=$need ? '<span class="badge badge-warning">Perlu</span>' : '<span class="badge badge-light">Tidak</span>'?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('filterProduk');
    if (!input) return;
    input.addEventListener('input', function() {
        var q = (this.value || '').toLowerCase().trim();
        document.querySelectorAll('#tableProdukZapup tbody tr').forEach(function(tr) {
            var hay = tr.getAttribute('data-search') || '';
            tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
        });
    });
});
</script>
<?php include_once('../footer.php'); ?>
