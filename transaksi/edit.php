<?php
$page_title = 'Edit Transaksi';
include_once('../config/config.php');
require_once '../libs/produk_helper.php';

// Cek dan tambahkan kolom produk jika belum ada
$check_column = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'produk'");
if (!$check_column || $check_column->num_rows == 0) {
    // Kolom produk belum ada, tambahkan
    $add_column_query = "ALTER TABLE `transaksi` ADD COLUMN `produk` VARCHAR(255) NULL AFTER `nama`";
    $koneksi->query($add_column_query);
}

// Session sudah di-start di config.php

// PROSES POST UPDATE HARUS SEBELUM HEADER UNTUK REDIRECT
if (isset($_POST['edit'])) {
    // Untuk POST, ambil ID dari POST
    $id     = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $tgl    = isset($_POST['tgl']) ? trim($_POST['tgl']) : '';
    $idpel  = isset($_POST['idpel']) ? trim($_POST['idpel']) : '';
    $nama   = isset($_POST['nama']) ? trim($_POST['nama']) : '';
    $produk = isset($_POST['produk']) ? trim($_POST['produk']) : '';
    $harga  = isset($_POST['harga']) ? trim($_POST['harga']) : '';
    $harga  = str_replace('.', '', $harga);
    $status = isset($_POST['status']) ? trim($_POST['status']) : '';
    $ket    = isset($_POST['ket']) ? trim($_POST['ket']) : '';

    // Validasi input - sama seperti tambah.php
    $error_msg = '';
    if (empty($tgl)) {
        $error_msg = 'Tanggal transaksi belum diisi.';
    } elseif (empty($idpel)) {
        $error_msg = 'ID pelanggan belum diisi.';
    } elseif (empty($nama)) {
        $error_msg = 'Nama pelanggan belum diisi.';
    } elseif (empty($harga) || floatval($harga) <= 0) {
        $error_msg = 'Harga tidak valid atau belum diisi. Harga: ' . $harga;
    } elseif (empty($id) || $id <= 0) {
        $error_msg = 'ID transaksi tidak valid.';
    }

    if (empty($error_msg)) {
        // Persiapkan data untuk Prepared Statement
        $harga = floatval($harga);

        // Status validation
        if (empty($status) || !in_array($status, ['Lunas', 'Belum'])) {
            // Jika status kosong atau tidak valid, ambil dari database yang sudah ada
            $status_query = $koneksi->query("SELECT status FROM transaksi WHERE id_transaksi=$id LIMIT 1");
            if ($status_query && $status_query->num_rows > 0) {
                $status_row = $status_query->fetch_assoc();
                $status = in_array($status_row['status'], ['Lunas', 'Belum']) ? $status_row['status'] : 'Belum';
            } else {
                $status = 'Belum'; // Default fallback
            }
        }

        // Ambil data transaksi lama sebelum update (untuk adjust saldo)
        $data_lama_query = $koneksi->query("SELECT status, harga FROM transaksi WHERE id_transaksi=" . intval($id) . " LIMIT 1");
        $status_lama = 'Belum';
        $harga_lama = 0;
        if ($data_lama_query && $data_lama_query->num_rows > 0) {
            $data_lama = $data_lama_query->fetch_assoc();
            $status_lama = $data_lama['status'] ?? 'Belum';
            $harga_lama = floatval($data_lama['harga'] ?? 0);
        }

        // Ambil id_bayar dari database yang sudah ada (jangan ubah id_bayar yang sudah ada)
        $id_bayar_query = $koneksi->query("SELECT id_bayar FROM transaksi WHERE id_transaksi=" . intval($id) . " LIMIT 1");
        $id_bayar_value = 1; // Default fallback
        if ($id_bayar_query && $id_bayar_query->num_rows > 0) {
            $id_bayar_row = $id_bayar_query->fetch_assoc();
            $id_bayar_value = intval($id_bayar_row['id_bayar']);
        } else {
            // Jika tidak ditemukan, ambil default dari tb_jenisbayar
            $default_query = $koneksi->query("SELECT id_bayar FROM tb_jenisbayar ORDER BY id_bayar ASC LIMIT 1");
            if ($default_query && $default_query->num_rows > 0) {
                $default_row = $default_query->fetch_assoc();
                $id_bayar_value = intval($default_row['id_bayar']);
            }
        }

        // Cek apakah kolom produk ada di tabel
        $check_column = $koneksi->query("SHOW COLUMNS FROM transaksi LIKE 'produk'");
        $has_produk_column = ($check_column && $check_column->num_rows > 0);

        // Prepare values
        $produk_val = !empty($produk) ? $produk : null;
        $ket_val = !empty($ket) ? $ket : '';

        // Query UPDATE dengan Prepared Statement
        if ($has_produk_column) {
            $query = "UPDATE transaksi SET tgl=?, idpel=?, nama=?, produk=?, id_bayar=?, harga=?, status=?, ket=? WHERE id_transaksi=?";
            $stmt = $koneksi->prepare($query);
            $stmt->bind_param("ssssidssi", $tgl, $idpel, $nama, $produk_val, $id_bayar_value, $harga, $status, $ket_val, $id);
        } else {
            $query = "UPDATE transaksi SET tgl=?, idpel=?, nama=?, id_bayar=?, harga=?, status=?, ket=? WHERE id_transaksi=?";
            $stmt = $koneksi->prepare($query);
            $stmt->bind_param("sssidssi", $tgl, $idpel, $nama, $id_bayar_value, $harga, $status, $ket_val, $id);
        }

        $sql = $stmt->execute();

        if ($sql) {
            // Log aktivitas
            require_once '../libs/log_activity.php';
            @log_activity('update', 'transaksi', 'Mengedit transaksi ID: ' . $id);

            // Proses adjust saldo jika ada perubahan status atau harga
            require_once '../libs/saldo_helper.php';
            $ket_saldo = 'Edit transaksi: ' . $nama . ' (ID: ' . $idpel . ')';
            if (!empty($produk)) {
                $ket_saldo .= ' - ' . $produk;
            }
            $saldo_result = proses_saldo_edit_transaksi($koneksi, $id, $status_lama, $status, $harga_lama, $harga, $ket_saldo);

            // Set flag sukses untuk ditampilkan SweetAlert di halaman transaksi
            if ($saldo_result['success']) {
                $_SESSION['success_message'] = 'Transaksi berhasil diedit';
            } else {
                $_SESSION['success_message'] = 'Transaksi berhasil diedit. ' . $saldo_result['message'];
                $_SESSION['success_type'] = 'warning';
            }

            // Redirect langsung ke halaman transaksi - sama seperti tambah.php
            header('Location: ' . base_url('transaksi/transaksi.php'));
            exit();
        } else {
            $db_error = mysqli_error($koneksi);
            $error_msg = 'Gagal menyimpan perubahan: ' . $db_error;
            $post_error_msg = $error_msg;
        }
    } else {
        $post_error_msg = $error_msg;
    }
}

