<?php
    // Credentials live outside public_html; request values are escaped by sb_sql().
    // Only products shown in the admin and still on the website (products.php).
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    $con = sb_legacy_db();
    
    $rows = sb_select($con, "SELECT * FROM packages WHERE active = 1 ORDER BY sort, id", []);
    echo sb_rows_json($rows, ['id', 'name', 'sub_title', 'image', 'recomended']);
?>
