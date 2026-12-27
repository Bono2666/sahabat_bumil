<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/sahabat_bumil_private/articles.php';

sb_admin_session();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    sb_csrf_check();
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}
header('Location: login.php');