// Validasi ID parameter untuk GET request - HARUS SEBELUM include header.php
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (empty($id) || $id <= 0) {
    header('Location: ' . base_url('transaksi/transaksi.php'));
    exit();
}

// Ambil data transaksi - HARUS SEBELUM include header.php
$sql = $koneksi->query("SELECT * FROM transaksi WHERE id_transaksi='$id'");
if (!$sql) {
    header('Location: ' . base_url('transaksi/transaksi.php'));
    exit();
}

$data = $sql->fetch_assoc();
if (!$data) {
    header('Location: ' . base_url('transaksi/transaksi.php'));
    exit();
}

include_once('../header.php');

// ID dan data sudah diambil di atas sebelum include header.php

$status = $data['status'];
$tgl = $data['tgl'];
$produk_value = isset($data['produk']) ? $data['produk'] : '';
$ket_value = isset($data['ket']) ? $data['ket'] : '';

// Jika produk belum diisi tapi keterangan berformat "KODE - KETERANGAN", pisahkan.
// Jangan pecah token PLN (angka/dash/spasi saja) agar data token tidak hilang.
$is_token_like = (bool) preg_match('/^[0-9\-\s]+$/', $ket_value) && strlen(preg_replace('/\D/', '', $ket_value)) >= 8;
if (empty($produk_value) && $ket_value !== '' && !$is_token_like) {
    if (preg_match('/^([A-Z0-9]+)\s*-\s*(.+)$/', $ket_value, $m)) {
        $produk_value = $m[1];
        $ket_value = $m[2];
    }
}

