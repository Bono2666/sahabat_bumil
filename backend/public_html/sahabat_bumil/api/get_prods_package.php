<?php
    // Credentials live outside public_html; request values are escaped by sb_sql().
    // Only products shown in the admin and still on the website (products.php).
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    $con = sb_legacy_db();
    $id = sb_in('id');
    $phone = sb_phone_in('phone');
    
    $rows = sb_select($con, "SELECT q_prods.*, q_fav.id AS fav FROM (SELECT products.*, packages.name AS prods_package, sub_title FROM products INNER JOIN packages ON category = packages.id WHERE category = ? AND products.active = 1 AND products.on_site = 1 AND packages.active = 1) AS q_prods LEFT JOIN (SELECT * FROM fav_prods WHERE phone = ?) AS q_fav ON q_prods.id = q_fav.prod_id ORDER BY q_prods.sort, q_prods.id", [$id, $phone]);
    echo sb_rows_json($rows, ['id', 'name', 'image', 'price', 'promo', 'prods_package', 'description', 'sub_title', 'fav']);
?>
