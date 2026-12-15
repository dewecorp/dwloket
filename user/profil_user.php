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
$initials = strtoupper(function_exists('mb_substr') ? mb_substr(trim($user['nama']), 0, 1, 'UTF-8') : substr(trim($user['nama']), 0, 1));

function profile_scalar($koneksi, $sql)
{
    $q = $koneksi->query($sql);
    if (!$q) {
        return 0;
    }
    $row = $q->fetch_row();
    return $row ? (int) $row[0] : 0;
}

$total_transaksi = profile_scalar($koneksi, "SELECT COUNT(*) FROM transaksi");
$total_pelanggan = profile_scalar($koneksi, "SELECT COUNT(*) FROM pelanggan");
$total_jenis = profile_scalar($koneksi, "SELECT COUNT(*) FROM tb_jenisbayar");

$total_aktivitas = 0;
$aktivitas_terakhir = [];
$stmt = $koneksi->prepare("SELECT COUNT(*) FROM admin_activity_logs WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->bind_result($total_aktivitas);
    $stmt->fetch();
    $stmt->close();
}

$stmt = $koneksi->prepare("SELECT action, module, description, created_at FROM admin_activity_logs WHERE user_id = ? ORDER BY created_at DESC, id_log DESC LIMIT 6");
if ($stmt) {
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $aktivitas_terakhir[] = $row;
    }
    $stmt->close();
}

