<?php
include_once('../header.php');
include_once('../config/config.php');

$id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_SESSION['id_user'] ?? 0);
if ($id <= 0) {
    $id = (int) ($_SESSION['id_user'] ?? 0);
}

$user = null;
if ($id > 0) {
    $stmt = $koneksi->prepare("SELECT id_user, username, nama, email, foto, level, failed_attempts, locked_until FROM tb_user WHERE id_user = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$user) {
    echo '<div class="container-fluid"><div class="alert alert-danger mb-0">Data user tidak ditemukan.</div></div>';
    include_once('../footer.php');
    exit;
}

$level_label = $user['level'] === 'admin' ? 'Administrator' : 'User';
$is_locked = !empty($user['locked_until']) && strtotime($user['locked_until']) > time();
$status_label = $is_locked ? 'Terkunci' : 'Aktif';
$status_class = $is_locked ? 'danger' : 'success';

$foto = !empty($user['foto']) ? $user['foto'] : 'default.png';
$foto_path = __DIR__ . '/../files/assets/images/' . $foto;
if (!is_file($foto_path)) {
    $foto = 'default.png';
}
$initial = strtoupper(function_exists('mb_substr') ? mb_substr(trim($user['nama']), 0, 1, 'UTF-8') : substr(trim($user['nama']), 0, 1));
?>
<style>
    .profile-box {
        background: #ffffff;
        border: 1px solid #e7e7ea;
        border-radius: 14px;
        box-shadow: 0 10px 30px -28px rgba(15, 23, 42, 0.6);
        overflow: hidden;
        height: 100%;
    }
    .profile-box-head {
        padding: 14px 18px;
        border-bottom: 1px solid #efeff1;
        font-weight: 700;
        font-size: 0.85rem;
        color: #18181b !important;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .profile-box-head i { color: #047857; }
    .profile-box-body { padding: 16px 18px; }

    .profile-identity { text-align: center; padding: 6px 0 4px; }
    .profile-photo {
        width: 104px;
        height: 104px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid #d1fae5;
        box-shadow: 0 8px 20px -14px rgba(6, 95, 70, 0.7);
        background: #ffffff;
    }
    .profile-photo-fallback {
        width: 104px;
        height: 104px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 2.1rem;
        font-weight: 700;
        color: #047857 !important;
        background: #ecfdf5;
        border: 3px solid #d1fae5;
    }
    .profile-identity h5 {
        margin: 12px 0 4px;
        font-size: 1rem;
        font-weight: 700;
        color: #18181b !important;
    }
    .profile-identity .profile-username {
        font-size: 0.78rem;
        color: #71717a !important;
        margin: 0;
    }
    .profile-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 10px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.68rem;
        font-weight: 700;
    }
    .profile-chip--admin { background: #d1fae5; color: #047857 !important; }
    .profile-chip--user { background: #e0f2fe; color: #0369a1 !important; }
    .profile-chip--danger { background: #fee2e2; color: #b91c1c !important; }

    .profile-facts { margin-top: 16px; border-top: 1px solid #efeff1; padding-top: 8px; }
    .profile-fact {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 0;
        font-size: 0.78rem;
        border-bottom: 1px dashed #f1f1f3;
    }
    .profile-fact:last-child { border-bottom: 0; }
    .profile-fact-label { color: #71717a !important; }
    .profile-fact-value { color: #18181b !important; font-weight: 600; text-align: right; word-break: break-word; }

    .profile-detail-row {
        display: flex;
        gap: 12px;
        padding: 10px 0;
        border-bottom: 1px dashed #f1f1f3;
    }
    .profile-detail-row:last-child { border-bottom: 0; }
    .profile-detail-ico {
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #ecfdf5;
        color: #047857;
        font-size: 0.82rem;
    }
    .profile-detail-label {
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: #71717a !important;
        margin: 0 0 2px;
    }
    .profile-detail-value {
        font-size: 0.85rem;
        font-weight: 600;
        color: #18181b !important;
        margin: 0;
        word-break: break-word;
    }
</style>
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <div>
            <h4 class="page-title mb-1">Profil User</h4>
            <p class="text-muted mb-0" style="font-size: .78rem;">Informasi akun pengguna</p>
        </div>
        <a href="<?=base_url('user/user.php')?>" class="btn btn-light btn-sm mt-2 mt-sm-0">
            <i class="fa fa-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-3">
            <div class="profile-box">
                <div class="profile-box-head">
                    <span><i class="fa fa-id-card"></i> Identitas</span>
                </div>
                <div class="profile-box-body">
                    <div class="profile-identity">
                        <?php if ($foto !== 'default.png'): ?>
                            <img src="<?=base_url()?>/files/assets/images/<?=htmlspecialchars($foto, ENT_QUOTES, 'UTF-8')?>" alt="Foto <?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?>" class="profile-photo">
                        <?php else: ?>
                            <div class="profile-photo-fallback"><?=htmlspecialchars($initial, ENT_QUOTES, 'UTF-8')?></div>
                        <?php endif; ?>
                        <h5><?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?></h5>
                        <p class="profile-username">@<?=htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8')?></p>
                        <span class="profile-chip profile-chip--<?=$user['level'] === 'admin' ? 'admin' : 'user'?>">
                            <i class="fa fa-<?=$user['level'] === 'admin' ? 'shield-alt' : 'user'?>"></i> <?=htmlspecialchars($level_label, ENT_QUOTES, 'UTF-8')?>
                        </span>
                        <?php if ($is_locked): ?>
                            <span class="profile-chip profile-chip--danger"><i class="fa fa-lock"></i> <?=htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8')?></span>
                        <?php endif; ?>
                    </div>

                    <div class="profile-facts">
                        <div class="profile-fact">
                            <span class="profile-fact-label">ID User</span>
                            <span class="profile-fact-value">#<?=(int) $user['id_user']?></span>
                        </div>
                        <div class="profile-fact">
                            <span class="profile-fact-label">Status</span>
                            <span class="profile-fact-value"><?=htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8')?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="profile-box mb-3">
                <div class="profile-box-head">
                    <span><i class="fa fa-user"></i> Informasi Akun</span>
                </div>
                <div class="profile-box-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-user"></i></span>
                                <div>
                                    <p class="profile-detail-label">Nama Lengkap</p>
                                    <p class="profile-detail-value"><?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-at"></i></span>
                                <div>
                                    <p class="profile-detail-label">Username</p>
                                    <p class="profile-detail-value"><?=htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-envelope"></i></span>
                                <div>
                                    <p class="profile-detail-label">Email</p>
                                    <p class="profile-detail-value"><?=htmlspecialchars($user['email'] !== '' ? $user['email'] : '-', ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-shield-alt"></i></span>
                                <div>
                                    <p class="profile-detail-label">Level Akses</p>
                                    <p class="profile-detail-value"><?=htmlspecialchars($level_label, ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-lock"></i></span>
                                <div>
                                    <p class="profile-detail-label">Status Akun</p>
                                    <p class="profile-detail-value"><?=htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-detail-row">
                                <span class="profile-detail-ico"><i class="fa fa-key"></i></span>
                                <div>
                                    <p class="profile-detail-label">Password</p>
                                    <p class="profile-detail-value">••••••</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include_once('../footer.php'); ?>
