<?php
$page_title = 'Saldo';
include_once('../header.php');
require_once '../libs/zapup_helper.php';
require_once '../libs/saldo_helper.php';

$zapup_balance = null;
$zapup_error = null;
$saldo_source = 'Lokal';
$total_saldo = get_total_saldo($koneksi);

if (function_exists('zapup_is_configured') && zapup_is_configured($koneksi)) {
    $bal = zapup_get_balance($koneksi);
    if ($bal['success'] && isset($bal['data']['balance'])) {
        $zapup_balance = (float)$bal['data']['balance'];
        $total_saldo = $zapup_balance;
        $saldo_source = 'ZapUp';
    } else {
        $zapup_error = $bal['error'] ?? 'Gagal mengambil saldo ZapUp';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
    </head>
    <body>
        <div class="page-breadcrumb">
            <div class="row">
                <div class="col-7 align-self-center">
                    <h4 class="page-title text-truncate text-dark font-weight-medium mb-1">Saldo</h4>
                    <div class="d-flex align-items-center">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb m-0 p-0">
                                <li class="breadcrumb-item"><a href="<?=base_url('home')?>" class="text-muted">Home</a></li>
                                <li class="breadcrumb-item text-muted active" aria-current="page">Saldo</li>
                            </ol>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
        <div class="container-fluid">
            <div class="row mb-3">
                <div class="col-md-6">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <h4><i class="fa fa-wallet"></i> Saldo ZapUp</h4>
                        </div>
                        <div class="modern-card-body">
                            <div style="font-size: 2rem; font-weight: 700; color: #0f766e;">
                                Rp <?=number_format((float)$total_saldo, 0, ',', '.')?>
                            </div>
                            <div class="text-muted mt-2">Sumber: <?=$saldo_source?></div>
                            <?php if ($zapup_error): ?>
                                <div class="alert alert-warning mt-3 mb-0">
                                    <i class="fa fa-exclamation-triangle"></i> <?=htmlspecialchars($zapup_error)?>
                                    <div class="small mt-1">Menampilkan saldo lokal sebagai fallback.</div>
                                </div>
                            <?php endif; ?>
                            <?php if (!zapup_is_configured($koneksi)): ?>
                                <div class="alert alert-info mt-3 mb-0">
                                    ZapUp belum dikonfigurasi. <a href="<?=base_url('admin/zapup_settings.php')?>">Atur di sini</a>.
                                </div>
                            <?php endif; ?>
                            <div class="mt-3">
                                <a href="<?=base_url('saldo/saldo.php')?>" class="btn btn-sm btn-primary"><i class="fa fa-sync"></i> Refresh</a>
                                <a href="<?=base_url('admin/zapup_settings.php')?>" class="btn btn-sm btn-outline-secondary"><i class="fa fa-cog"></i> Pengaturan ZapUp</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="modern-card">
                        <div class="modern-card-header">
                            <h4>
                                <i class="fa fa-history"></i> Riwayat Saldo Lokal (Legacy)
                            </h4>
                        </div>
                        <div class="modern-card-body">
                            <div class="alert alert-light border small">
                                Saldo utama sekarang diambil dari ZapUp. Riwayat lokal di bawah hanya data lama.
                            </div>
                            <div class="table-responsive">
                                <table id="zero_config" class="table modern-table no-wrap">
                                    <thead>
                                        <tr>
                                            <th style="width: 5px;">No</th>
                                            <th>Tanggal Deposit</th>
                                            <th>Jumlah Saldo</th>
                                            <th>Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $no = 1;
                                        $sql = $koneksi->query("SELECT * FROM tb_saldo WHERE CAST(saldo AS DECIMAL(15,2)) > 0 ORDER BY tgl DESC");
                                        while($sql && ($data = $sql->fetch_assoc())) {
                                        $tgl = $data['tgl'];
                                        ?>
                                        <tr>
                                            <td><?=$no++.'.'?></td>
                                            <td><?=date('d/m/Y', strtotime($tgl));?></td>
                                            <td>Rp. <?=number_format($data['saldo'], 0, ",", ".");?></td>
                                            <td><?=htmlspecialchars($data['keterangan'] ?? '', ENT_QUOTES, 'UTF-8');?></td>
                                        </tr>
                                        <?php
                                        }?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php include_once('../footer.php'); ?>
    </body>
</html>