function profile_time($value)
{
    if (empty($value)) {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : '-';
}
?>
<style>
    .profile-hero {
        position: relative;
        overflow: hidden;
        border-radius: 18px;
        background: linear-gradient(135deg, #065f46 0%, #047857 55%, #0d9488 100%);
        color: #ffffff;
        padding: 26px 24px;
        box-shadow: 0 18px 40px -28px rgba(6, 95, 70, 0.9);
    }
    .profile-hero::after {
        content: '';
        position: absolute;
        right: -60px;
        top: -70px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.10);
    }
    .profile-hero h3,
    .profile-hero p,
    .profile-hero span,
    .profile-hero small,
    .profile-hero i {
        color: #ffffff !important;
    }
    .profile-avatar-wrap {
        position: relative;
        width: 96px;
        height: 96px;
        margin-bottom: 14px;
    }
    .profile-avatar {
        width: 96px;
        height: 96px;
        border-radius: 50%;
        object-fit: cover;
        border: 3px solid rgba(255, 255, 255, 0.85);
        box-shadow: 0 10px 24px -14px rgba(0, 0, 0, 0.8);
        background: #ffffff;
    }
    .profile-avatar-fallback {
        width: 96px;
        height: 96px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        font-weight: 700;
        background: rgba(255, 255, 255, 0.18);
        border: 3px solid rgba(255, 255, 255, 0.85);
    }
    .profile-role {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 8px;
        padding: 4px 12px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.18);
        border: 1px solid rgba(255, 255, 255, 0.28);
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.02em;
    }
    .profile-meta {
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid rgba(255, 255, 255, 0.22);
    }
    .profile-meta-row {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 0.8rem;
        padding: 5px 0;
    }
    .profile-meta-row i {
        width: 16px;
        text-align: center;
        opacity: 0.9;
    }
    .profile-stat {
        position: relative;
        overflow: hidden;
        border-radius: 16px;
        padding: 18px;
        color: #ffffff;
        min-height: 118px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        box-shadow: 0 14px 30px -24px rgba(15, 23, 42, 0.75);
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .profile-stat:hover {
        transform: translateY(-2px);
        box-shadow: 0 20px 34px -22px rgba(15, 23, 42, 0.8);
    }
    .profile-stat::after {
        content: '';
        position: absolute;
        right: -24px;
        bottom: -30px;
        width: 110px;
        height: 110px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.12);
    }
    .profile-stat .profile-stat-label,
    .profile-stat .profile-stat-value,
    .profile-stat .profile-stat-sub,
    .profile-stat i {
        color: #ffffff !important;
        position: relative;
        z-index: 1;
    }
    .profile-stat-label {
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        opacity: 0.92;
    }
    .profile-stat-value {
        font-size: 1.6rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        line-height: 1.2;
        margin: 6px 0 2px;
    }
    .profile-stat-sub {
        font-size: 0.7rem;
        opacity: 0.85;
    }
    .profile-stat-icon {
        position: absolute;
        top: 16px;
        right: 16px;
        width: 36px;
        height: 36px;
        border-radius: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.18);
        font-size: 1rem;
    }
    .profile-stat--emerald { background: linear-gradient(135deg, #059669 0%, #047857 100%); }
    .profile-stat--sky     { background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%); }
    .profile-stat--amber   { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
    .profile-stat--violet  { background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%); }

    .profile-panel {
        border-radius: 16px;
        border: 1px solid #e7e7ea;
        background: #ffffff;
        box-shadow: 0 10px 30px -26px rgba(15, 23, 42, 0.6);
        overflow: hidden;
    }
    .profile-panel-head {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 15px 18px;
        border-bottom: 1px solid #efeff1;
        font-weight: 700;
        font-size: 0.86rem;
        color: #18181b;
    }
    .profile-panel-head i {
        color: #047857;
    }
    .profile-panel-body {
        padding: 6px 18px 14px;
    }
    .profile-info-row {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px dashed #efeff1;
    }
    .profile-info-row:last-child {
        border-bottom: 0;
    }
    .profile-info-ico {
        width: 32px;
        height: 32px;
        flex: 0 0 32px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #ecfdf5;
        color: #047857;
        font-size: 0.82rem;
    }
    .profile-info-label {
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: #71717a !important;
        margin: 0 0 2px;
    }
    .profile-info-value {
        font-size: 0.85rem;
        font-weight: 600;
        color: #18181b !important;
        margin: 0;
        word-break: break-word;
    }
    .profile-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.68rem;
        font-weight: 700;
    }
    .profile-badge--success { background: #d1fae5; color: #047857 !important; }
    .profile-badge--danger  { background: #fee2e2; color: #b91c1c !important; }
    .profile-badge--info    { background: #e0f2fe; color: #0369a1 !important; }

    .profile-activity-item {
        display: flex;
        gap: 12px;
        padding: 11px 0;
        border-bottom: 1px dashed #efeff1;
    }
    .profile-activity-item:last-child { border-bottom: 0; }
    .profile-activity-ico {
        width: 32px;
        height: 32px;
        flex: 0 0 32px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #f0fdfa;
        color: #0f766e;
        font-size: 0.8rem;
    }
    .profile-activity-title {
        font-size: 0.8rem;
        font-weight: 600;
        color: #18181b !important;
        margin: 0 0 2px;
        line-height: 1.35;
    }
    .profile-activity-meta {
        font-size: 0.68rem;
        color: #71717a !important;
        margin: 0;
    }
    .profile-empty {
        padding: 22px 8px;
        text-align: center;
        color: #71717a !important;
        font-size: 0.78rem;
    }
    @media (max-width: 575.98px) {
        .profile-hero { padding: 22px 18px; }
        .profile-stat { min-height: 104px; padding: 15px; }
        .profile-stat-value { font-size: 1.35rem; }
    }
</style>
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <div>
            <h4 class="page-title mb-1">Profil User</h4>
            <p class="text-muted mb-0" style="font-size: .78rem;">Informasi akun dan ringkasan aktivitas pengguna</p>
        </div>
        <a href="<?=base_url('user/user.php')?>" class="btn btn-light btn-sm mt-2 mt-sm-0">
            <i class="fa fa-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-3">
            <div class="profile-hero h-100">
                <div class="profile-avatar-wrap">
                    <?php if ($foto !== 'default.png'): ?>
                        <img src="<?=base_url()?>/files/assets/images/<?=htmlspecialchars($foto, ENT_QUOTES, 'UTF-8')?>" alt="Foto <?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?>" class="profile-avatar">
                    <?php else: ?>
                        <div class="profile-avatar-fallback"><?=htmlspecialchars($initials, ENT_QUOTES, 'UTF-8')?></div>
                    <?php endif; ?>
                </div>
                <h3 class="h5 mb-1"><?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?></h3>
                <div class="profile-role">
                    <i class="fa fa-<?=$user['level'] === 'admin' ? 'shield-alt' : 'user'?>"></i> <?=htmlspecialchars($level_label, ENT_QUOTES, 'UTF-8')?>
                </div>

                <div class="profile-meta">
                    <div class="profile-meta-row">
                        <i class="fa fa-at"></i>
                        <span><?=htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8')?></span>
                    </div>
                    <div class="profile-meta-row">
                        <i class="fa fa-envelope"></i>
                        <span><?=htmlspecialchars($user['email'] !== '' ? $user['email'] : 'Email belum diisi', ENT_QUOTES, 'UTF-8')?></span>
                    </div>
                    <div class="profile-meta-row">
                        <i class="fa fa-hashtag"></i>
                        <span>ID User: <?=(int) $user['id_user']?></span>
                    </div>
                    <div class="profile-meta-row">
                        <i class="fa fa-circle"></i>
                        <span>Status: <?=htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8')?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="row">
                <div class="col-6 col-md-3 mb-3">
                    <div class="profile-stat profile-stat--emerald h-100">
                        <span class="profile-stat-icon"><i class="fa fa-list-alt"></i></span>
                        <div>
                            <div class="profile-stat-label">Total Transaksi</div>
                            <div class="profile-stat-value"><?=number_format($total_transaksi, 0, ',', '.')?></div>
                            <div class="profile-stat-sub">Seluruh transaksi</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-3">
                    <div class="profile-stat profile-stat--sky h-100">
                        <span class="profile-stat-icon"><i class="fa fa-users"></i></span>
                        <div>
                            <div class="profile-stat-label">Pelanggan</div>
                            <div class="profile-stat-value"><?=number_format($total_pelanggan, 0, ',', '.')?></div>
                            <div class="profile-stat-sub">Data pelanggan</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-3">
                    <div class="profile-stat profile-stat--amber h-100">
                        <span class="profile-stat-icon"><i class="fa fa-tags"></i></span>
                        <div>
                            <div class="profile-stat-label">Jenis Layanan</div>
                            <div class="profile-stat-value"><?=number_format($total_jenis, 0, ',', '.')?></div>
                            <div class="profile-stat-sub">Kategori pembayaran</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3 mb-3">
                    <div class="profile-stat profile-stat--violet h-100">
                        <span class="profile-stat-icon"><i class="fa fa-history"></i></span>
                        <div>
                            <div class="profile-stat-label">Aktivitas Saya</div>
                            <div class="profile-stat-value"><?=number_format((int) $total_aktivitas, 0, ',', '.')?></div>
                            <div class="profile-stat-sub">Tercatat di sistem</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="profile-panel h-100">
                        <div class="profile-panel-head">
                            <i class="fa fa-id-card"></i> Informasi Akun
                        </div>
                        <div class="profile-panel-body">
                            <div class="profile-info-row">
                                <span class="profile-info-ico"><i class="fa fa-user"></i></span>
                                <div>
                                    <p class="profile-info-label">Nama Lengkap</p>
                                    <p class="profile-info-value"><?=htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-info-row">
                                <span class="profile-info-ico"><i class="fa fa-at"></i></span>
                                <div>
                                    <p class="profile-info-label">Username</p>
                                    <p class="profile-info-value"><?=htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-info-row">
                                <span class="profile-info-ico"><i class="fa fa-envelope"></i></span>
                                <div>
                                    <p class="profile-info-label">Email</p>
                                    <p class="profile-info-value"><?=htmlspecialchars($user['email'] !== '' ? $user['email'] : '-', ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-info-row">
                                <span class="profile-info-ico"><i class="fa fa-shield-alt"></i></span>
                                <div>
                                    <p class="profile-info-label">Level Akses</p>
                                    <p class="profile-info-value"><?=htmlspecialchars($level_label, ENT_QUOTES, 'UTF-8')?></p>
                                </div>
                            </div>
                            <div class="profile-info-row">
                                <span class="profile-info-ico"><i class="fa fa-lock"></i></span>
                                <div>
                                    <p class="profile-info-label">Status Akun</p>
                                    <p class="profile-info-value">
                                        <span class="profile-badge profile-badge--<?=htmlspecialchars($status_class, ENT_QUOTES, 'UTF-8')?>">
                                            <i class="fa fa-<?=$is_locked ? 'lock' : 'check-circle'?>"></i> <?=htmlspecialchars($status_label, ENT_QUOTES, 'UTF-8')?>
                                        </span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="profile-panel h-100">
                        <div class="profile-panel-head">
                            <i class="fa fa-clock"></i> Aktivitas Terakhir
                        </div>
                        <div class="profile-panel-body">
                            <?php if (!empty($aktivitas_terakhir)): ?>
                                <?php foreach ($aktivitas_terakhir as $log): ?>
                                    <div class="profile-activity-item">
                                        <span class="profile-activity-ico"><i class="fa fa-<?=htmlspecialchars($log['action'] === 'login' ? 'sign-in-alt' : ($log['action'] === 'logout' ? 'sign-out-alt' : 'circle'), ENT_QUOTES, 'UTF-8')?>"></i></span>
                                        <div>
                                            <p class="profile-activity-title"><?=htmlspecialchars(ucfirst($log['action']) . ' Â- ' . ucfirst($log['module']), ENT_QUOTES, 'UTF-8')?></p>
                                            <p class="profile-activity-meta"><?=htmlspecialchars(profile_time($log['created_at']), ENT_QUOTES, 'UTF-8')?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="profile-empty">
                                    <i class="fa fa-inbox d-block mb-2" style="font-size:1.4rem;"></i>
                                    Belum ada aktivitas tercatat untuk user ini.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include_once('../footer.php'); ?>
