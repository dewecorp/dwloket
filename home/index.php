<?php
$page_title = 'Dashboard';
// config/config.php sudah di-include di header.php, tidak perlu di-include lagi
include_once('../header.php');
require_once '../libs/log_activity.php';
require_once '../libs/saldo_helper.php';
require_once '../libs/transaksi_cleanup.php';
require_once '../libs/zapup_helper.php';

// Jalankan auto cleanup transaksi lama (maksimal 1 kali per hari)
// Cleanup akan berjalan secara otomatis saat dashboard diakses
@auto_cleanup_old_transactions($koneksi);

$id = @$_GET['id'];
$data_pelanggan = $koneksi->query("SELECT * FROM pelanggan");
$jumlah_pelanggan = $data_pelanggan->num_rows;
$data_transaksi = $koneksi->query("SELECT * FROM transaksi");
$jumlah_transaksi = $data_transaksi->num_rows;
$jumlah_jenisbayar = 0; // legacy (jenis bayar dihapus)

// Hitung total saldo: utamakan ZapUp
$saldo_source = 'Lokal';
$total_saldo = get_total_saldo($koneksi);
if (function_exists('zapup_is_configured') && zapup_is_configured($koneksi)) {
    $bal = zapup_get_balance($koneksi);
    if ($bal['success'] && isset($bal['data']['balance'])) {
        $total_saldo = (float)$bal['data']['balance'];
        $saldo_source = 'ZapUp';
    }
}

// Keuntungan (aman jika kolom ZapUp belum ada di DB)
$total_profit = 0;
$total_modal = 0;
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

// Data untuk grafik transaksi per bulan (12 bulan terakhir / 1 tahun)
$bulan_ina = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bulan_ina_pendek = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$chart_labels = [];
$chart_data = [];
$chart_pendapatan = [];

for ($i = 11; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $month_num = (int)date('n', strtotime("-$i months"));
    $month_year = date('Y', strtotime("-$i months"));
    $month_label = $bulan_ina_pendek[$month_num] . ' ' . $month_year;
    $chart_labels[] = $month_label;

    // Hitung jumlah transaksi per bulan
    $transaksi_query = $koneksi->query("SELECT COUNT(*) as jumlah FROM transaksi WHERE DATE_FORMAT(tgl, '%Y-%m') = '$month'");
    $transaksi_data = $transaksi_query->fetch_assoc();
    $chart_data[] = (int)$transaksi_data['jumlah'];

    // Hitung total pendapatan per bulan (menggunakan CAST karena harga adalah varchar)
    $pendapatan_query = $koneksi->query("SELECT SUM(CAST(harga AS UNSIGNED)) as total FROM transaksi WHERE DATE_FORMAT(tgl, '%Y-%m') = '$month' AND status = 'Lunas'");
    $pendapatan_data = $pendapatan_query->fetch_assoc();
    $chart_pendapatan[] = (float)($pendapatan_data['total'] ?: 0);
}

// Data aktivitas terbaru
$recent_activities = get_recent_activities(10);
$total_activities = count($recent_activities);

