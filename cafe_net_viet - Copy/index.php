<?php
// điều hướng theo vai trò sau khi login
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_login();
header('Location: ' . trang_chu_theo_vai_tro($_SESSION['user']['vai_tro']));
exit;
