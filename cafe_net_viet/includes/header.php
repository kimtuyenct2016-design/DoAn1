<?php
// header dùng chung cho các trang trong hệ thống
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/timer.php';

check_login();
timer_sao_luu_tu_dong($conn);
$cur_user = get_current_user_info();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo esc(csrf_token()); ?>">
    <title><?php echo isset($page_title) ? esc($page_title) . ' - ' : ''; ?>Cà phê Nét Việt</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/bo_sung.css">
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>
    <div class="main-wrapper">
        <div class="top-bar">
            <div>
                <h1><?php echo isset($page_title) ? esc($page_title) : 'Hệ thống quản lý'; ?></h1>
                <?php if (isset($page_subtitle)): ?>
                    <div class="sub-text"><?php echo esc($page_subtitle); ?></div>
                <?php endif; ?>
            </div>
            <?php if (isset($top_bar_extra)): ?>
                <div><?php echo $top_bar_extra; /* html do server tu dung, da escape tung phan */ ?></div>
            <?php endif; ?>
        </div>
        <div class="content-body">
            <?php echo flash_render(); ?>
