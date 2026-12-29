<?php
    // Hero at the top of the app's Aqiqah page: the website's home-page hero
    // (photos and heading), copied by the admin's "Sinkronkan dari website".
    // {"images": [url...], "title": "line 1\nline 2"}; empty when not synced yet.
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    header('Content-Type: application/json; charset=utf-8');
    $con = sb_legacy_db();
    $rows = [];
    try {
        $rows = sb_select($con, "SELECT value FROM sb_settings WHERE name = 'hero'", []);
    } catch (Throwable $t) {
    }
    $hero = $rows ? json_decode((string) $rows[0]['value'], true) : null;
    echo json_encode([
        'images' => array_values($hero['images'] ?? []),
        'title' => (string) ($hero['title'] ?? ''),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
