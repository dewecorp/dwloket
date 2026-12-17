<?php
ob_start(); // Memulai output buffering di baris paling pertama
$page_title = 'Transaksi';

// Simpan logika PHP di atas sebelum include header.php yang berisi output HTML
include_once('../config/config.php');
require_once '../libs/saldo_helper.php';
require_once '../libs/produk_helper.php';
require_once '../libs/zapup_helper.php';

// --- LOGIKA TAMBAH TRANSAKSI ---
if (isset($_POST['simpan'])) {
    $tgl         = isset($_POST['tgl']) ? trim($_POST['tgl']) : '';
    $idpel       = isset($_POST['idpel']) ? trim($_POST['idpel']) : '';
    $nama        = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $produk      = isset($_POST['produk']) ? trim($_POST['produk']) : '';
    $produk_kode = isset($_POST['produk_kode']) ? trim($_POST['produk_kode']) : '';
    $harga       = isset($_POST['harga']) ? trim($_POST['harga']) : '';
    $harga       = str_replace('.', '', $harga);
    $status      = isset($_POST['status']) ? trim($_POST['status']) : 'Belum';
    $ket         = isset($_POST['ket']) ? trim($_POST['ket']) : '';
    $amount      = isset($_POST['amount']) ? trim(str_replace('.', '', (string)$_POST['amount'])) : '';

    $error_msg = '';
    if (empty($tgl)) {
        $error_msg = 'Tanggal transaksi belum diisi.';
    } elseif (empty($idpel)) {
        $error_msg = 'ID pelanggan / nomor tujuan belum diisi.';
    } elseif (empty($nama)) {
        $error_msg = 'Nama pelanggan belum diisi.';
    } elseif (empty($harga) || floatval($harga) <= 0) {
        $error_msg = 'Harga tidak valid atau belum diisi.';
    }

    // Info produk ZapUp (untuk modal/keuntungan & validasi)
    $produk_info = null;
    if (empty($error_msg) && $produk_kode !== '') {
        $produk_info = getProdukByKode($produk_kode);
    }

    // Jika ZapUp terkonfigurasi dan ada produk_kode, buat transaksi ke ZapUp
    $zapup_ref_id = null;
    $zapup_order_no = null;
    $zapup_status = null;
    $zapup_sn = null;
    $zapup_price = null;
    $harga_modal = null;

    if (empty($error_msg) && $produk_kode !== '' && function_exists('zapup_is_configured') && zapup_is_configured($koneksi)) {
        $zapup_ref_id = zapup_generate_ref_id('DW');
        $amount_val = ($amount !== '' && floatval($amount) > 0) ? floatval($amount) : null;
        $max_price_val = floatval($harga) > 0 ? floatval($harga) : null;

        $zapup_res = zapup_create_transaction($koneksi, $produk_kode, $idpel, $zapup_ref_id, $amount_val, $max_price_val);
        if ($zapup_res['success'] && is_array($zapup_res['data'])) {
            $zd = $zapup_res['data'];
            $zapup_ref_id = $zd['ref_id'] ?? $zapup_ref_id;
            $zapup_order_no = $zd['order_no'] ?? null;
            $zapup_status = $zd['status'] ?? null;
            $zapup_sn = $zd['sn'] ?? null;
            $zapup_price = isset($zd['price']) ? (float)$zd['price'] : null;
            $harga_modal = $zapup_price;

            $map = zapup_map_status($zapup_status);
            $status = $map['status'];
            if (!in_array($status, ['Lunas', 'Belum'])) $status = 'Belum';

            if (($zapup_status === 'success') && !empty($zapup_sn) && empty($ket)) {
                $ket = (string)$zapup_sn;
            }
        } else {
            $error_msg = 'Gagal membuat transaksi ZapUp: ' . ($zapup_res['error'] ?? 'Unknown error');
        }
    }

    // Jika produk dipilih dari zapup dan harga_modal belum ada, pakai harga produk sebagai modal referensi
    if (empty($error_msg) && $harga_modal === null && $produk_info) {
        $harga_modal = isset($produk_info['harga']) ? (float)$produk_info['harga'] : null;
    }

    if (empty($error_msg)) {
        $harga = floatval($harga);

        $check_column = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'produk'");
        $has_produk_column = ($check_column && $check_column->num_rows > 0);
        $produk_val = !empty($produk) ? $produk : null;
        $ket_val = !empty($ket) ? $ket : '';

        $cols = [];
        $placeholders = [];
        $types = '';
        $vals = [];

        $add = function($col, $type, $val) use (&$cols,&$placeholders,&$types,&$vals,$koneksi) {
            $check = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE '".$koneksi->real_escape_string($col)."'");
            if ($check && $check->num_rows > 0) {
                $cols[] = $col;
                $placeholders[] = '?';
                $types .= $type;
                $vals[] = $val;
                return true;
            }
            return false;
        };

        $add('tgl','s',$tgl);
        $add('idpel','s',$idpel);
        $add('nama','s',$nama);
        if ($has_produk_column) $add('produk','s',$produk_val);
        $add('produk_kode','s', ($produk_kode !== '' ? $produk_kode : null));
        $add('id_bayar','i', null);
        $add('harga','s', (string)$harga);
        $add('status','s',$status);
        $add('ket','s',$ket_val);
        $add('zapup_ref_id','s',$zapup_ref_id);
        $add('zapup_order_no','s',$zapup_order_no);
        $add('zapup_status','s',$zapup_status);
        $add('zapup_sn','s',$zapup_sn);
        $add('zapup_price','d', $zapup_price !== null ? (float)$zapup_price : null);
        $add('harga_modal','d', $harga_modal !== null ? (float)$harga_modal : null);

        $query = "INSERT INTO transaksi (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")";
        $stmt = $koneksi->prepare($query);
        if (!$stmt) {
            $post_error_msg = 'Gagal menyiapkan query: ' . $koneksi->error;
        } else {
            $bind_names = [];
            $bind_names[] = $types;
            for ($i=0; $i<count($vals); $i++) { $bind_name = 'b'.$i; $bind_name = $vals[$i]; $bind_names[] = &$bind_name; }
            call_user_func_array([$stmt, 'bind_param'], $bind_names);

            if ($stmt->execute()) {
                $id_transaksi = $koneksi->insert_id;
                require_once '../libs/log_activity.php';
                @log_activity('create', 'transaksi', 'Menambah transaksi: ' . $nama . ' (ID: ' . $idpel . ')' . ($zapup_order_no ? ' ZapUp:'.$zapup_order_no : ''));

                if (!($produk_kode !== '' && function_exists('zapup_is_configured') && zapup_is_configured($koneksi))) {
                    $ket_saldo = 'Transaksi: ' . $nama . ' (ID: ' . $idpel . ')';
                    if (!empty($produk)) $ket_saldo .= ' - ' . $produk;
                    $saldo_result = proses_saldo_transaksi($koneksi, $status, $harga, $ket_saldo, $id_transaksi);
                    if (!($saldo_result['success'] ?? true)) {
                        $_SESSION['success_type'] = 'warning';
                        $_SESSION['success_message'] = 'Transaksi berhasil ditambahkan. ' . ($saldo_result['message'] ?? '');
                    } else {
                        $_SESSION['success_message'] = 'Transaksi berhasil ditambahkan';
                    }
                } else {
                    $msg = 'Transaksi berhasil dikirim ke ZapUp';
                    if ($zapup_status) $msg .= ' (status: ' . $zapup_status . ')';
                    if ($zapup_order_no) $msg .= ' [' . $zapup_order_no . ']';
                    $_SESSION['success_message'] = $msg;
                }

                header('Location: ' . base_url('transaksi/detail_transaksi.php?id=' . $id_transaksi));
                ob_end_clean();
                exit();
            } else {
                $post_error_msg = 'Gagal menyimpan transaksi: ' . $stmt->error;
            }
        }
    } else {
        $post_error_msg = $error_msg;
    }
}

