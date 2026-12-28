<?php
// One-off: link app articles to WordPress posts. Run with: ssh aqiqahon php < tools/migrate_wp_post_id.php
require '/home/sahaba89/sahabat_bumil_private/auth.php';
$db = sb_db();
$has = $db->query("SHOW COLUMNS FROM articles LIKE 'wp_post_id'")->num_rows;
if ($has) {
    exit("wp_post_id already exists\n");
}
$db->query('CREATE TABLE IF NOT EXISTS articles_bak_20261228 AS SELECT * FROM articles');
echo 'backup rows: ' . $db->query('SELECT COUNT(*) n FROM articles_bak_20261228')->fetch_assoc()['n'] . "\n";
$db->query('ALTER TABLE articles ADD COLUMN wp_post_id BIGINT UNSIGNED DEFAULT NULL AFTER legacy_id, ADD UNIQUE KEY uq_wp_post (wp_post_id)');
echo "added wp_post_id\n";
