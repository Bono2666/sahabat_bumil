<?php
    // Credentials live outside public_html; request values are escaped by sb_sql().
    // Only products shown in the admin and still on the website (products.php).
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    $con = sb_legacy_db();
    
    $rows = sb_select($con, "SELECT products.* FROM products INNER JOIN packages ON category = packages.id WHERE products.active = 1 AND products.on_site = 1 AND packages.active = 1 ORDER BY packages.sort, products.sort, products.id", []);
    echo sb_rows_json($rows, ['id', 'name', 'description', 'price', 'promo', 'category', 'image', 'total_order', 'link']);
?>
