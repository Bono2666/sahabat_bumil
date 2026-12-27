<?php
// One-off: imports the Firestore "article" export (JSON on stdin) into the
// articles table. Re-running skips documents already imported (legacy_id).
declare(strict_types=1);
require '/home/sahaba89/sahabat_bumil_private/articles.php';

$db = sb_db();
$db->query(file_get_contents('/home/sahaba89/sahabat_bumil_private/articles_schema.sql'));

$data = json_decode(stream_get_contents(STDIN), true);
$docs = $data['documents'] ?? [];
$st = $db->prepare('INSERT IGNORE INTO articles (legacy_id, title, image, content, week, share, published, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)');
$new = 0;
foreach ($docs as $d) {
    $f = $d['fields'];
    $legacy = basename($d['name']);
    $title = (string) $f['title']['stringValue'];
    $image = (string) $f['image']['stringValue'];
    // Stored exactly as in Firestore so old articles look the same; the
    // sanitizer runs when an admin saves the article from the web form.
    $content = (string) $f['content']['stringValue'];
    $week = isset($f['week']['integerValue']) ? (int) $f['week']['integerValue'] : null;
    $share = (string) ($f['share']['stringValue'] ?? '');
    $created = date('Y-m-d H:i:s', strtotime($d['createTime']));
    $updated = date('Y-m-d H:i:s', strtotime($d['updateTime']));
    $st->bind_param('ssssisss', $legacy, $title, $image, $content, $week, $share, $created, $updated);
    $st->execute();
    $new += $st->affected_rows;
}
echo "docs: " . count($docs) . ", inserted: $new\n";
echo "table now: " . $db->query('SELECT COUNT(*) FROM articles')->fetch_row()[0] . "\n";