// Ambil data kategori produk secara dinamis
$all_kategori = getAllKategori();
// --- END LOGIKA TAMBAH TRANSAKSI ---

// Get filter parameters
$filter_status = $_GET['status'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$filter_produk = $_GET['produk'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$where_conditions = ["1=1"];

if ($filter_status) {
    $where_conditions[] = "transaksi.status = '" . mysqli_real_escape_string($koneksi, $filter_status) . "'";
}
if ($filter_date_from) {
    $where_conditions[] = "transaksi.tgl >= '" . mysqli_real_escape_string($koneksi, $filter_date_from) . "'";
}
if ($filter_date_to) {
    $where_conditions[] = "transaksi.tgl <= '" . mysqli_real_escape_string($koneksi, $filter_date_to) . "'";
}
if ($filter_produk) {
    $filter_produk_escaped = mysqli_real_escape_string($koneksi, $filter_produk);
    $where_conditions[] = "transaksi.produk = '$filter_produk_escaped'";
}
if ($search) {
    $search_escaped = mysqli_real_escape_string($koneksi, $search);
    $where_conditions[] = "(transaksi.nama LIKE '%$search_escaped%' OR transaksi.idpel LIKE '%$search_escaped%' OR transaksi.ket LIKE '%$search_escaped%')";
}

$where_clause = implode(' AND ', $where_conditions);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
if (!in_array($per_page, [10, 25, 50, 100])) {
    $per_page = 10;
}
$offset = ($page - 1) * $per_page;

// Get total count
$count_query = $koneksi->query("SELECT COUNT(*) as total FROM transaksi WHERE $where_clause");
$total_count = $count_query ? $count_query->fetch_assoc()['total'] : 0;
$total_pages = ceil($total_count / $per_page);

// Get transaksi data with pagination
$sql = $koneksi->query("SELECT transaksi.*,
                               COALESCE(NULLIF(transaksi.produk,''), '-') as produk_display
                        FROM transaksi
                        WHERE $where_clause
                        ORDER BY transaksi.tgl DESC, transaksi.id_transaksi DESC
                        LIMIT $per_page OFFSET $offset");

// Get produk untuk filter dropdown (dari transaksi + zapup)
$produk_list = [];
$produk_query = $koneksi->query("SELECT DISTINCT produk FROM transaksi WHERE produk IS NOT NULL AND produk != '' ORDER BY produk ASC");
if ($produk_query) {
    while ($row = $produk_query->fetch_assoc()) {
        if (!empty($row['produk'])) {
            $produk_list[] = $row['produk'];
        }
    }
}

// Statistik
$total_query = $koneksi->query("SELECT COUNT(*) as total, SUM(CAST(harga AS UNSIGNED)) as nominal FROM transaksi");
$total_stats = $total_query->fetch_assoc();
$filtered_query = $koneksi->query("SELECT COUNT(*) as total, SUM(CAST(harga AS UNSIGNED)) as nominal FROM transaksi WHERE $where_clause");
$filtered_stats = $filtered_query->fetch_assoc();
$today_query = $koneksi->query("SELECT COUNT(*) as total, SUM(CAST(harga AS UNSIGNED)) as nominal FROM transaksi WHERE tgl = CURDATE()");
$today_stats = $today_query->fetch_assoc();
$month_query = $koneksi->query("SELECT COUNT(*) as total, SUM(CAST(harga AS UNSIGNED)) as nominal FROM transaksi WHERE MONTH(tgl) = MONTH(CURDATE()) AND YEAR(tgl) = YEAR(CURDATE())");
$month_stats = $month_query->fetch_assoc();

// Keuntungan (harga jual - modal/zapup_price) - aman jika kolom ZapUp belum ada
$total_profit = 0;
$total_modal = 0;
$has_modal_col = false;
$has_zprice_col = false;
$has_zstatus_col = false;
$cek = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'harga_modal'");
$has_modal_col = $cek && $cek->num_rows > 0;
$cek = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'zapup_price'");
$has_zprice_col = $cek && $cek->num_rows > 0;
$cek = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'zapup_status'");
$has_zstatus_col = $cek && $cek->num_rows > 0;

$modal_expr = $has_modal_col ? 'harga_modal' : ($has_zprice_col ? 'zapup_price' : 'NULL');
$price_expr = $has_zprice_col ? 'zapup_price' : 'NULL';
$profit_expr = ($has_modal_col || $has_zprice_col)
    ? "SUM(CAST(harga AS DECIMAL(15,2)) - COALESCE($modal_expr, $price_expr, CAST(harga AS DECIMAL(15,2))))"
    : "0";
$modal_sum_expr = ($has_modal_col || $has_zprice_col)
    ? "SUM(COALESCE($modal_expr, $price_expr, 0))"
    : "0";
$where_profit = "status='Lunas'";
if ($has_zstatus_col) {
    $where_profit .= " AND (zapup_status IS NULL OR zapup_status='' OR zapup_status='success')";
}
$profit_query = $koneksi->query("SELECT $profit_expr as profit, $modal_sum_expr as modal FROM transaksi WHERE $where_profit");
if ($profit_query) {
    $profit_stats = $profit_query->fetch_assoc();
    $total_profit = (float)($profit_stats['profit'] ?? 0);
    $total_modal = (float)($profit_stats['modal'] ?? 0);
}

// Saldo: ambil dari ZapUp bila dikonfigurasi
$saldo_source = 'Lokal';
$total_saldo = get_total_saldo($koneksi);
if (function_exists('zapup_is_configured') && zapup_is_configured($koneksi)) {
    $bal = zapup_get_balance($koneksi);
    if ($bal['success'] && isset($bal['data']['balance'])) {
        $total_saldo = (float)$bal['data']['balance'];
        $saldo_source = 'ZapUp';
    }
}

// SEKARANG BARU INCLUDE HEADER (OUTPUT HTML MULAI DI SINI)
include_once('../header.php');
?>

<style>
    /* CSS internal untuk halaman transaksi */
    .btn i, .btn i:before { color: #fff !important; }
    .filter-box-modern select.filter-dropdown,
    .filter-box-modern .filter-dropdown {
        font-size: 0.8rem !important;
        min-height: 42px !important;
        height: 42px !important;
        line-height: 1.5 !important;
        padding: 8px 12px !important;
    }

    .stat-card-bs:not(#x) {
        border: none !important;
        border-radius: 12px !important;
        position: relative !important;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
        transition: transform .2s, box-shadow .2s;
        height: 100%;
    }
    .stat-card-bs:not(#x):hover {
        transform: translateY(-4px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.15) !important;
    }
    .stat-card-bs:not(#x) .card-body {
        padding: 0.9rem 4rem 0.9rem 1rem !important;
    }
    .stat-card-bs:not(#x) .stat-card-bs__label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        opacity: 0.9;
        margin-bottom: 0.2rem;
    }
    .stat-card-bs:not(#x) .stat-card-bs__value {
        font-size: 1.4rem;
        font-weight: 800;
        line-height: 1.2;
        margin: 0;
    }
    .stat-card-bs:not(#x) .stat-card-bs__sub {
        display: block;
        margin-top: 0.2rem;
        font-size: 0.75rem;
        font-weight: 600;
        opacity: 0.9;
    }
    .stat-card-bs:not(#x) .stat-card-bs__icon {
        position: absolute;
        right: 0.5rem;
        top: 50%;
        transform: translateY(-50%);
        opacity: 0.95;
    }
    .stat-card-bs:not(#x) .stat-card-bs__icon i,
    .stat-card-bs:not(#x) .stat-card-bs__icon i:before {
        font-size: 4rem !important;
        filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
    }
    .stat-card-bs:not(#x) .stat-card-bs__label,
    .stat-card-bs:not(#x) .stat-card-bs__value,
    .stat-card-bs:not(#x) .stat-card-bs__sub,
    .stat-card-bs:not(#x) .stat-card-bs__icon {
        color: #fff !important;
    }

    .stat-card-bs--primary:not(#x) { background: linear-gradient(135deg, #047857 0%, #065f46 100%); }
    .stat-card-bs--success:not(#x) { background: linear-gradient(135deg, #00b894 0%, #00856a 100%); }
    .stat-card-bs--info:not(#x) { background: linear-gradient(135deg, #0f766e 0%, #115e59 100%); }
    .stat-card-bs--warning:not(#x) { background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%); }

    /* Pemilih produk ala ZapUp */
    .zp-cat-tabs { display: flex; gap: 8px; overflow-x: auto; padding: 2px 2px 8px; }
    .zp-cat-tab {
        display: flex; align-items: center; gap: 8px; flex: 0 0 auto;
        border: 1.5px solid #ead3dd; background: #fff; border-radius: 12px;
        padding: 7px 12px 7px 8px; cursor: pointer; transition: all .15s;
    }
    .zp-cat-tab:hover { border-color: #c9245a; }
    .zp-cat-tab.selected { border-color: #c9245a; background: #fff5f8; box-shadow: 0 4px 12px rgba(201,36,90,.12); }
    .zp-cat-ico {
        width: 32px; height: 32px; border-radius: 9px; flex: 0 0 32px;
        display: inline-flex; align-items: center; justify-content: center; font-size: .85rem;
    }
    .zp-cat-txt { display: flex; flex-direction: column; text-align: left; line-height: 1.15; }
    .zp-cat-name { font-size: .78rem; font-weight: 700; color: #1f2937; white-space: nowrap; }
    .zp-cat-count { font-size: .65rem; color: #6b7280; white-space: nowrap; }
    .zp-provider-pills { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; }
    .zp-provider-pill {
        flex: 0 0 auto; border: 1px solid #ead3dd; background: #fff; border-radius: 8px;
        padding: 5px 10px; font-size: .74rem; font-weight: 600; color: #6b7280; cursor: pointer;
    }
    .zp-provider-pill.selected { border-color: #c9245a; color: #c9245a; background: #fff5f8; }
    .zp-produk-list { border: 1px solid #f0e1e7; border-radius: 12px; overflow: hidden; }
    .zp-produk-row {
        display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: center;
        padding: 9px 12px; border-bottom: 1px solid #f6e8ee; cursor: pointer; transition: background .12s;
    }
    .zp-produk-row:last-child { border-bottom: 0; }
    .zp-produk-row:hover { background: #fff5f8; }
    .zp-produk-row.selected { background: #f0fff4; box-shadow: inset 3px 0 0 #28a745; }
    .zp-produk-row.is-off { background: #fafafa; opacity: .6; cursor: not-allowed; }
    .zp-produk-name { font-size: .8rem; font-weight: 600; color: #111827; line-height: 1.25; }
    .zp-produk-sub { font-size: .67rem; color: #6b7280; margin-top: 1px; }
    .zp-produk-code { font-family: monospace; font-weight: 700; color: #374151; }
    .zp-produk-price { font-size: .82rem; font-weight: 700; color: #047857; text-align: right; white-space: nowrap; }
    .zp-produk-note { font-size: .62rem; font-weight: 600; text-align: right; }
    .zp-produk-note.warn { color: #b45309; }
    .zp-produk-note.off { color: #dc3545; }

    /* Peningkatan tinggi baris tabel modal edit */
    #tableEditMultiple td, #tableEditMultiple th {
        padding: 12px 8px !important;
        vertical-align: middle !important;
    }
    #tableEditMultiple th {
        background-color: #f8f9fa;
        font-weight: 600;
        font-size: 0.8rem;
    }
    #tableEditMultiple .form-control-sm {
        height: 38px !important;
        padding: 8px !important;
        font-size: 0.85rem !important;
        border-radius: 5px !important;
    }
</style>

<div class="page-breadcrumb">
    <div class="row">
        <div class="col-7 align-self-center">
            <h4 class="page-title text-truncate text-dark font-weight-medium mb-1">Transaksi</h4>
            <div class="d-flex align-items-center">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb m-0 p-0">
                        <li class="breadcrumb-item"><a href="<?=base_url('home')?>" class="text-muted">Home</a></li>
                        <li class="breadcrumb-item text-muted active" aria-current="page">Transaksi</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
</div>

<div class="container-fluid">
    <!-- Statistik Widgets -->
    <div class="row mb-2">
        <?php
        $saldo_color = $total_saldo < 0 ? '#dc3545' : ($total_saldo < 100000 ? '#ffc107' : '#28a745');
        $saldo_status = $total_saldo < 0 ? 'Saldo Negatif!' : ($total_saldo < 100000 ? 'Saldo Rendah' : 'Saldo Aktif');
        ?>
        <div class="col-6 col-md-3 mb-3">
            <div class="card stat-card-bs shadow-sm <?=$total_saldo < 0 ? 'stat-card-bs--warning' : 'stat-card-bs--success'?>">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-card-bs__label">Saldo (<?=$saldo_source?>)</div>
                        <div class="stat-card-bs__value">Rp <?=number_format($total_saldo, 0, ',', '.')?></div>
                        <span class="stat-card-bs__sub">
                            <i class="fa fa-<?=$total_saldo < 0 ? 'exclamation-triangle' : ($total_saldo < 100000 ? 'exclamation-circle' : 'check-circle')?>"></i>
                            <?=$saldo_status?>
                        </span>
                    </div>
                    <div class="stat-card-bs__icon">
                        <i class="fa fa-money-bill-alt"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3 mb-3">
            <div class="card stat-card-bs stat-card-bs--primary shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-card-bs__label">Keuntungan</div>
                        <div class="stat-card-bs__value">Rp <?=number_format($total_profit, 0, ',', '.')?></div>
                        <span class="stat-card-bs__sub">Modal: Rp <?=number_format($total_modal, 0, ',', '.')?></span>
                    </div>
                    <div class="stat-card-bs__icon">
                        <i class="fa fa-chart-line"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3 mb-3">
            <div class="card stat-card-bs stat-card-bs--info shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-card-bs__label">Total Transaksi</div>
                        <div class="stat-card-bs__value"><?=number_format($total_stats['total'] ?? 0, 0, ',', '.')?></div>
                        <span class="stat-card-bs__sub">Nominal: Rp <?=number_format($total_stats['nominal'] ?? 0, 0, ',', '.')?></span>
                    </div>
                    <div class="stat-card-bs__icon">
                        <i class="fa fa-shopping-cart"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3 mb-3">
            <div class="card stat-card-bs stat-card-bs--warning shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-card-bs__label">Hari Ini</div>
                        <div class="stat-card-bs__value"><?=number_format($today_stats['total'] ?? 0, 0, ',', '.')?></div>
                        <span class="stat-card-bs__sub">Rp <?=number_format($today_stats['nominal'] ?? 0, 0, ',', '.')?></span>
                    </div>
                    <div class="stat-card-bs__icon">
                        <i class="fa fa-calendar"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Form Tambah Transaksi -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="modern-card">
                <div class="modern-card-header">
                    <h4><i class="fa fa-plus"></i> Tambah Transaksi</h4>
                </div>
                <div class="modern-card-body">
                    <form action="" method="POST" id="formTambahTransaksi">
                        <!-- Pilih Kategori Produk ala ZapUp -->
                        <div class="mb-4">
                            <div class="d-flex align-items-center justify-content-between flex-wrap mb-2" style="gap:8px;">
                                <div>
                                    <div class="font-weight-bold" style="font-size:.9rem;">Pilih Kategori Produk</div>
                                    <div class="text-muted" style="font-size:.75rem;">Pilih kategori dulu, lalu cari / filter produk di dalamnya.</div>
                                </div>
                                <span id="zpKategoriInfo" class="badge badge-light"></span>
                            </div>
                            <?php if (!empty($all_kategori)): ?>
                            <div class="zp-cat-tabs" id="zpKategoriTabs">
                                <?php foreach ($all_kategori as $kategori): $meta = zapup_kategori_meta($kategori['kategori']); ?>
                                <button type="button" class="zp-cat-tab kategori-card" data-kategori="<?=htmlspecialchars($kategori['kategori'])?>">
                                    <span class="zp-cat-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?>;"><i class="fa <?=$meta['icon']?>"></i></span>
                                    <span class="zp-cat-txt">
                                        <span class="zp-cat-name"><?=htmlspecialchars($kategori['kategori'])?></span>
                                        <span class="zp-cat-count"><?=(int)($kategori['jumlah_produk'] ?? 0)?> produk</span>
                                    </span>
                                </button>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-warning mb-0">Belum ada produk ZapUp. Pastikan setting ZapUp benar.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Panel Produk (AJAX) -->
                        <div id="produk-accordion-container" style="display: none;" class="mb-4">
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex align-items-center justify-content-between flex-wrap mb-2" style="gap:8px;">
                                    <h6 class="mb-0">Pilih Produk <span id="produkKategoriLabel" class="text-muted" style="font-weight:400;"></span></h6>
                                    <span id="produkCount" class="badge badge-light"></span>
                                </div>
                                <div class="row mb-2" id="produkToolbar">
                                    <div class="col-md-6 mb-2 mb-md-0">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend"><span class="input-group-text"><i class="fa fa-search"></i></span></div>
                                            <input type="text" id="produkSearch" class="form-control" placeholder="Cari kode / nama / provider produk...">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="zp-provider-pills" id="produkProviderPills"></div>
                                    </div>
                                </div>
                                <div id="produkAccordion" class="zp-produk-list"></div>
                                <div id="produkMore" class="text-center mt-2" style="display:none;">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnProdukMore">Tampilkan lebih banyak</button>
                                </div>
                            </div>
                        </div>

                        <!-- Main Form Fields -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group mb-3">
                                    <label>Tanggal</label>
                                    <input type="date" name="tgl" value="<?=date('Y-m-d')?>" class="form-control" required>
                                </div>
                                <div class="form-group mb-3">
                                    <label>ID Pelanggan / No Tujuan</label>
                                    <div class="input-group idpel-input-group">
                                        <input type="hidden" name="id_pelanggan" id="id_pelanggan">
                                        <input type="text" name="idpel" id="idpel" class="form-control" required placeholder="Nomor tujuan / ID pelanggan">
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-info" data-target="#modalItem" data-toggle="modal" aria-label="Cari pelanggan"><i class="fa fa-search"></i></button>
                                            <button type="button" class="btn btn-outline-primary" id="btnZapupInquiry" title="Cek nama/tagihan ZapUp"><i class="fa fa-user-check"></i></button>
                                        </div>
                                    </div>
                                    <small id="inquiryInfo" class="form-text text-muted"></small>
                                </div>
                                <div class="form-group mb-3">
                                    <label>Nama Pelanggan</label>
                                    <input type="text" name="nama" id="nama" class="form-control" required placeholder="Nama pelanggan / tujuan">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-3">
                                    <label>Produk</label>
                                    <input type="hidden" name="produk_kode" id="produk_kode">
                                    <input type="hidden" name="amount" id="amount">
                                    <input type="text" name="produk" id="produk" class="form-control" readonly placeholder="Pilih produk dari kategori">
                                    <small id="produkInfo" class="form-text text-muted"></small>
                                </div>
                                <div class="form-group mb-3">
                                    <label>Harga (Rp)</label>
                                    <input type="text" name="harga" id="harga" class="form-control input-rupiah" required>
                                </div>
                                <div class="form-group mb-3">
                                    <label>Status</label>
                                    <select name="status" class="form-control">
                                        <option value="Lunas">Lunas</option>
                                        <option value="Belum">Belum Bayar</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-group mb-3">
                                    <label for="ket" id="ketLabel">Keterangan</label>
                                    <input type="text" name="ket" id="ket" class="form-control" placeholder="">
                                    <small id="ketHelp" class="form-text text-muted d-none">Masukkan token/nomor PLN Pra Bayar.</small>
                                </div>
                            </div>
                        </div>
                        <div class="text-right">
                            <button type="button" class="btn btn-secondary" onclick="resetForm()">Reset</button>
                            <button type="submit" name="simpan" class="btn btn-success">Simpan Transaksi</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter & Table -->
    <div class="row">
        <div class="col-12">
            <div class="modern-card">
                <div class="modern-card-header">
                    <h4><i class="fa fa-list"></i> Data Transaksi</h4>
                </div>
                <div class="modern-card-body">
                    <!-- Filter Form -->
                    <form method="GET" class="row mb-4" id="filterForm">
                        <div class="col-md-2 mb-2">
                            <label class="small font-weight-bold">Status</label>
                            <select name="status" class="form-control filter-dropdown auto-submit">
                                <option value="">Semua Status</option>
                                <option value="Lunas" <?=$filter_status == 'Lunas' ? 'selected' : ''?>>Lunas</option>
                                <option value="Belum" <?=$filter_status == 'Belum' ? 'selected' : ''?>>Belum Bayar</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small font-weight-bold">Produk</label>
                            <select name="produk" class="form-control filter-dropdown auto-submit">
                                <option value="">Semua Produk</option>
                                <?php foreach ($produk_list as $p_item): ?>
                                <option value="<?=htmlspecialchars($p_item)?>" <?=$filter_produk == $p_item ? 'selected' : ''?>>
                                    <?=htmlspecialchars($p_item)?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small font-weight-bold">Dari Tanggal</label>
                            <input type="date" name="date_from" class="form-control filter-dropdown auto-submit" value="<?=$filter_date_from?>">
                        </div>
                        <div class="col-md-2 mb-2">
                            <label class="small font-weight-bold">Sampai Tanggal</label>
                            <input type="date" name="date_to" class="form-control filter-dropdown auto-submit" value="<?=$filter_date_to?>">
                        </div>
                        <div class="col-md-4 mb-2">
                            <label class="small font-weight-bold">Cari Nama/ID/Ket</label>
                            <input type="text" name="search" class="form-control auto-submit" placeholder="Ketik untuk mencari..." value="<?=htmlspecialchars($search)?>">
                        </div>
                        <!-- Hidden field untuk menjaga per_page saat filter berubah -->
                        <input type="hidden" name="per_page" value="<?=$per_page?>">
                    </form>

                    <div id="bulkActionContainer" class="mb-3" style="display: none;">
                        <div class="alert alert-info d-flex justify-content-between align-items-center p-2 mb-0">
                            <div>
                                <i class="fa fa-check-square"></i> <span id="selectedCount">0</span> transaksi terpilih
                            </div>
                            <div class="d-flex" style="gap: 5px;">
                                <button type="button" class="btn btn-success btn-sm" id="btnBulkEdit">
                                    <i class="fa fa-edit"></i> Edit Terpilih
                                </button>
                                <button type="button" class="btn btn-danger btn-sm" id="btnBulkDelete">
                                    <i class="fa fa-trash"></i> Hapus Terpilih
                                </button>
                            </div>
                        </div>
                    </div>

                    <form action="hapus_transaksi_multiple.php" method="POST" id="formMultiple">
                    <!-- Table -->
                    <div class="table-responsive">
                        <table class="table modern-table">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="checkAll"></th>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th>ID/PEL</th>
                                    <th>Nama</th>
                                    <th>Produk</th>
                                    <th>Harga</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($sql && $sql->num_rows > 0): $no = $offset + 1; while($data = $sql->fetch_assoc()): ?>
                                <tr>
                                    <td><input type="checkbox" name="id_transaksi[]" value="<?=$data['id_transaksi']?>" class="checkItem"></td>
                                    <td><?=$no++?></td>
                                    <td><?=date('d/m/Y', strtotime($data['tgl']))?></td>
                                    <td><code><?=$data['idpel']?></code></td>
                                    <td><?=htmlspecialchars($data['nama'])?></td>
                                    <td><?=htmlspecialchars($data['produk_display'])?></td>
                                    <td>Rp <?=number_format($data['harga'], 0, ',', '.')?></td>
                                    <td>
                                        <span class="badge badge-pill badge-<?=$data['status'] == 'Lunas' ? 'success' : 'danger'?>">
                                            <?=$data['status']?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="detail_transaksi.php?id=<?=$data['id_transaksi']?>" class="btn btn-sm btn-info" title="Detail"><i class="fa fa-eye" style="color:#fff!important"></i></a>
                                        <a href="edit.php?id=<?=$data['id_transaksi']?>" class="btn btn-sm btn-success" title="Edit"><i class="fa fa-edit" style="color:#fff!important"></i></a>
                                        <a href="../cetak_kecil.php?id=<?=$data['id_transaksi']?>&amp;print=0" target="_blank" rel="noopener" class="btn btn-sm btn-warning" title="Cetak / Bagikan Struk"><i class="fa fa-print" style="color:#fff!important"></i></a>
                                        <button type="button" class="btn btn-sm btn-danger btn-hapus-single" data-id="<?=$data['id_transaksi']?>" title="Hapus"><i class="fa fa-trash" style="color:#fff!important"></i></button>
                                    </td>
                                </tr>
                                <?php endwhile; else: ?>
                                <tr><td colspan="9" class="text-center">Tidak ada data</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    </form>

                    <!-- Pagination & Entries Control -->
                    <div class="row mt-4 align-items-center">
                        <div class="col-md-4">
                            <form action="" method="GET" class="d-flex align-items-center">
                                <!-- Sertakan parameter filter lain agar tidak hilang saat ganti per_page -->
                                <?php foreach ($_GET as $key => $value): if($key != 'per_page' && $key != 'page'): ?>
                                    <input type="hidden" name="<?=htmlspecialchars($key)?>" value="<?=htmlspecialchars($value)?>">
                                <?php endif; endforeach; ?>

                                <span class="mr-2">Show</span>
                                <select name="per_page" class="form-control" style="width: 80px;" onchange="this.form.submit()">
                                    <option value="10" <?=$per_page == 10 ? 'selected' : ''?>>10</option>
                                    <option value="25" <?=$per_page == 25 ? 'selected' : ''?>>25</option>
                                    <option value="50" <?=$per_page == 50 ? 'selected' : ''?>>50</option>
                                    <option value="100" <?=$per_page == 100 ? 'selected' : ''?>>100</option>
                                </select>
                                <span class="ml-2">entries</span>
                            </form>
                        </div>
                        <div class="col-md-4 text-center">
                            <small class="text-muted">Showing <?=($offset + 1)?> to <?=min($offset + $per_page, $total_count)?> of <?=$total_count?> entries</small>
                        </div>
                        <div class="col-md-4">
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation">
                                <ul class="pagination justify-content-end mb-0">
                                    <li class="page-item <?=$page <= 1 ? 'disabled' : ''?>">
                                        <a class="page-link" href="?<?=http_build_query(array_merge($_GET, ['page' => $page - 1]))?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                        </a>
                                    </li>
                                    <?php
                                    $start_page = max(1, $page - 2);
                                    $end_page = min($total_pages, $page + 2);
                                    for ($i = $start_page; $i <= $end_page; $i++):
                                    ?>
                                    <li class="page-item <?=$i == $page ? 'active' : ''?>">
                                        <a class="page-link" href="?<?=http_build_query(array_merge($_GET, ['page' => $i]))?>"><?=$i?></a>
                                    </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?=$page >= $total_pages ? 'disabled' : ''?>">
                                        <a class="page-link" href="?<?=http_build_query(array_merge($_GET, ['page' => $page + 1]))?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
                                        </a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Multiple -->
<div class="modal fade" id="modalEditMultiple" tabindex="-1" role="dialog" aria-labelledby="modalEditMultipleLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalEditMultipleLabel"><i class="fa fa-edit"></i> Edit Transaksi Terpilih</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formUpdateMultiple">
                <div class="modal-body">
                    <div id="loadingEditMultiple" class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="sr-only">Loading...</span>
                        </div>
                        <p class="mt-2">Memuat data...</p>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered" id="tableEditMultiple" style="display: none;">
                            <thead>
                                <tr>
                                    <th>Tgl</th>
                                     <th>ID Pelanggan</th>
                                     <th>Nama</th>
                                     <th>Jenis Bayar</th>
                                     <th>Harga</th>
                                     <th>Status</th>
                                     <th>Keterangan</th>
                                 </tr>
                             </thead>
                            <tbody id="tbodyEditMultiple"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-success" id="btnSangatUnikSimpan">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function formatRupiah(angka) {
    var number = angka.replace(/[^0-9]/g, '');
    if (number === '') return '';
    return parseInt(number).toLocaleString('id-ID');
}
function cleanRupiah(angka) {
    return angka.replace(/\./g, '');
}

jQuery(function($) {
    console.log("Transaksi page ready");

    // Handler Utama Simpan Data Multiple (Sudah Terverifikasi OK)
    $(document).on('click', '#btnSangatUnikSimpan', function() {
        var form = $('#formUpdateMultiple');
        var btn = $(this);

        form.find('.input-rupiah').each(function() {
            $(this).val(cleanRupiah($(this).val()));
        });

        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');

        $.ajax({
            url: 'update_multiple_ajax.php',
            type: 'POST',
            data: form.serialize(),
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: res.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        $('#modalEditMultiple').modal('hide');
                        window.location.reload();
                    });
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                    btn.prop('disabled', false).html('Simpan Perubahan');
                }
            },
            error: function(xhr) {
                Swal.fire('Error Sistem', 'Terjadi kesalahan saat menghubungi server.', 'error');
                btn.prop('disabled', false).html('Simpan Perubahan');
            }
        });
    });

    const produkAccordionContainer = $('#produk-accordion-container');
    const produkAccordion = $('#produkAccordion');

    const ZP_PAGE_SIZE = 40;
    let currentProdukList = [];
    let currentKategori = '';
    let currentProvider = '';
    let showLimit = ZP_PAGE_SIZE;

    function escapeHtml(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function isPlnPrabayar(produk, kode) {
        var s = String(produk || '').toLowerCase();
        var k = String(kode || '').toLowerCase();
        var all = s + ' ' + k;
        if (all.indexOf('pasca') !== -1 || all.indexOf('taglist') !== -1 || all.indexOf('tagihan') !== -1) {
            return false;
        }
        if (all.indexOf('pln') === -1 && all.indexOf('listrik') === -1) {
            return false;
        }
        return all.indexOf('token') !== -1 || all.indexOf('prabayar') !== -1 || all.indexOf('prepaid') !== -1 || all.indexOf('pra') !== -1;
    }

    function setKetMode(produk, kode) {
        var isToken = isPlnPrabayar(produk, kode);
        $('#ketLabel').text(isToken ? 'Token' : 'Keterangan');
        $('#ketHelp').toggleClass('d-none', !isToken);
        if (isToken) {
            $('#ket')
                .val('')
                .attr('placeholder', 'Masukkan token PLN')
                .attr('inputmode', 'numeric');
        } else {
            $('#ket')
                .removeAttr('inputmode')
                .attr('placeholder', '')
                .val(kode ? kode + ' - ' + produk : '');
        }
    }

    function populateProviderPills(list) {
        const map = {};
        list.forEach(p => {
            const prov = String(p.provider || '').trim();
            if (prov !== '') map[prov] = (map[prov] || 0) + 1;
        });
        const provs = Object.keys(map).sort();
        let html = '<button type="button" class="zp-provider-pill' + (currentProvider === '' ? ' selected' : '') + '" data-provider="">Semua</button>';
        provs.forEach(prov => {
            html += '<button type="button" class="zp-provider-pill' + (currentProvider.toLowerCase() === prov.toLowerCase() ? ' selected' : '') + '" data-provider="' + escapeHtml(prov) + '">' + escapeHtml(prov) + ' (' + map[prov] + ')</button>';
        });
        $('#produkProviderPills').html(html);
    }

    function renderProdukList() {
        const q = ($('#produkSearch').val() || '').toLowerCase().trim();
        const prov = currentProvider.toLowerCase();
        const filtered = currentProdukList.filter(p => {
            const nama = String(p.produk || p.keterangan || '');
            const kode = String(p.kode || '');
            const provider = String(p.provider || '').trim();
            const kat = String(p.kategori || '').trim();
            const sub = String(p.kategori_api || '').trim();
            if (prov && provider.toLowerCase() !== prov) return false;
            if (!q) return true;
            const hay = (kode + ' ' + nama + ' ' + provider + ' ' + kat + ' ' + sub).toLowerCase();
            return hay.indexOf(q) !== -1;
        });
        let html = '';
        filtered.slice(0, showLimit).forEach(p => {
            const nama = String(p.produk || p.keterangan || '');
            const kode = String(p.kode || '');
            const provider = String(p.provider || '').trim();
            const sub = String(p.kategori_api || '').trim();
            const available = p.is_available ? '1' : '0';
            const note = [];
            if (p.is_open_amount) note.push('<div class="zp-produk-note">Nominal bebas</div>');
            if (p.need_inquiry) note.push('<div class="zp-produk-note warn">Perlu cek nama</div>');
            if (available === '0') note.push('<div class="zp-produk-note off">Tidak tersedia</div>');
            const subParts = [];
            if (kode) subParts.push('<span class="zp-produk-code">' + escapeHtml(kode) + '</span>');
            if (provider) subParts.push(escapeHtml(provider));
            if (sub) subParts.push(escapeHtml(sub));
            html += `
                <div class="produk-grid-item zp-produk-row${available === '0' ? ' is-off' : ''}"
                     data-kode="${escapeHtml(kode)}"
                     data-harga="${p.harga}"
                     data-produk="${escapeHtml(nama)}"
                     data-need-inquiry="${p.need_inquiry ? '1' : '0'}"
                     data-open-amount="${p.is_open_amount ? '1' : '0'}"
                     data-min-amount="${p.min_amount || 0}"
                     data-max-amount="${p.max_amount || 0}"
                     data-available="${available}">
                    <div class="d-flex align-items-start" style="gap:8px;">
                        <span class="zp-cat-ico" style="width:26px;height:26px;flex:0 0 26px;font-size:.7rem;background:${escapeHtml(p.icon_bg || '#f3f4f6')};color:${escapeHtml(p.icon_color || '#6b7280')};"><i class="fa ${escapeHtml(p.icon || 'fa-box')}"></i></span>
                        <div>
                            <div class="zp-produk-name">${escapeHtml(nama)}</div>
                            <div class="zp-produk-sub">${subParts.join(' &bull; ')}</div>
                        </div>
                    </div>
                    <div>
                        <div class="zp-produk-price">Rp ${parseInt(p.harga || 0).toLocaleString('id-ID')}</div>
                        ${note.join('')}
                    </div>
                </div>`;
        });
        produkAccordion.html(html || '<div class="text-center text-muted p-3">Produk tidak ditemukan</div>');
        const shown = Math.min(showLimit, filtered.length);
        $('#produkCount').text(filtered.length ? (shown + ' dari ' + filtered.length + ' produk') : '0 produk');
        $('#produkMore').toggle(filtered.length > showLimit);
    }

    function applyProdukFilter() {
        showLimit = ZP_PAGE_SIZE;
        renderProdukList();
    }

    function loadProduk(kategori) {
        currentKategori = kategori || '';
        currentProvider = '';
        showLimit = ZP_PAGE_SIZE;
        $('#produkKategoriLabel').text(currentKategori ? '(' + currentKategori + ')' : '');
        $('#zpKategoriInfo').text(currentKategori ? 'Kategori: ' + currentKategori : '');
        produkAccordionContainer.show();
        produkAccordion.html('<div class="text-center text-muted p-3">Memuat produk...</div>');
        $('#produkSearch').val('');
        $('#produkProviderPills').html('');
        $('#produkMore').hide();
        $.getJSON('<?=base_url('transaksi/get_produk.php')?>', { kategori: kategori }, function(data) {
            if (data.success) {
                currentProdukList = data.produk || [];
                populateProviderPills(currentProdukList);
                renderProdukList();
            } else {
                currentProdukList = [];
                produkAccordion.html('<div class="text-center text-danger p-3">Gagal memuat produk</div>');
                $('#produkCount').text('');
            }
        }).fail(function() {
            currentProdukList = [];
            produkAccordion.html('<div class="text-center text-danger p-3">Gagal memuat produk ZapUp</div>');
            $('#produkCount').text('');
        });
    }

    $(document).on('click', '.kategori-card', function() {
        $('.kategori-card').removeClass('selected');
        $(this).addClass('selected');
        loadProduk($(this).data('kategori'));
    });

    $(document).on('input', '#produkSearch', applyProdukFilter);
    $(document).on('keydown', '#produkSearch', function(e) { if (e.key === 'Enter') e.preventDefault(); });
    $(document).on('click', '.zp-provider-pill', function() {
        currentProvider = String($(this).data('provider') || '');
        $('.zp-provider-pill').removeClass('selected');
        $(this).addClass('selected');
        applyProdukFilter();
    });
    $(document).on('click', '#btnProdukMore', function() {
        showLimit += ZP_PAGE_SIZE;
        renderProdukList();
    });

    $(document).on('click', '.produk-grid-item', function() {
        if ($(this).data('available') == '0') {
            Swal && Swal.fire({icon:'warning', title:'Produk tidak tersedia', text:'Produk ini sedang gangguan / tidak tersedia.'});
            return;
        }
        $('.produk-grid-item').removeClass('selected');
        $(this).addClass('selected');
        const kode = $(this).data('kode');
        const produk = $(this).data('produk');
        const harga = $(this).data('harga');
        const openAmount = $(this).data('open-amount') == '1';
        const needInquiry = $(this).data('need-inquiry') == '1';

        $('#produk_kode').val(kode);
        $('#produk').val(produk);
        $('#harga').val(formatRupiah(String(harga || 0)));
        $('#amount').val('');

        let info = 'Kode: ' + kode;
        if (needInquiry) info += ' • Perlu cek nama/tagihan sebelum beli';
        if (openAmount) info += ' • Nominal bebas (isi nominal sesuai kebutuhan)';
        $('#produkInfo').text(info);

        setKetMode(produk, kode);
    });

    // Muat kategori pertama otomatis (seperti tab default di ZapUp)
    const firstKategori = $('#zpKategoriTabs .kategori-card').first();
    if (firstKategori.length) firstKategori.trigger('click');

    // ZapUp inquiry (cek nama/tagihan)
    $(document).on('click', '#btnZapupInquiry', function() {
        const kode = ($('#produk_kode').val() || '').trim();
        const idpel = ($('#idpel').val() || '').trim();
        if (!kode) { Swal && Swal.fire({icon:'warning', title:'Pilih produk dulu', text:'Pilih produk ZapUp terlebih dahulu.'}); return; }
        if (!idpel) { Swal && Swal.fire({icon:'warning', title:'Nomor tujuan kosong', text:'Isi ID Pelanggan / No Tujuan dulu.'}); return; }
        const btn = $(this);
        btn.prop('disabled', true);
        $('#inquiryInfo').text('Mengecek...');
        $.post('<?=base_url('transaksi/zapup_inquiry.php')?>', { product_code: kode, customer_no: idpel }, function(res) {
            btn.prop('disabled', false);
            if (res && res.success && res.data) {
                const d = res.data;
                let msg = 'Nama: ' + (d.name || '-');
                if (d.total) msg += ' | Total: Rp ' + parseInt(d.total).toLocaleString('id-ID');
                if (d.warning) msg += ' | ' + d.warning;
                $('#inquiryInfo').text(msg);
                if (d.name && !$('#nama').val()) { $('#nama').val(d.name); }
                if (d.total) { $('#harga').val(formatRupiah(String(d.total))); }
            } else {
                $('#inquiryInfo').text('Inquiry gagal: ' + ((res && res.message) || 'Unknown error'));
            }
        }, 'json').fail(function(xhr){
            btn.prop('disabled', false);
            $('#inquiryInfo').text('Inquiry gagal (network/server).');
        });
    });

    // Auto-submit filter
    $(document).on('change', '.auto-submit', function() {
        if ($(this).attr('name') !== 'per_page') {
            $('#filterForm').submit();
        }
    });

    let filterTimeout;
    $(document).on('keyup', 'input.auto-submit', function() {
        clearTimeout(filterTimeout);
        filterTimeout = setTimeout(() => {
            $('#filterForm').submit();
        }, 800);
    });

    // Checkbox logic
    $(document).on('click', '#checkAll', function() {
        $('.checkItem').prop('checked', this.checked);
        updateBulkActionVisibility();
    });

    $(document).on('change', '.checkItem', function() {
        updateBulkActionVisibility();
    });

    function updateBulkActionVisibility() {
        const checkedCount = $('.checkItem:checked').length;
        if (checkedCount > 0) {
            $('#bulkActionContainer').show();
            $('#selectedCount').text(checkedCount);
        } else {
            $('#bulkActionContainer').hide();
        }
    }

    // Bulk Edit
    $(document).on('click', '#btnBulkEdit', function() {
        const selectedIds = $('.checkItem:checked').map(function() { return this.value; }).get();
        if (selectedIds.length > 0) {
            $('#modalEditMultiple').modal('show');
            $('#loadingEditMultiple').show();
            $('#tableEditMultiple').hide();
            $('#btnSangatUnikSimpan').prop('disabled', true);

            $.getJSON('get_transaksi_multiple.php', { ids: selectedIds.join(',') }, function(data) {
                $('#loadingEditMultiple').hide();
                $('#tableEditMultiple').show();
                $('#btnSangatUnikSimpan').prop('disabled', false);

                if (data.success) {
                    let html = '';
                    data.data.forEach(t => {
                        html += `
                            <tr>
                                <td><input type="date" name="transaksi[${t.id_transaksi}][tgl]" value="${t.tgl}" class="form-control form-control-sm" required></td>
                                <td><input type="text" name="transaksi[${t.id_transaksi}][idpel]" value="${t.idpel}" class="form-control form-control-sm" required></td>
                                <td><input type="text" name="transaksi[${t.id_transaksi}][nama]" value="${t.nama}" class="form-control form-control-sm" required></td>
                                <td>
                                    <select name="transaksi[${t.id_transaksi}][id_bayar]" class="form-control form-control-sm">
                                        <option value="">Pilih Jenis</option>
                                        ${data.jenis_bayar.map(jb => `<option value="${jb.id_bayar}" ${t.id_bayar == jb.id_bayar ? 'selected' : ''}>${jb.jenis_bayar}</option>`).join('')}
                                    </select>
                                </td>
                                <td><input type="text" name="transaksi[${t.id_transaksi}][harga]" value="${parseInt(t.harga).toLocaleString('id-ID')}" class="form-control form-control-sm input-rupiah" required></td>
                                <td>
                                    <select name="transaksi[${t.id_transaksi}][status]" class="form-control form-control-sm">
                                        <option value="Lunas" ${t.status === 'Lunas' ? 'selected' : ''}>Lunas</option>
                                        <option value="Belum" ${t.status === 'Belum' ? 'selected' : ''}>Belum Bayar</option>
                                    </select>
                                </td>
                                <td><input type="text" name="transaksi[${t.id_transaksi}][ket]" value="${t.ket || ''}" class="form-control form-control-sm"></td>
                            </tr>`;
                    });
                    $('#tbodyEditMultiple').html(html);
                } else {
                    Swal.fire('Error', 'Gagal memuat data: ' + data.message, 'error');
                }
            });
        }
    });

    // Single Delete
    $(document).on('click', '.btn-hapus-single', function() {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Hapus Transaksi?',
            text: "Data akan dihapus permanen!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus'
        }).then((result) => {
            if (result.isConfirmed) window.location.href = 'hapus.php?id=' + id;
        });
    });

    // Bulk Delete
    $(document).on('click', '#btnBulkDelete', function() {
        const selectedCount = $('.checkItem:checked').length;
        if (selectedCount > 0) {
            Swal.fire({
                title: 'Hapus ' + selectedCount + ' Transaksi?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus'
            }).then((result) => {
                if (result.isConfirmed) $('#formMultiple').attr('action', 'hapus_transaksi_multiple.php').submit();
            });
        }
    });

    $(document).on('input', '.input-rupiah', function() {
        var raw = $(this).val().replace(/[^0-9]/g, '');
        if (raw === '') { $(this).val(''); return; }
        $(this).val(parseInt(raw).toLocaleString('id-ID'));
    });

    $(document).on('submit', '#formTambahTransaksi, #formUpdateMultiple', function() {
        $(this).find('.input-rupiah').each(function() {
            $(this).val(cleanRupiah($(this).val()));
        });
    });

    setTimeout(() => {
        const target = $('#formTambahTransaksi');
        if (target.length) $('html, body').animate({ scrollTop: target.offset().top - 80 }, 500);
    }, 300);
});

function resetForm() {
    $('#formTambahTransaksi')[0].reset();
    $('#produk_kode').val('');
    $('#amount').val('');
    $('#produkInfo').text('');
    $('#inquiryInfo').text('');
    $('#produk-accordion-container').hide();
    $('.kategori-card').removeClass('selected');
    $('#zpKategoriInfo').text('');
    $('#ketLabel').text('Keterangan');
    $('#ketHelp').addClass('d-none');
    $('#ket').removeAttr('inputmode').attr('placeholder', '').val('');
}
</script>

<?php include_once('modal_item.php'); ?>
<?php include_once('../footer.php'); ?>

<?php
 // Tampilkan pesan sukses/error menggunakan SweetAlert jika ada
 if (isset($_SESSION['success_message'])) {
     $type = $_SESSION['success_type'] ?? 'success';
     $msg = $_SESSION['success_message'];
     echo "<script>
         document.addEventListener('DOMContentLoaded', function() {
             if (typeof Swal !== 'undefined') {
                 Swal.fire({ icon: '$type', title: '" . ($type == 'success' ? 'Berhasil' : 'Peringatan') . "', text: '$msg', timer: 3000, showConfirmButton: false });
             } else {
                 alert('$msg');
             }
         });
     </script>";
     unset($_SESSION['success_message'], $_SESSION['success_type']);
 }
 if (isset($_SESSION['hapus_message'])) {
     $type = $_SESSION['hapus_success'] ? 'success' : 'error';
     $msg = $_SESSION['hapus_message'];
     echo "<script>
         document.addEventListener('DOMContentLoaded', function() {
             if (typeof Swal !== 'undefined') {
                 Swal.fire({ icon: '$type', title: '" . ($type == 'success' ? 'Berhasil' : 'Gagal') . "', text: '$msg', timer: 3000, showConfirmButton: false });
             } else {
                 alert('$msg');
             }
         });
     </script>";
     unset($_SESSION['hapus_message'], $_SESSION['hapus_success']);
 }
 if (isset($post_error_msg)) {
     echo "<script>
         document.addEventListener('DOMContentLoaded', function() {
             if (typeof Swal !== 'undefined') {
                 Swal.fire({ icon: 'error', title: 'Gagal', text: '" . addslashes($post_error_msg) . "' });
             } else {
                 alert('" . addslashes($post_error_msg) . "');
             }
         });
     </script>";
 }
 ?>

<?php ob_end_flush(); ?>
