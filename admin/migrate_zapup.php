<?php
require_once '../config/config.php';
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header("Location: " . base_url('auth/login.php'));
    exit();
}

mysqli_report(MYSQLI_REPORT_OFF);
$logs = [];

function col_exists_m($c,$table,$col){
  $table = $c->real_escape_string($table);
  $col = $c->real_escape_string($col);
  $r = $c->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
  return $r && $r->num_rows > 0;
}
function idx_exists_m($c,$table,$idx){
  $table = $c->real_escape_string($table);
  $idx = $c->real_escape_string($idx);
  $r = $c->query("SHOW INDEX FROM `$table` WHERE Key_name='$idx'");
  return $r && $r->num_rows > 0;
}

$queries = [
"CREATE TABLE IF NOT EXISTS tb_settings (
  id INT NOT NULL AUTO_INCREMENT,
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_setting_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"ALTER TABLE transaksi MODIFY id_bayar INT NULL DEFAULT NULL",
];
foreach($queries as $q){
  $ok = $koneksi->query($q);
  $logs[] = ($ok?"OK":"ERR") . " :: " . substr($q,0,90) . ($ok?"":" :: ".$koneksi->error);
}

$cols = [
  'produk_kode' => "ALTER TABLE transaksi ADD COLUMN produk_kode VARCHAR(100) NULL AFTER produk",
  'zapup_ref_id' => "ALTER TABLE transaksi ADD COLUMN zapup_ref_id VARCHAR(64) NULL AFTER ket",
  'zapup_order_no' => "ALTER TABLE transaksi ADD COLUMN zapup_order_no VARCHAR(100) NULL AFTER zapup_ref_id",
  'zapup_status' => "ALTER TABLE transaksi ADD COLUMN zapup_status VARCHAR(30) NULL AFTER zapup_order_no",
  'zapup_sn' => "ALTER TABLE transaksi ADD COLUMN zapup_sn TEXT NULL AFTER zapup_status",
  'zapup_price' => "ALTER TABLE transaksi ADD COLUMN zapup_price DECIMAL(15,2) NULL AFTER zapup_sn",
  'harga_modal' => "ALTER TABLE transaksi ADD COLUMN harga_modal DECIMAL(15,2) NULL AFTER zapup_price",
];
foreach($cols as $col=>$q){
  if(col_exists_m($koneksi,'transaksi',$col)){ $logs[] = "SKIP col $col"; continue; }
  $ok=$koneksi->query($q);
  $logs[] = ($ok?"OK":"ERR")." :: $col" . ($ok?"":" :: ".$koneksi->error);
}

if(!idx_exists_m($koneksi,'transaksi','idx_zapup_ref_id')){
  $ok=$koneksi->query("ALTER TABLE transaksi ADD INDEX idx_zapup_ref_id (zapup_ref_id)");
  $logs[] = ($ok?"OK":"ERR")." :: idx_zapup_ref_id" . ($ok?"":" :: ".$koneksi->error);
} else { $logs[] = "SKIP idx idx_zapup_ref_id"; }

$keys = ['zapup_base_url','zapup_api_key','zapup_callback_secret'];
foreach($keys as $k){
  $stmt=$koneksi->prepare("INSERT IGNORE INTO tb_settings (setting_key, setting_value) VALUES (?, '')");
  if ($stmt) { $stmt->bind_param('s',$k); $stmt->execute(); $stmt->close(); $logs[] = "seed $k"; }
}

$page_title = 'Migrasi ZapUp';
include_once('../header.php');
?>
<div class="container-fluid">
  <div class="card"><div class="card-body">
    <h4>Migrasi DB ZapUp</h4>
    <p class="text-muted">Jalankan sekali di hosting setelah upload file.</p>
    <pre style="background:#f8f9fa;padding:12px;border:1px solid #ddd;"><?php echo htmlspecialchars(implode("\n", $logs)); ?></pre>
    <a href="<?=base_url('admin/zapup_settings.php')?>" class="btn btn-primary">Ke Pengaturan ZapUp</a>
  </div></div>
</div>
<?php include_once('../footer.php'); ?>
