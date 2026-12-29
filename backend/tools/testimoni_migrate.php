<?php
// One-off: lets the admin manage testimonials. Run on the server:
//   ssh aqiqahon php -- --dry-run < tools/testimoni_migrate.php
//   ssh aqiqahon php < tools/testimoni_migrate.php
// Copies the table to testimoni_bak_<date>, adds `active` (shown in the app)
// and widens name (30 → 60) and description (50 → 80).
declare(strict_types=1);
require getenv('HOME') . '/sahabat_bumil_private/testimoni.php';

$dry = in_array('--dry-run', $argv ?? [], true);
$db = sb_db();
$cols = array_column($db->query('SHOW COLUMNS FROM testimoni')->fetch_all(MYSQLI_ASSOC), 'Type', 'Field');
echo 'rows: ', $db->query('SELECT COUNT(*) n FROM testimoni')->fetch_assoc()['n'], "\n";
if (isset($cols['active'])) {
    echo "already migrated\n";
    exit;
}
$bak = 'testimoni_bak_' . date('Ymd');
$sql = [
    "CREATE TABLE `$bak` LIKE testimoni",
    "INSERT INTO `$bak` SELECT * FROM testimoni",
    'ALTER TABLE testimoni ADD active TINYINT(1) NOT NULL DEFAULT 1, MODIFY name VARCHAR(60) NOT NULL, MODIFY description VARCHAR(80) NOT NULL',
];
foreach ($sql as $q) {
    echo ($dry ? '[dry-run] ' : ''), $q, "\n";
    if (!$dry) {
        $db->query($q);
    }
}
if (!$dry) {
    echo "backup rows: ", $db->query("SELECT COUNT(*) n FROM `$bak`")->fetch_assoc()['n'], "\n";
}