// Total pendapatan bulan ini (menggunakan CAST karena harga adalah varchar)
$bulan_ini = date('Y-m');
$pendapatan_bulan_ini_query = $koneksi->query("SELECT SUM(CAST(harga AS UNSIGNED)) as total FROM transaksi WHERE DATE_FORMAT(tgl, '%Y-%m') = '$bulan_ini' AND status = 'Lunas'");
$pendapatan_bulan_ini = $pendapatan_bulan_ini_query->fetch_assoc();
$total_pendapatan_bulan_ini = $pendapatan_bulan_ini['total'] ?: 0;
?>
        <style>
        .border-left-primary {
            border-left: 0.25rem solid #047857 !important;
        }
        .border-left-success {
            border-left: 0.25rem solid #10b981 !important;
        }
        .border-left-info {
            border-left: 0.25rem solid #0d9488 !important;
        }
        .border-left-warning {
            border-left: 0.25rem solid #f6c23e !important;
        }
        .text-xs {
            font-size: 0.7rem;
        }
        .text-gray-300 {
            color: #dddfeb !important;
        }
        .text-gray-800 {
            color: #5a5c69 !important;
        }
        .shadow {
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
        }
        /* Styling untuk grafik - Perbaikan maksimal untuk mencegah overflow */
        #chart-transaksi,
        #chart-pendapatan {
            position: relative;
            overflow: hidden !important;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        #chart-transaksi .c3,
        #chart-pendapatan .c3 {
            overflow: hidden !important;
            width: 100% !important;
            max-width: 100% !important;
        }
        #chart-transaksi svg,
        #chart-pendapatan svg {
            overflow: visible !important;
            max-width: 100% !important;
            width: 100% !important;
            height: auto !important;
            display: block;
            margin: 0;
            padding: 0;
        }
        .c3 svg {
            font-family: var(--dwl-font, 'DWL Sans'), sans-serif;
            overflow: hidden !important;
        }
        .c3-axis-x .tick text,
        .c3-axis-y .tick text {
            font-size: 9px;
            fill: #5a5c69;
        }
        .c3-axis-x .tick text {
            text-anchor: end;
        }
        .c3-legend-item text {
            font-size: 10px;
            fill: #5a5c69;
        }
        .c3-tooltip {
            border-radius: 4px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        .c3-bar {
            stroke-width: 0;
        }
        .c3-line {
            stroke-width: 2.5px;
        }
        .c3-circle {
            r: 3;
        }
        /* Pastikan container grafik tidak overflow */
        .card-body {
            overflow: hidden !important;
            position: relative;
            padding: 1rem;
        }
        .card {
            overflow: hidden !important;
        }
        /* Pastikan grafik container tidak melebihi parent */
        .c3-chart {
            overflow: hidden !important;
        }
        .c3-chart-arcs,
        .c3-chart-bars,
        .c3-chart-lines {
            overflow: hidden !important;
        }
        /* Pastikan semua elemen dalam container */
        .c3-axis-x {
            overflow: visible;
        }
        .c3-axis-x .domain {
            overflow: visible;
        }
        .c3-legend {
            overflow: visible;
        }
        /* Fix untuk card yang berisi grafik */
        .card.shadow .card-body {
            padding: 1rem;
        }
        /* Styling untuk timeline aktivitas */
        .activity-timeline-container {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e0 #f7fafc;
        }
        .activity-timeline-container::-webkit-scrollbar {
            width: 8px;
        }
        .activity-timeline-container::-webkit-scrollbar-track {
            background: #f7fafc;
            border-radius: 4px;
        }
        .activity-timeline-container::-webkit-scrollbar-thumb {
            background: #cbd5e0;
            border-radius: 4px;
        }
        .activity-timeline-container::-webkit-scrollbar-thumb:hover {
            background: #a0aec0;
        }
        .timeline {
            list-style: none;
            padding: 0;
            margin: 0;
            position: relative;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e2e8f0;
        }
        .timeline-item {
            position: relative;
            padding-left: 50px;
        }
        .timeline-marker {
            position: absolute;
            left: 8px;
            top: 8px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .timeline-marker i {
            font-size: 12px;
        }
        .timeline-content {
            position: relative;
        }
        .border-left-primary {
            border-left: 0.25rem solid #047857 !important;
        }
        .border-left-success {
            border-left: 0.25rem solid #10b981 !important;
        }
        .border-left-warning {
            border-left: 0.25rem solid #f6c23e !important;
        }
        .border-left-danger {
            border-left: 0.25rem solid #e74a3b !important;
        }
        .border-left-info {
            border-left: 0.25rem solid #0d9488 !important;
        }
        .bg-primary {
            background-color: #047857 !important;
        }
        .bg-success {
            background-color: #10b981 !important;
        }
        .bg-warning {
            background-color: #f59e0b !important;
        }
        .bg-danger {
            background-color: #ef4444 !important;
        }
        .bg-info {
            background-color: #0d9488 !important;
        }
        .card.border-left-primary,
        .card.border-left-success,
        .card.border-left-info,
        .card.border-left-warning,
        .card.border-left-danger {
            border-top: 0;
            border-right: 0;
            border-bottom: 0;
            border-radius: 14px;
        }

        .stat-card {
            transition: transform .2s, box-shadow .2s;
            border: 0 !important;
            border-radius: 16px !important;
            background: linear-gradient(135deg, #059669 0%, #047857 100%) !important;
            color: #ffffff !important;
            box-shadow: 0 14px 28px -20px rgba(6, 95, 70, 0.75) !important;
            position: relative;
            overflow: hidden;
        }
        .stat-card::after {
            content: '';
            position: absolute;
            right: -28px;
            bottom: -34px;
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.12);
            pointer-events: none;
        }
        .stat-card.border-left-primary { background: linear-gradient(135deg, #059669 0%, #047857 100%) !important; }
        .stat-card.border-left-success { background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%) !important; }
        .stat-card.border-left-info { background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%) !important; }

        .stat-card.stat-card-saldo { background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%) !important; }
        .stat-card.stat-card-saldo.border-left-warning { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important; }
        .stat-card.stat-card-saldo.border-left-danger { background: linear-gradient(135deg, #ef4444 0%, #b91c1c 100%) !important; }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 20px 34px -20px rgba(15, 23, 42, 0.75) !important;
        }
        .stat-card .card-body {
            padding: 1rem 1.1rem !important;
            display: flex;
            align-items: center;
            position: relative;
            z-index: 1;
        }
        .stat-card .stat-icon:not(#x) {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            font-size: 1.35rem !important;
            opacity: 1;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff !important;
        }
        .stat-card .stat-label:not(#x) {
            font-size: 0.66rem !important;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            opacity: 1;
            margin-bottom: 0.3rem;
            color: rgba(255, 255, 255, 0.85) !important;
        }
        .stat-card .stat-value:not(#x) {
            font-size: 1.35rem !important;
            font-weight: 700;
            letter-spacing: -0.02em;
            margin-bottom: 0;
            color: #ffffff !important;
        }
        .stat-card .stat-status:not(#x) {
            font-size: 0.7rem !important;
            font-weight: 600;
            opacity: 1;
            color: rgba(255, 255, 255, 0.85) !important;
        }
        .stat-card .stat-status i {
            color: #ffffff !important;
        }

        /* Mobile: sembunyikan grafik, sisakan ringkasan pendapatan */
        @media (max-width: 767.98px) {
            .dashboard-chart-row .chart-transaksi-col {
                display: none !important;
            }
            #chart-pendapatan {
                display: none !important;
            }
            .dashboard-chart-row .col-lg-4 .modern-card-body {
                padding-bottom: 18px;
            }
            /* Sembunyikan data aktivitas di mobile */
            .dashboard-activity-row {
                display: none !important;
            }
        }
        </style>
    <div class="container-fluid">
            <!-- Statistik -->
            <div class="row mb-2">
                <?php
                $saldo_border_class = $total_saldo < 0 ? 'danger' : ($total_saldo < 100000 ? 'warning' : 'success');
                $saldo_text_class = $saldo_border_class == 'danger' ? 'text-danger' : ($saldo_border_class == 'warning' ? 'text-warning' : 'text-success');
                $saldo_status_text = $total_saldo < 0 ? 'Saldo Negatif!' : ($total_saldo < 100000 ? 'Saldo Rendah' : 'Saldo Aktif');
                ?>

                <div class="col-6 col-md-3 mb-3">
                    <div class="card border-left-primary shadow stat-card h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center justify-content-between w-100">
                                <div class="col mr-2">
                                    <div class="stat-label">Total Pelanggan</div>
                                    <div class="stat-value"><?=$jumlah_pelanggan?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fa fa-users stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-3 mb-3">
                    <div class="card border-left-success shadow stat-card h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center justify-content-between w-100">
                                <div class="col mr-2">
                                    <div class="stat-label">Keuntungan</div>
                                    <div class="stat-value">Rp <?=number_format($total_profit, 0, ',', '.')?></div>
                                    <div class="stat-status">Modal: Rp <?=number_format($total_modal, 0, ',', '.')?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fa fa-chart-line stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-3 mb-3">
                    <div class="card border-left-info shadow stat-card h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center justify-content-between w-100">
                                <div class="col mr-2">
                                    <div class="stat-label">Total Transaksi</div>
                                    <div class="stat-value"><?=$jumlah_transaksi?></div>
                                </div>
                                <div class="col-auto">
                                    <i class="fa fa-shopping-cart stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-md-3 mb-3">
                    <div class="card border-left-<?=$saldo_border_class?> shadow stat-card stat-card-saldo h-100">
                        <div class="card-body">
                            <div class="row no-gutters align-items-center justify-content-between w-100">
                                <div class="col mr-2">
                                    <div class="stat-label">Saldo (<?=$saldo_source?>)</div>
                                    <div class="stat-value">Rp <?=number_format($total_saldo, 0, ',', '.')?></div>
                                    <div class="stat-status">
                                        <i class="fa fa-<?=$total_saldo < 0 ? 'exclamation-triangle' : ($total_saldo < 100000 ? 'exclamation-circle' : 'check-circle')?>"></i>
                                        <?=$saldo_status_text?>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <i class="fa fa-money-bill-alt stat-icon"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Grafik Transaksi dan Pendapatan -->
            <div class="row mb-2 dashboard-chart-row">
                <div class="col-lg-8 chart-transaksi-col">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <h4>
                                <i class="fa fa-chart-bar"></i> Grafik Transaksi (1 Tahun Terakhir)
                            </h4>
                        </div>
                        <div class="modern-card-body">
                            <div id="chart-transaksi" style="height: 350px; overflow: hidden !important; width: 100% !important; max-width: 100% !important; position: relative; margin: 0; padding: 0;"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <h4>
                                <i class="fa fa-chart-line"></i> Pendapatan Bulan Ini
                            </h4>
                        </div>
                        <div class="modern-card-body">
                            <div class="text-center mb-3">
                                <h2 class="text-success font-weight-bold mb-0">Rp <?=number_format($total_pendapatan_bulan_ini, 0, ",", ".")?></h2>
                                <small class="text-muted">Total pendapatan bulan <?=$bulan_ina[(int)date('n')] . ' ' . date('Y')?></small>
                            </div>
                            <div id="chart-pendapatan" style="height: 280px; overflow: hidden;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Menu grid khusus mobile: di bawah kartu & box pendapatan -->
            <?php include __DIR__ . '/../mobile_menu.php'; ?>

            <!-- Aktivitas Terbaru -->
            <div class="row dashboard-activity-row">
                <div class="col-lg-12">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <h4>
                                    <i class="fa fa-history"></i> Aktivitas Terbaru
                                </h4>
                                <span class="badge badge-light badge-pill" style="font-size: 0.9rem;">
                                    <i class="fa fa-list"></i> <?=$total_activities?> Aktivitas
                                </span>
                            </div>
                        </div>
                        <div class="modern-card-body">
                            <div class="activity-timeline-container" style="max-height: 500px; overflow-y: auto; padding-right: 10px;">
                                <?php if (empty($recent_activities)): ?>
                                <div class="alert alert-info">
                                    <i class="fa fa-info-circle"></i> Belum ada aktivitas yang tercatat
                                </div>
                                <?php else: ?>
                                <ul class="timeline">
                                    <?php foreach ($recent_activities as $index => $activity):
                                        $icon = 'fa-circle';
                                        $color = 'primary';
                                        $badge_color = 'primary';

                                        switch($activity['action']) {
                                            case 'create':
                                            case 'tambah':
                                                $icon = 'fa-plus-circle';
                                                $color = 'success';
                                                $badge_color = 'success';
                                                break;
                                            case 'update':
                                            case 'edit':
                                                $icon = 'fa-edit';
                                                $color = 'warning';
                                                $badge_color = 'warning';
                                                break;
                                            case 'delete':
                                            case 'hapus':
                                                $icon = 'fa-trash';
                                                $color = 'danger';
                                                $badge_color = 'danger';
                                                break;
                                            case 'login':
                                                $icon = 'fa-sign-in-alt';
                                                $color = 'info';
                                                $badge_color = 'info';
                                                break;
                                            case 'backup':
                                            case 'restore':
                                                $icon = 'fa-database';
                                                $color = 'primary';
                                                $badge_color = 'primary';
                                                break;
                                        }

                                        $time_ago = '';
                                        $created = strtotime($activity['created_at']);
                                        $now = time();
                                        $diff = $now - $created;

                                        if ($diff < 60) {
                                            $time_ago = 'Baru saja';
                                        } elseif ($diff < 3600) {
                                            $time_ago = floor($diff / 60) . ' menit yang lalu';
                                        } elseif ($diff < 86400) {
                                            $time_ago = floor($diff / 3600) . ' jam yang lalu';
                                        } elseif ($diff < 604800) {
                                            $time_ago = floor($diff / 86400) . ' hari yang lalu';
                                        } else {
                                            $time_ago = date('d/m/Y H:i', $created);
                                        }
                                    ?>
                                    <li class="timeline-item mb-4">
                                        <div class="timeline-marker bg-<?=$badge_color?>">
                                            <i class="fa <?=$icon?> text-white"></i>
                                        </div>
                                        <div class="timeline-content">
                                            <div class="card border-left-<?=$badge_color?> shadow-sm">
                                                <div class="card-body p-3">
                                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                                        <h6 class="mb-0 font-weight-bold">
                                                            <?=htmlspecialchars($activity['nama_user'])?>
                                                            <span class="badge badge-<?=$badge_color?> ml-2"><?=ucfirst($activity['action'])?></span>
                                                        </h6>
                                                        <small class="text-muted">
                                                            <i class="fa fa-clock"></i> <?=$time_ago?>
                                                        </small>
                                                    </div>
                                                    <p class="mb-1 text-muted small">
                                                        <i class="fa fa-folder"></i> <strong><?=ucfirst($activity['module'])?></strong>
                                                    </p>
                                                    <p class="mb-0 small"><?=htmlspecialchars($activity['description'])?></p>
                                                </div>
                                            </div>
                                        </div>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Chart Scripts -->
        <script src="<?=base_url()?>/files/assets/libs/chartist/dist/chartist.min.js"></script>
        <script src="<?=base_url()?>/files/assets/extra-libs/c3/d3.min.js"></script>
        <script src="<?=base_url()?>/files/assets/extra-libs/c3/c3.min.js"></script>

        <script>
        // Fungsi untuk mendapatkan lebar container yang tepat
        function getContainerWidth(selector) {
            var element = document.querySelector(selector);
            if (element) {
                var style = window.getComputedStyle(element);
                var paddingLeft = parseFloat(style.paddingLeft) || 0;
                var paddingRight = parseFloat(style.paddingRight) || 0;
                return element.clientWidth - paddingLeft - paddingRight;
            }
            return 0;
        }

        // Grafik Transaksi per Bulan
        var chartTransaksi;
        function initChartTransaksi() {
            // Grafik disembunyikan di mode mobile
            if (window.matchMedia('(max-width: 767.98px)').matches) return;

            var container = document.getElementById('chart-transaksi');
            if (!container) return;

            var containerWidth = getContainerWidth('#chart-transaksi');
            if (containerWidth <= 0) {
                setTimeout(initChartTransaksi, 100);
                return;
            }

            chartTransaksi = c3.generate({
                bindto: '#chart-transaksi',
                data: {
                    columns: [
                        ['Transaksi', <?=implode(',', $chart_data)?>]
                    ],
                    type: 'bar',
                    colors: {
                        'Transaksi': '#047857'
                    },
                    labels: false
                },
                axis: {
                    x: {
                        type: 'category',
                        categories: [<?=implode(',', array_map(function($label) { return "'" . $label . "'"; }, $chart_labels))?>],
                        tick: {
                            rotate: -45,
                            multiline: false,
                            culling: false
                        }
                    },
                    y: {
                        label: {
                            text: 'Jumlah Transaksi',
                            position: 'outer-middle'
                        },
                        tick: {
                            format: function (d) {
                                return d;
                            }
                        }
                    }
                },
                bar: {
                    width: {
                        ratio: 0.6
                    }
                },
                grid: {
                    y: {
                        show: true
                    }
                },
                tooltip: {
                    format: {
                        value: function (value) {
                            return value + ' transaksi';
                        }
                    }
                },
                padding: {
                    top: 10,
                    right: 5,
                    bottom: 70,
                    left: 50
                },
                legend: {
                    show: true,
                    position: 'inset',
                    inset: {
                        anchor: 'top-right',
                        x: 0,
                        y: 0
                    }
                },
                size: {
                    width: containerWidth
                },
                onresize: function() {
                    var newWidth = getContainerWidth('#chart-transaksi');
                    if (newWidth > 0 && this.api) {
                        this.api.resize({
                            width: newWidth
                        });
                    }
                },
                onrendered: function() {
                    var svg = d3.select('#chart-transaksi svg');
                    var containerWidth = getContainerWidth('#chart-transaksi');
                    if (svg.node() && containerWidth > 0) {
                        svg.attr('width', containerWidth);
                        svg.style('width', containerWidth + 'px');
                        svg.style('max-width', '100%');
                        svg.style('overflow', 'visible');
                    }
                }
            });
        }

        // Inisialisasi setelah DOM ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initChartTransaksi);
        } else {
            setTimeout(initChartTransaksi, 100);
        }

        // Handle window resize
        var resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                if (chartTransaksi && chartTransaksi.api) {
                    var newWidth = getContainerWidth('#chart-transaksi');
                    if (newWidth > 0) {
                        chartTransaksi.api.resize({
                            width: newWidth
                        });
                    }
                }
            }, 250);
        });

        // Grafik Pendapatan per Bulan
        var chartPendapatan;
        function initChartPendapatan() {
            // Grafik disembunyikan di mode mobile
            if (window.matchMedia('(max-width: 767.98px)').matches) return;

            var container = document.getElementById('chart-pendapatan');
            if (!container) return;

            var containerWidth = getContainerWidth('#chart-pendapatan');
            if (containerWidth <= 0) {
                setTimeout(initChartPendapatan, 100);
                return;
            }

            chartPendapatan = c3.generate({
                bindto: '#chart-pendapatan',
                data: {
                    columns: [
                        ['Pendapatan', <?=implode(',', $chart_pendapatan)?>]
                    ],
                    type: 'area',
                    colors: {
                        'Pendapatan': '#10b981'
                    },
                    labels: false
                },
                axis: {
                    x: {
                        type: 'category',
                        categories: [<?=implode(',', array_map(function($label) { return "'" . substr($label, 0, 3) . "'"; }, $chart_labels))?>],
                        tick: {
                            rotate: -45,
                            multiline: false,
                            culling: false
                        }
                    },
                    y: {
                        tick: {
                            format: function (d) {
                                if (d >= 1000000) {
                                    return (d / 1000000).toFixed(1) + 'M';
                                } else if (d >= 1000) {
                                    return (d / 1000).toFixed(1) + 'K';
                                }
                                return d;
                            }
                        }
                    }
                },
                grid: {
                    y: {
                        show: true
                    }
                },
                tooltip: {
                    format: {
                        value: function (value) {
                            return 'Rp ' + value.toLocaleString('id-ID');
                        }
                    }
                },
                point: {
                    show: true,
                    r: 3
                },
                area: {
                    zerobased: true
                },
                padding: {
                    top: 10,
                    right: 5,
                    bottom: 70,
                    left: 40
                },
                legend: {
                    show: false
                },
                size: {
                    width: containerWidth
                },
                onresize: function() {
                    var newWidth = getContainerWidth('#chart-pendapatan');
                    if (newWidth > 0 && this.api) {
                        this.api.resize({
                            width: newWidth
                        });
                    }
                },
                onrendered: function() {
                    var svg = d3.select('#chart-pendapatan svg');
                    var containerWidth = getContainerWidth('#chart-pendapatan');
                    if (svg.node() && containerWidth > 0) {
                        svg.attr('width', containerWidth);
                        svg.style('width', containerWidth + 'px');
                        svg.style('max-width', '100%');
                        svg.style('overflow', 'visible');
                    }
                }
            });
        }

        // Inisialisasi setelah DOM ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initChartPendapatan);
        } else {
            setTimeout(initChartPendapatan, 100);
        }

        // Handle window resize untuk grafik pendapatan
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                if (chartPendapatan && chartPendapatan.api) {
                    var newWidth = getContainerWidth('#chart-pendapatan');
                    if (newWidth > 0) {
                        chartPendapatan.api.resize({
                            width: newWidth
                        });
                    }
                }
            }, 250);
        });

        // Muat grafik saat layar melebar dari mobile ke desktop
        var chartInitTimer;
        window.addEventListener('resize', function() {
            if (window.matchMedia('(max-width: 767.98px)').matches) return;
            clearTimeout(chartInitTimer);
            chartInitTimer = setTimeout(function() {
                if (!chartTransaksi) initChartTransaksi();
                if (!chartPendapatan) initChartPendapatan();
            }, 300);
        });
        </script>
        <?php include_once('../footer.php'); ?>
