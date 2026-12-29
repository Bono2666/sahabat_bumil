<?php
    // Credentials live outside public_html; request values are escaped by sb_sql().
    // Only products shown in the admin and still on the website (products.php).
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    $con = sb_legacy_db();
    $phone = sb_phone_in('phone');
    
    $rows = sb_select($con, "SELECT products.*, q_fav.id AS fav, packages.name AS prods_package FROM products LEFT JOIN (SELECT * FROM fav_prods WHERE phone = ?) AS q_fav ON products.id = q_fav.prod_id INNER JOIN packages ON category = packages.id WHERE products.active = 1 AND products.on_site = 1 AND packages.active = 1 ORDER BY total_order DESC, packages.sort, products.sort LIMIT 4", [$phone]);
    echo sb_rows_json($rows, ['id', 'name', 'image', 'price', 'promo', 'prods_package', 'description', 'fav']);
?>