// Ambil data kategori produk (untuk grid kategori)
$all_kategori = [];
try {
    if (function_exists('getAllKategori')) {
        $all_kategori = @getAllKategori();
        if (!is_array($all_kategori)) {
            $all_kategori = [];
        }
    }
} catch (Exception $e) {
    $all_kategori = [];
}

// Format harga untuk ditampilkan di input (titik sebagai pemisah ribuan, sama seperti formatRupiah JS)
$harga_display = isset($data['harga']) ? number_format((float)$data['harga'], 0, ',', '.') : '0';
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
        .btn i, .btn i:before { color: #fff !important; }
        /* Kategori & Produk Grid Styles */
        /* Pemilih produk ala ZapUp */
        .zp-cat-tabs { display: flex; flex-wrap: wrap; gap: 8px; padding: 2px 0 4px; }
        .zp-cat-tab {
            display: flex; align-items: center; gap: 8px; flex: 0 0 auto;
            border: 1.5px solid #ead3dd !important; background: #fff !important; border-radius: 12px;
            padding: 7px 12px 7px 8px; cursor: pointer; transition: all .15s;
        }
        .zp-cat-tab:hover { border-color: #c9245a !important; }
        .zp-cat-tab.selected { border-color: #c9245a !important; background: #fff5f8 !important; box-shadow: 0 4px 12px rgba(201,36,90,.12); }
        .zp-cat-ico {
            width: 32px; height: 32px; border-radius: 9px; flex: 0 0 32px;
            display: inline-flex; align-items: center; justify-content: center; font-size: .85rem;
        }
        .zp-cat-ico i, .zp-cat-ico i:before { color: inherit !important; }
        .zp-cat-txt { display: flex; flex-direction: column; text-align: left; line-height: 1.15; }
        .zp-cat-name { font-size: .78rem; font-weight: 700; color: #1f2937 !important; white-space: nowrap; }
        .zp-cat-count { font-size: .65rem; color: #6b7280 !important; white-space: nowrap; }
        .zp-provider-pills { display: flex; flex-wrap: wrap; gap: 6px; padding-bottom: 2px; }
        .zp-provider-pill {
            flex: 0 0 auto; border: 1px solid #ead3dd !important; background: #fff !important; border-radius: 8px;
            padding: 5px 10px; font-size: .74rem !important; font-weight: 600; color: #4b5563 !important; cursor: pointer;
        }
        .zp-provider-pill.selected { border-color: #c9245a !important; color: #c9245a !important; background: #fff5f8 !important; }
        .zp-produk-list { border: 1px solid #f0e1e7; border-radius: 12px; overflow: hidden; }
        .zp-produk-row {
            display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: center;
            padding: 9px 12px; border-bottom: 1px solid #f6e8ee; cursor: pointer; transition: background .12s;
        }
        .zp-produk-row:last-child { border-bottom: 0; }
        .zp-produk-row:hover { background: #fff5f8; }
        .zp-produk-row.selected { background: #f0fff4; box-shadow: inset 3px 0 0 #28a745; }
        .zp-produk-row.is-off { background: #fafafa; opacity: .6; cursor: not-allowed; }
        .zp-produk-name { font-size: .8rem; font-weight: 600; color: #111827 !important; line-height: 1.25; }
        .zp-produk-sub { font-size: .67rem; color: #6b7280 !important; margin-top: 1px; }
        .zp-produk-code { font-family: monospace; font-weight: 700; color: #374151 !important; }
        .zp-produk-price { font-size: .82rem; font-weight: 700; color: #047857 !important; text-align: right; white-space: nowrap; }
        .zp-produk-note { font-size: .62rem; font-weight: 600; text-align: right; }
        .zp-produk-note.warn { color: #b45309 !important; }
        .zp-produk-note.off { color: #dc3545 !important; }
        </style>
    </head>
    <body>
        <div class="page-breadcrumb">
            <div class="row">
                <div class="col-7 align-self-center">
                    <h4 class="page-title text-truncate text-dark font-weight-medium mb-1">Transaksi</h4>
                    <div class="d-flex align-items-center">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb m-0 p-0">
                                <li class="breadcrumb-item"><a href="<?=base_url()?>" class="text-muted">Home</a></li>
                                <li class="breadcrumb-item text-muted active" aria-current="page">Edit Transaksi</li>
                            </ol>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="modern-card">
                        <div class="modern-card-header d-flex justify-content-between align-items-center">
                            <h4>
                                <i class="fa fa-edit"></i> Edit Transaksi
                            </h4>
                            <a href="<?=base_url('transaksi/transaksi.php')?>" class="btn btn-warning btn-modern text-white">
                                <i class="fa fa-arrow-left"></i> Kembali
                            </a>
                        </div>
                        <div class="modern-card-body">
                            <form action="" method="POST" id="formEditTransaksi">
                                <input type="hidden" name="id" value="<?=$data['id_transaksi']?>">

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
                                        <?php foreach ($all_kategori as $kategori): $meta = function_exists('zapup_kategori_meta') ? zapup_kategori_meta($kategori['kategori']) : ['icon' => 'fa-box', 'color' => '#6b7280', 'bg' => '#f3f4f6']; ?>
                                        <button type="button" class="zp-cat-tab kategori-card" data-kategori="<?=htmlspecialchars($kategori['kategori'])?>">
                                            <span class="zp-cat-ico" style="background:<?=$meta['bg']?>;color:<?=$meta['color']?> !important;"><i class="fa <?=$meta['icon']?>"></i></span>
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
                                            <input type="date" name="tgl" value="<?=$tgl;?>" class="form-control" required>
                                        </div>
                                        <div class="form-group mb-3">
                                            <label>ID Pelanggan</label>
                                            <div class="input-group idpel-input-group">
                                                <input type="hidden" name="id_pelanggan" id="id_pelanggan">
                                                <input type="text" name="idpel" id="idpel" class="form-control" readonly required value="<?=$data['idpel'] ?? '';?>">
                                                <div class="input-group-append">
                                                    <button type="button" class="btn btn-info" data-target="#modalItem" data-toggle="modal" aria-label="Cari pelanggan"><i class="fa fa-search"></i></button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group mb-3">
                                            <label>Nama Pelanggan</label>
                                            <input type="text" name="nama" id="nama" class="form-control" readonly required value="<?=$data['nama'] ?? '';?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label>Produk</label>
                                            <input type="text" name="produk" id="produk" class="form-control" readonly value="<?=htmlspecialchars($produk_value)?>">
                                        </div>
                                        <div class="form-group mb-3">
                                            <label>Harga (Rp)</label>
                                            <input type="text" name="harga" id="harga" class="form-control input-rupiah" value="<?=htmlspecialchars($harga_display)?>" required>
                                        </div>
                                        <div class="form-group mb-3">
                                            <label>Status</label>
                                            <select name="status" class="form-control">
                                                <option value="Lunas"<?php if ($status == 'Lunas') {echo " selected";} ?>>Lunas</option>
                                                <option value="Belum"<?php if ($status == 'Belum') {echo " selected";} ?>>Belum Bayar</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-group mb-3">
                                            <label for="ket" id="ketLabel">Keterangan</label>
                                            <input type="text" name="ket" id="ket" class="form-control" placeholder="" value="<?=htmlspecialchars($ket_value)?>">
                                            <small id="ketHelp" class="form-text text-muted d-none">Masukkan token/nomor PLN Pra Bayar.</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <button type="button" class="btn btn-secondary" onclick="resetForm()">Reset</button>
                                    <button type="submit" name="edit" class="btn btn-success">Simpan Perubahan</button>
                                </div>
                            </form>

                            <?php
                            // Tampilkan error jika ada (dari proses POST di atas)
                            if (isset($post_error_msg) && !empty($post_error_msg)) {
                            ?>
                            <script src="<?=base_url()?>/files/dist/js/sweetalert2.all.min.js"></script>
                            <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                setTimeout(function() {
                                    if (typeof Swal !== 'undefined') {
                                        Swal.fire({
                                            icon: 'error',
                                            title: 'Gagal!',
                                            text: <?=json_encode($post_error_msg, JSON_UNESCAPED_UNICODE)?>,
                                            confirmButtonColor: '#dc3545',
                                            confirmButtonText: 'OK'
                                        });
                                    } else {
                                        alert(<?=json_encode($post_error_msg, JSON_UNESCAPED_UNICODE)?>);
                                    }
                                }, 100);
                            });
                            </script>
                            <?php
                            }
                            ?>
                        </div>
                    </div>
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
                // Mode token: pertahankan nilai keterangan yang tersimpan
                $('#ket')
                    .attr('placeholder', 'Masukkan token PLN')
                    .attr('inputmode', 'numeric');
            } else {
                $('#ket')
                    .removeAttr('inputmode')
                    .attr('placeholder', '')
                    .val(kode ? kode + ' - ' + produk : '');
            }
        }

        function resetForm() {
            $('#formEditTransaksi')[0].reset();
            $('#produk-accordion-container').hide();
            $('.kategori-card').removeClass('selected');
            $('#ketLabel').text('Keterangan');
            $('#ketHelp').addClass('d-none');
            $('#ket').removeAttr('inputmode').attr('placeholder', '');
        }

        jQuery(function($) {
            const ZP_PAGE_SIZE = 40;
            const produkAccordionContainer = $('#produk-accordion-container');
            const produkAccordion = $('#produkAccordion');
            let currentProdukList = [];
            let currentKategori = '';
            let currentProvider = '';
            let showLimit = ZP_PAGE_SIZE;

            // Jika produk sudah terisi dan jenisnya PLN Pra Bayar, tampilkan mode Token
            // tetapi pertahankan nilai keterangan yang tersimpan (token) agar tidak hilang
            const produkTerisi = ($('#produk').val() || '').trim();
            if (produkTerisi && isPlnPrabayar(produkTerisi)) {
                $('#ketLabel').text('Token');
                $('#ketHelp').removeClass('d-none');
                $('#ket').attr('placeholder', 'Masukkan token PLN').attr('inputmode', 'numeric');
            }

            function escapeHtmlEdit(v) {
                return String(v === null || v === undefined ? '' : v)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }

            function populateProviderPills(list) {
                const map = {};
                list.forEach(function(p) {
                    const prov = String(p.provider || '').trim();
                    if (prov !== '') map[prov] = (map[prov] || 0) + 1;
                });
                const provs = Object.keys(map).sort();
                let html = '<button type="button" class="zp-provider-pill' + (currentProvider === '' ? ' selected' : '') + '" data-provider="">Semua</button>';
                provs.forEach(function(prov) {
                    html += '<button type="button" class="zp-provider-pill' + (currentProvider.toLowerCase() === prov.toLowerCase() ? ' selected' : '') + '" data-provider="' + escapeHtmlEdit(prov) + '">' + escapeHtmlEdit(prov) + ' (' + map[prov] + ')</button>';
                });
                $('#produkProviderPills').html(html);
            }

            function renderProdukList() {
                const q = ($('#produkSearch').val() || '').toLowerCase().trim();
                const prov = currentProvider.toLowerCase();
                const filtered = currentProdukList.filter(function(p) {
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
                filtered.slice(0, showLimit).forEach(function(p) {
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
                    if (kode) subParts.push('<span class="zp-produk-code">' + escapeHtmlEdit(kode) + '</span>');
                    if (provider) subParts.push(escapeHtmlEdit(provider));
                    if (sub) subParts.push(escapeHtmlEdit(sub));
                    html += `
                        <div class="produk-grid-item zp-produk-row${available === '0' ? ' is-off' : ''}"
                             data-kode="${escapeHtmlEdit(kode)}"
                             data-harga="${p.harga}"
                             data-produk="${escapeHtmlEdit(nama)}"
                             data-available="${available}">
                            <div class="d-flex align-items-start" style="gap:8px;">
                                <span class="zp-cat-ico" style="width:26px;height:26px;flex:0 0 26px;font-size:.7rem;background:${escapeHtmlEdit(p.icon_bg || '#f3f4f6')};color:${escapeHtmlEdit(p.icon_color || '#6b7280')} !important;"><i class="fa ${escapeHtmlEdit(p.icon || 'fa-box')}"></i></span>
                                <div>
                                    <div class="zp-produk-name">${escapeHtmlEdit(nama)}</div>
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
                    if (typeof Swal !== 'undefined') Swal.fire({icon:'warning', title:'Produk tidak tersedia', text:'Produk ini sedang gangguan / tidak tersedia.'});
                    return;
                }
                $('.produk-grid-item').removeClass('selected');
                $(this).addClass('selected');
                $('#harga').val(formatRupiah(String($(this).data('harga'))));
                $('#produk').val($(this).data('produk'));
                const produkTerpilih = $(this).data('produk') || '';
                const kodeTerpilih = $(this).data('kode') || '';
                if (isPlnPrabayar(produkTerpilih, kodeTerpilih)) {
                    // Mode token: label/placeholder diset, nilai keterangan (token) tetap dipertahankan
                    $('#ketLabel').text('Token');
                    $('#ketHelp').removeClass('d-none');
                    $('#ket').attr('placeholder', 'Masukkan token PLN').attr('inputmode', 'numeric');
                } else {
                    $('#ketLabel').text('Keterangan');
                    $('#ketHelp').addClass('d-none');
                    $('#ket').removeAttr('inputmode').attr('placeholder', '');
                    const curKet = ($('#ket').val() || '').trim();
                    // Ganti keterangan format lama "KODE - NAMA" saja; token/nilai bebas dipertahankan
                    if (curKet === '' || /^[A-Z0-9]+\s*-\s*.+$/i.test(curKet)) {
                        $('#ket').val(kodeTerpilih ? kodeTerpilih + ' - ' + produkTerpilih : '');
                    }
                }
            });

            // Muat kategori pertama otomatis supaya langsung bisa memilih produk
            const firstKategori = $('#zpKategoriTabs .kategori-card').first();
            if (firstKategori.length) firstKategori.trigger('click');

            $(document).on('input', '.input-rupiah', function() {
                var raw = $(this).val().replace(/[^0-9]/g, '');
                if (raw === '') { $(this).val(''); return; }
                $(this).val(parseInt(raw).toLocaleString('id-ID'));
            });

            $(document).on('submit', '#formEditTransaksi', function() {
                $(this).find('.input-rupiah').each(function() {
                    $(this).val(cleanRupiah($(this).val()));
                });
            });

            setTimeout(function() {
                const target = $('#formEditTransaksi');
                if (target.length) {
                    $('html, body').animate({ scrollTop: target.offset().top - 80 }, 500);
                }
            }, 300);
        });
        </script>
    </body>
</html>
<?php
include_once('modal_item.php');
include_once('../footer.php');
?>
