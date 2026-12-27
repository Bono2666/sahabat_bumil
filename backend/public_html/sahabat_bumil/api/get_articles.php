<?php
// Published articles for the app, newest first.
//   GET          -> [{"id","title","image","content","week","share","updated_at"}, ...]
//   GET ?id=12   -> the same list holding only that article (empty if unpublished/missing).
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/auth.php';

$db = sb_db();
$sql = 'SELECT id, title, image, content, week, share, updated_at FROM articles WHERE published = 1';
if (isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $st = $db->prepare($sql . ' AND id = ?');
    $st->bind_param('i', $id);
} else {
    $st = $db->prepare($sql . ' ORDER BY created_at DESC, id DESC');
}
$st->execute();
$rows = [];
foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $rows[] = [
        'id' => (string) $r['id'],
        'title' => (string) $r['title'],
        'image' => (string) $r['image'],
        'content' => (string) $r['content'],
        'week' => $r['week'] === null ? null : (int) $r['week'],
        'share' => (string) $r['share'],
        'updated_at' => (string) $r['updated_at'],
    ];
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
// Short cache so new articles show up within minutes.
header('Cache-Control: public, max-age=300');
echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
