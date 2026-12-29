<?php
    // Credentials live outside public_html; request values are escaped by sb_sql().
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    $con = sb_legacy_db();
    
    // Only testimonials shown from the admin (testimoni.php).
    $rows = sb_select($con, "SELECT * FROM testimoni WHERE active = 1 ORDER BY time DESC", []);
    echo sb_rows_json($rows, ['id', 'name', 'description', 'time', 'message', 'image']);
?>
