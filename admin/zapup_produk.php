<?php
require_once '../config/config.php';
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: " . base_url('auth/login.php'));
    exit();
}
require_once '../libs/zapup_helper.php';
require_once '../libs/produk_helper.php';

$page_title = 'Produk ZapUp';
include_once('../header.php');

$products = [];
$error = '';
$cfg = zapup_get_config($koneksi);

if (!zapup_is_configured($koneksi)) {
    $error = 'ZapUp belum dikonfigurasi. Isi Base URL dan API Key dulu.';
} else {
    $products = zapup_produk_cache($koneksi, true);
    if (empty($products)) {
        $res = zapup_get_products($koneksi);
        if (!$res['success']) {
            $error = 'Gagal mengambil produk ZapUp: ' . ($res['error'] ?? 'Unknown error');
        } else {
            $error = 'Produk ZapUp kosong.';
        }
    }
}

// Kelompokkan produk per kategori utama (sama seperti kategori ZapUp)
$groups = [];
$total_available = 0;
foreach ($products as $p) {
    $cat = trim((string)($p['kategori'] ?? ''));
    if ($cat === '') $cat = 'Lainnya';
    if (!isset($groups[$cat])) $groups[$cat] = [];
    $groups[$cat][] = $p;
    if (!empty($p['is_available'])) $total_available++;
}
$order = array_flip(zapup_main_category_order());
uksort($groups, function($a, $b) use ($order) {
    $oa = $order[$a] ?? 999;
    $ob = $order[$b] ?? 999;
    if ($oa !== $ob) return $oa <=> $ob;
    return strcmp($a, $b);
});
?>
<style>
.zp-admin-pill {
    flex: 0 0 auto; border: 1px solid #ead3dd; background: #fff; border-radius: 9px;
    padding: 6px 12px; font-size: .78rem; font-weight: 600; color: #6b7280; cursor: pointer;
}
.zp-admin-pill.selected { border-color: #c9245a; color: #c9245a; background: #fff5f8; }
.zp-group { margin-bottom: 26px; }
.zp-group-head { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
.zp-group-ico {
    width: 38px; height: 38px; border-radius: 11px; flex: 0 0 38px;
    display: inline-flex; align-items: center; justify-content: center; font-size: 1rem;
}
.zp-group-title { font-size: 1rem; font-weight: 800; color: #1f2937; margin: 0; }
.zp-group-sub { font-size: .74rem; color: #6b7280; }
.zp-prod-card {
    border: 1px solid #f0e1e7; border-radius: 14px; background: #fff; padding: 13px;
    height: 100%; transition: box-shadow .15s, transform .15s, border-color .15s;
}
.zp-prod-card:hover { border-color: #e3b7c8; box-shadow: 0 6px 18px rgba(201,36,90,.10); transform: translateY(-2px); }
.zp-prod-card.is-off { background: #fafafa; }
.zp-prod-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.zp-prod-ico {
    width: 30px; height: 30px; border-radius: 9px; flex: 0 0 30px;
    display: inline-flex; align-items: center; justify-content: center; font-size: .82rem;
}
.zp-prod-code { font-family: monospace; font-size: .78rem; font-weight: 800; color: #374151; word-break: break-all; }
.zp-prod-name { font-size: .86rem; font-weight: 700; color: #111827; line-height: 1.3; min-height: 2.2em; }
.zp-prod-meta { font-size: .7rem; color: #6b7280; margin-top: 4px; line-height: 1.45; }
.zp-prod-meta b { color: #374151; font-weight: 600; }
.zp-prod-price { font-size: 1rem; font-weight: 800; color: #047857; margin-top: 8px; }
.zp-prod-flags { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 8px; }
.zp-prod-flags .badge { font-size: .64rem; font-weight: 600; }
.zp-prod-reason { font-size: .67rem; color: #b91c1c; margin-top: 6px; }
</style>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-breadcrumb">
                <div class="row">
                    <div class="col-7 align-self-center">
                        <h4 class="page-title text-truncate text-dark font-weight-medium mb-1">Produk ZapUp</h4>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb m-0 p-0">
                                <li class="breadcrumb-item"><a href="<?=base_url()?>" class="text-muted">Home</a></li>
                                <li class="breadcrumb-item text-muted active" aria-current="page">Produk ZapUp</li>
                            </ol>
                        </nav>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap" style="gap:8px;">
                        <div>
                            <h4 class="card-title mb-1">Daftar Produk</h4>
                            <p class="text-muted mb-0">Data langsung dari ZapUp H2H (read-only), dikelompokkan per kategori.</p>
                        </div>
                        <div>
                            <a href="<?=base_url('admin/zapup_settings.php')?>" class="btn btn-sm btn-outline-primary"><i class="fa fa-cog"></i> Pengaturan ZapUp</a>
                        </div>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-warning"><?=htmlspecialchars($error)?></div>
                    <?php endif; ?>

                    <?php if (!$error && !empty($products)): ?>
                        <div class="row mb-3">
                            <div class="col-md-3 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Total Produk</div>
                                    <div class="h4 mb-0"><?=number_format(count($products), 0, ',', '.')?></div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Tersedia</div>
                                    <div class="h4 mb-0 text-success"><?=number_format($total_available, 0, ',', '.')?></div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Kategori</div>
                                    <div class="h4 mb-0"><?=count($groups)?></div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-2">
                                <div class="border rounded p-3 bg-light">
                                    <div class="small text-muted">Sumber</div>
                                    <div class="small mb-0 text-break"><code><?=htmlspecialchars($cfg['base_url'])?></code></div>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-3" style="gap:8px 0;">
                            <div class="col-md-5 mb-2 mb-md-0">
                                <div class="input-group">
                                    <div class="input-group-prepend"><span class="input-group-text"><i class="fa fa-search"></i></span></div>
                                    <input type="text" id="filterProduk" class="form-control" placeholder="Cari kode / nama / provider / kategori...">
                                </div>
                            </div>
                            <div class="col-md-7 d-flex align-items-center">
                                <div id="filterKategori" class="d-flex" style="gap:6px; overflow-x:auto; padding-bottom:2px;">
                                    <button type="button" class="zp-admin-pill selected" data-kategori="">Semua (<?=count($products)?>)</button>
                                    <?php foreach ($groups as $cat => $items): ?>
                                        <button type="button" class="zp-admin-pill" data-kategori="<?=htmlspecialchars($cat)?>"><?=htmlspecialchars($cat)?> (<?=count($items)?>)</button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div id="produkGroups">
                            <?php foreach ($groups as $cat => $items):
                                $meta = zapup_kategori_meta($cat);
                            ?>
                            <div class="zp-group" data-group="<?=htmlspecialchars($cat)?>">
                                <div class="zp-group-head">
                                    <span class="zp-group-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?>;"><i class="fa <?=$meta['icon']?>"></i></span>
                                    <div>
                                        <h5 class="zp-group-title"><?=htmlspecialchars($cat)?></h5>
                                        <div class="zp-group-sub"><?=htmlspecialchars($meta['desc'])?> &bull; <?=count($items)?> produk</div>
                                    </div>
                                </div>
                                <div class="row">
                                    <?php foreach ($items as $p):
                                        $code = (string)($p['kode'] ?? '');
                                        $name = (string)($p['produk'] ?? '');
                                        $api_cat = (string)($p['kategori_api'] ?? '');
                                        $prov = (string)($p['provider'] ?? '');
                                        $price = (float)($p['harga'] ?? 0);
                                        $open = !empty($p['is_open_amount']);
                                        $min_amt = (float)($p['min_amount'] ?? 0);
                                        $max_amt = (float)($p['max_amount'] ?? 0);
                                        $avail = !empty($p['is_available']);
                                        $need = !empty($p['need_inquiry']);
                                        $reason = (string)($p['unavailable_reason'] ?? '');
                                        $search = strtolower($code.' '.$name.' '.$api_cat.' '.$prov.' '.$cat);
                                    ?>
                                    <div class="col-xl-3 col-lg-4 col-md-6 col-sm-6 mb-3 zp-prod-col" data-category="<?=htmlspecialchars($cat)?>" data-search="<?=htmlspecialchars($search, ENT_QUOTES, 'UTF-8')?>">
                                        <div class="zp-prod-card<?=$avail ? '' : ' is-off'?>">
                                            <div class="zp-prod-top">
                                                <div class="d-flex align-items-center" style="gap:8px;">
                                                    <span class="zp-prod-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?>;"><i class="fa <?=$meta['icon']?>"></i></span>
                                                    <span class="zp-prod-code"><?=htmlspecialchars($code)?></span>
                                                </div>
                                                <?php if ($avail): ?>
                                                    <span class="badge badge-success">Tersedia</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Gangguan</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="zp-prod-name"><?=htmlspecialchars($name)?></div>
                                            <div class="zp-prod-meta">
                                                <div>Kategori: <b><?=htmlspecialchars($cat)?></b></div>
                                                <?php if ($api_cat !== '' && strcasecmp($api_cat, $cat) !== 0): ?>
                                                    <div>Subkategori: <?=htmlspecialchars($api_cat)?></div>
                                                <?php endif; ?>
                                                <div>Provider: <b><?=htmlspecialchars($prov !== '' ? $prov : '-')?></b></div>
                                            </div>
                                            <div class="zp-prod-price">Rp <?=number_format($price, 0, ',', '.')?></div>
                                            <div class="zp-prod-flags">
                                                <?php if ($open): ?>
                                                    <span class="badge badge-info">Nominal bebas</span>
                                                    <?php if ($min_amt > 0 || $max_amt > 0): ?>
                                                        <span class="badge badge-light">Rp <?=number_format($min_amt, 0, ',', '.')?> - <?=number_format($max_amt, 0, ',', '.')?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if ($need): ?>
                                                    <span class="badge badge-warning">Perlu inquiry</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!$avail && $reason !== ''): ?>
                                                <div class="zp-prod-reason"><?=htmlspecialchars($reason)?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <div id="produkEmpty" class="alert alert-info text-center" style="display:none;">Produk tidak ditemukan.</div>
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
    var pills = document.querySelectorAll('#filterKategori .zp-admin-pill');
    var groups = document.querySelectorAll('#produkGroups .zp-group');
    var cols = document.querySelectorAll('#produkGroups .zp-prod-col');
    var empty = document.getElementById('produkEmpty');
    var activeCat = '';

    function applyFilter() {
        var q = input ? (input.value || '').toLowerCase().trim() : '';
        var shownTotal = 0;
        groups.forEach(function(group) {
            var gcat = group.getAttribute('data-group') || '';
            var groupShown = 0;
            group.querySelectorAll('.zp-prod-col').forEach(function(col) {
                var hay = col.getAttribute('data-search') || '';
                var matchCat = (!activeCat || gcat === activeCat);
                var matchQ = (!q || hay.indexOf(q) !== -1);
                var show = matchCat && matchQ;
                col.style.display = show ? '' : 'none';
                if (show) { groupShown++; shownTotal++; }
            });
            group.style.display = groupShown > 0 ? '' : 'none';
        });
        if (empty) empty.style.display = shownTotal > 0 ? 'none' : '';
    }

    if (input) input.addEventListener('input', applyFilter);
    pills.forEach(function(btn) {
        btn.addEventListener('click', function() {
            pills.forEach(function(p) { p.classList.remove('selected'); });
            btn.classList.add('selected');
            activeCat = btn.getAttribute('data-kategori') || '';
            applyFilter();
        });
    });
});
</script>
<?php include_once('../footer.php'); ?>
