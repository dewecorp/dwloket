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
    flex: 0 0 auto; border: 1px solid #ead3dd !important; background: #fff !important; border-radius: 9px;
    padding: 6px 12px; font-size: .78rem !important; font-weight: 600; color: #4b5563 !important; cursor: pointer;
}
.zp-admin-pill.selected { border-color: #c9245a !important; color: #c9245a !important; background: #fff5f8 !important; }
.zp-group { margin-bottom: 26px; }
.zp-group-head { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
.zp-group-ico {
    width: 38px; height: 38px; border-radius: 11px; flex: 0 0 38px;
    display: inline-flex; align-items: center; justify-content: center; font-size: 1rem;
}
.zp-group-ico i, .zp-group-ico i:before,
.zp-prod-ico i, .zp-prod-ico i:before { color: inherit !important; }
.zp-group-title { font-size: 1rem; font-weight: 800; color: #1f2937 !important; margin: 0; }
.zp-group-sub { font-size: .74rem; color: #6b7280 !important; }
.zp-prod-card {
    border: 1px solid #f0e1e7; border-radius: 14px; background: #fff; padding: 13px;
    height: 100%; transition: box-shadow .15s, transform .15s, border-color .15s;
}
.zp-prod-card[data-available="1"] { cursor: pointer; }
.zp-prod-card:hover { border-color: #e3b7c8; box-shadow: 0 6px 18px rgba(201,36,90,.10); transform: translateY(-2px); }
.zp-prod-card.is-off { background: #fafafa; cursor: not-allowed; opacity: .75; }
.zp-prod-card.is-off:hover { transform: none; box-shadow: none; border-color: #f0e1e7; }
#modalTransaksiProduk label { font-size: .78rem; font-weight: 600; margin-bottom: 4px; color: #374151 !important; }
#modalTransaksiProduk .form-control { font-size: .82rem; }
#modalTransaksiProduk .modal-header { background: #fff5f8; border-bottom: 1px solid #f0e1e7; }
#modalTransaksiProduk .modal-title { font-weight: 800; }
.zp-prod-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.zp-prod-ico {
    width: 30px; height: 30px; border-radius: 9px; flex: 0 0 30px;
    display: inline-flex; align-items: center; justify-content: center; font-size: .82rem;
}
.zp-prod-code { font-family: monospace; font-size: .78rem; font-weight: 800; color: #374151 !important; word-break: break-all; }
.zp-prod-name { font-size: .86rem; font-weight: 700; color: #111827 !important; line-height: 1.3; min-height: 2.2em; }
.zp-prod-meta { font-size: .7rem; color: #6b7280 !important; margin-top: 4px; line-height: 1.45; }
.zp-prod-meta b { color: #374151 !important; font-weight: 600; }
.zp-prod-price { font-size: 1rem; font-weight: 800; color: #047857 !important; margin-top: 8px; }
.zp-prod-flags { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 8px; }
.zp-prod-flags .badge { font-size: .64rem; font-weight: 600; }
.zp-prod-card .badge-success { background: #28a745 !important; color: #fff !important; }
.zp-prod-card .badge-danger { background: #dc3545 !important; color: #fff !important; }
.zp-prod-card .badge-info { background: #17a2b8 !important; color: #fff !important; }
.zp-prod-card .badge-warning { background: #ffc107 !important; color: #212529 !important; }
.zp-prod-card .badge-light { background: #f1f3f5 !important; color: #374151 !important; }
.zp-prod-reason { font-size: .67rem; color: #b91c1c !important; margin-top: 6px; }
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
                                <div id="filterKategori" class="d-flex flex-wrap" style="gap:6px;">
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
                                    <span class="zp-group-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?> !important;"><i class="fa <?=$meta['icon']?>"></i></span>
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
                                        <div class="zp-prod-card<?=$avail ? '' : ' is-off'?>"
                                             data-available="<?=$avail ? '1' : '0'?>"
                                             data-code="<?=htmlspecialchars($code, ENT_QUOTES, 'UTF-8')?>"
                                             data-name="<?=htmlspecialchars($name, ENT_QUOTES, 'UTF-8')?>"
                                             data-price="<?=htmlspecialchars((string)$price, ENT_QUOTES, 'UTF-8')?>"
                                             data-open="<?=$open ? '1' : '0'?>"
                                             data-min="<?=htmlspecialchars((string)$min_amt, ENT_QUOTES, 'UTF-8')?>"
                                             data-max="<?=htmlspecialchars((string)$max_amt, ENT_QUOTES, 'UTF-8')?>"
                                             data-inquiry="<?=$need ? '1' : '0'?>"
                                             data-category="<?=htmlspecialchars($cat, ENT_QUOTES, 'UTF-8')?>"
                                             data-provider="<?=htmlspecialchars($prov, ENT_QUOTES, 'UTF-8')?>">
                                            <div class="zp-prod-top">
                                                <div class="d-flex align-items-center" style="gap:8px;">
                                                    <span class="zp-prod-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?> !important;"><i class="fa <?=$meta['icon']?>"></i></span>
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
                                <div class="zp-loadmore text-center mt-2" style="display:none;">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-loadmore-group="<?=htmlspecialchars($cat)?>">Tampilkan lebih banyak</button>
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

<!-- Modal Transaksi Produk -->
<div class="modal fade" id="modalTransaksiProduk" tabindex="-1" role="dialog" aria-labelledby="modalTransaksiProdukLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTransaksiProdukLabel"><i class="fa fa-plus"></i> Transaksi Produk</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="<?=base_url('transaksi/transaksi.php')?>" method="POST" id="formTransaksiProduk">
                <input type="hidden" name="produk_kode" id="mtProdukKode">
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3" style="background:#fffafc; border-color:#f0e1e7 !important;">
                        <div class="font-weight-bold" id="mtProdukNama" style="font-size:.9rem; color:#111827 !important;"></div>
                        <div class="text-muted" id="mtProdukMeta" style="font-size:.75rem; color:#6b7280 !important;"></div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="mtTgl">Tanggal</label>
                                <input type="date" name="tgl" id="mtTgl" class="form-control" value="<?=date('Y-m-d')?>" required>
                            </div>
                            <div class="form-group mb-3">
                                <label for="idpel">ID Pelanggan / No Tujuan</label>
                                <div class="input-group idpel-input-group">
                                    <input type="hidden" name="id_pelanggan" id="id_pelanggan">
                                    <input type="text" name="idpel" id="idpel" class="form-control" required placeholder="Nomor tujuan / ID pelanggan">
                                    <div class="input-group-append">
                                        <button type="button" class="btn btn-info" data-target="#modalItem" data-toggle="modal" aria-label="Cari pelanggan"><i class="fa fa-search"></i></button>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group mb-3">
                                <label for="nama">Nama Pelanggan</label>
                                <input type="text" name="nama" id="nama" class="form-control" required placeholder="Nama pelanggan / tujuan">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label for="mtProduk">Produk</label>
                                <input type="text" name="produk" id="mtProduk" class="form-control" readonly>
                            </div>
                            <div class="form-group mb-3">
                                <label for="mtHarga">Harga (Rp)</label>
                                <input type="text" name="harga" id="mtHarga" class="form-control input-rupiah-mt" required>
                            </div>
                            <div class="form-group mb-3" id="mtAmountWrap" style="display:none;">
                                <label for="mtAmount">Nominal</label>
                                <input type="text" name="amount" id="mtAmount" class="form-control input-rupiah-mt" placeholder="Masukkan nominal">
                                <small id="mtAmountHelp" class="form-text text-muted"></small>
                            </div>
                            <div class="form-group mb-3">
                                <label for="mtStatus">Status</label>
                                <select name="status" id="mtStatus" class="form-control">
                                    <option value="Lunas">Lunas</option>
                                    <option value="Belum">Belum Bayar</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group mb-0">
                                <label for="mtKet" id="mtKetLabel">Keterangan</label>
                                <input type="text" name="ket" id="mtKet" class="form-control" placeholder="">
                                <small id="mtKetHelp" class="form-text text-muted d-none">Masukkan token/nomor PLN Pra Bayar.</small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="submit" name="simpan" value="1" class="btn btn-success"><i class="fa fa-save"></i> Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var input = document.getElementById('filterProduk');
    var pills = document.querySelectorAll('#filterKategori .zp-admin-pill');
    var groups = document.querySelectorAll('#produkGroups .zp-group');
    var empty = document.getElementById('produkEmpty');
    var activeCat = '';

    var loaded = {};

    function applyFilter() {
        var q = input ? (input.value || '').toLowerCase().trim() : '';
        var shownTotal = 0;
        groups.forEach(function(group) {
            var gcat = group.getAttribute('data-group') || '';
            if (!loaded.hasOwnProperty(gcat)) {
                loaded[gcat] = Math.min(6, group.querySelectorAll('.zp-prod-col').length);
            }
            var groupShown = 0;
            var idx = 0;
            group.querySelectorAll('.zp-prod-col').forEach(function(col) {
                var hay = col.getAttribute('data-search') || '';
                var matchCat = (!activeCat || gcat === activeCat);
                var matchQ = (!q || hay.indexOf(q) !== -1);
                if (!(matchCat && matchQ)) {
                    col.style.display = 'none';
                    return;
                }
                if (idx < loaded[gcat]) {
                    col.style.display = '';
                    groupShown++; shownTotal++;
                } else {
                    col.style.display = 'none';
                }
                idx++;
            });
            group.style.display = groupShown > 0 ? '' : 'none';
            var lm = group.querySelector('.zp-loadmore');
            if (lm) lm.style.display = (groupShown > loaded[gcat]) ? '' : 'none';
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

    // Load lebih banyak per kategori (progresif)
    groups.forEach(function(group) {
        var lm = group.querySelector('.zp-loadmore');
        if (lm) {
            lm.addEventListener('click', function() {
                var gcat = group.getAttribute('data-group') || '';
                if (!loaded.hasOwnProperty(gcat)) {
                    loaded[gcat] = Math.min(6, group.querySelectorAll('.zp-prod-col').length);
                }
                loaded[gcat] += 6;
                applyFilter();
            });
        }
    });

    // ---------- Modal transaksi produk ----------
    function formatRupiahMt(v) {
        var raw = String(v || '').replace(/[^0-9]/g, '');
        if (raw === '') return '';
        return parseInt(raw, 10).toLocaleString('id-ID');
    }

    function isPlnPrabayar(produk, kode) {
        var all = (String(produk || '') + ' ' + String(kode || '')).toLowerCase();
        if (all.indexOf('pasca') !== -1 || all.indexOf('taglist') !== -1 || all.indexOf('tagihan') !== -1) return false;
        if (all.indexOf('pln') === -1 && all.indexOf('listrik') === -1) return false;
        return all.indexOf('token') !== -1 || all.indexOf('prabayar') !== -1 || all.indexOf('prepaid') !== -1 || all.indexOf('pra') !== -1;
    }

    function applyKetModeMt(produk, kode) {
        var token = isPlnPrabayar(produk, kode);
        var label = document.getElementById('mtKetLabel');
        var help = document.getElementById('mtKetHelp');
        var ket = document.getElementById('mtKet');
        if (token) {
            label.textContent = 'Token';
            help.classList.remove('d-none');
            ket.setAttribute('placeholder', 'Masukkan token PLN');
            ket.setAttribute('inputmode', 'numeric');
        } else {
            label.textContent = 'Keterangan';
            help.classList.add('d-none');
            ket.setAttribute('placeholder', '');
            ket.removeAttribute('inputmode');
        }
    }

    document.querySelectorAll('.zp-prod-card').forEach(function(card) {
        card.addEventListener('click', function() {
            if (card.getAttribute('data-available') !== '1') return;
            var code = card.getAttribute('data-code') || '';
            var name = card.getAttribute('data-name') || '';
            var price = parseFloat(card.getAttribute('data-price') || '0') || 0;
            var isOpen = card.getAttribute('data-open') === '1';
            var minAmt = parseFloat(card.getAttribute('data-min') || '0') || 0;
            var maxAmt = parseFloat(card.getAttribute('data-max') || '0') || 0;
            var needInq = card.getAttribute('data-inquiry') === '1';
            var cat = card.getAttribute('data-category') || '';
            var prov = card.getAttribute('data-provider') || '';

            document.getElementById('mtProdukKode').value = code;
            document.getElementById('mtProduk').value = name;
            document.getElementById('mtProdukNama').textContent = name;
            document.getElementById('mtProdukMeta').textContent = [code, cat, prov].filter(Boolean).join(' • ') + (needInq ? ' • Perlu cek nama/tagihan' : '');
            document.getElementById('mtHarga').value = formatRupiahMt(price);

            var form = document.getElementById('formTransaksiProduk');
            form.reset();
            document.getElementById('mtProdukKode').value = code;
            document.getElementById('mtProduk').value = name;
            document.getElementById('mtHarga').value = formatRupiahMt(price);
            var tgl = document.getElementById('mtTgl');
            if (!tgl.value) tgl.value = '<?=date('Y-m-d')?>';
            document.getElementById('mtStatus').value = 'Lunas';

            var wrap = document.getElementById('mtAmountWrap');
            if (isOpen) {
                wrap.style.display = '';
                var help = document.getElementById('mtAmountHelp');
                var parts = [];
                if (minAmt > 0 || maxAmt > 0) {
                    parts.push('Min Rp ' + formatRupiahMt(minAmt) + ' - Max Rp ' + formatRupiahMt(maxAmt));
                }
                if (card.getAttribute('data-min') === '0' && card.getAttribute('data-max') === '0') parts.push('Nominal bebas');
                help.textContent = parts.join(' • ');
            } else {
                wrap.style.display = 'none';
                document.getElementById('mtAmount').value = '';
            }

            applyKetModeMt(name, code);
            var modalEl = document.getElementById('modalTransaksiProduk');
            if (window.jQuery && jQuery.fn && jQuery.fn.modal) {
                jQuery('#modalTransaksiProduk').modal('show');
            } else if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        });
    });

    // Format rupiah di modal
    document.querySelectorAll('.input-rupiah-mt').forEach(function(el) {
        el.addEventListener('input', function() {
            this.value = formatRupiahMt(this.value);
        });
    });

    // Bersihkan titik sebelum submit (transaksi.php juga membersihkan)
    var formMt = document.getElementById('formTransaksiProduk');
    if (formMt) {
        formMt.addEventListener('submit', function() {
            document.querySelectorAll('.input-rupiah-mt').forEach(function(el) {
                el.value = String(el.value || '').replace(/\./g, '');
            });
        });
    }

});
</script>
<?php include_once('../transaksi/modal_item.php'); ?>
<?php include_once('../footer.php'); ?>
