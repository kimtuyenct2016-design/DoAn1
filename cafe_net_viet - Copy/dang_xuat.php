<?php
// xử lý logout, chỉ nhận POST có csrf thui k cho truy cập trực tiếp
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    header('Location: index.php');
    exit;
}

if (isset($_SESSION['user'])) {
    ghi_lich_su('dang_xuat', 'Đăng xuất');
}

// kết thúc session + xóa dl tạm, rồi mở session mới để báo "đã logout"
$_SESSION = [];
session_destroy();
session_start();
session_regenerate_id(true);
flash('success', 'Bạn đã đăng xuất khỏi hệ thống.');

header('Location: dang_nhap.php');
exit;
