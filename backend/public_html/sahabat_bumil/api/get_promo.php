<?php
    // "Promo hari ini" on the app's Aqiqah page: three random promo packages
    // from aqiqahon (private/promo.php), different on every request. Falls back
    // to the old hand-made `promo` table when aqiqahon can't be read.
    // [{"id","title","description","price","label","image","package","product"}]
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/legacy.php';
    require_once dirname(__DIR__, 3) . '/sahabat_bumil_private/promo.php';
    header('Cache-Control: no-store');
    $con = sb_legacy_db();

    $cards = sb_promo_from_aqiqahon($con);
    if ($cards !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $rows = sb_select($con, "SELECT * FROM promo ORDER BY id", []);
    echo sb_rows_json($rows, ['id', 'title', 'description', 'price', 'label', 'image', 'package', 'product']);
?>
