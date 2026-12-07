<?php
// config + kết nối csdl bằng pdo (k xài mysqli nữa)
date_default_timezone_set('Asia/Ho_Chi_Minh');

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'cafe_net_viet';

// true = hiện mã otp ngay trên mh vì đồ án chưa có sms gateway (tắt khi đưa lên thật)
if (!defined('OTP_DEMO_MODE')) define('OTP_DEMO_MODE', true);
// tk nhận ck của quán (để tạo mã vietqr)
if (!defined('QR_NGAN_HANG')) define('QR_NGAN_HANG', '970422');
if (!defined('QR_SO_TAI_KHOAN')) define('QR_SO_TAI_KHOAN', '0901234001');

try {
    $conn = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '+07:00'"
    ]);
} catch (PDOException $e) {
    // e3: k lộ chi tiết lỗi cho người dùng, chỉ ghi vào log php
    error_log('[cafe_net_viet] loi ket noi csdl: ' . $e->getMessage());
    http_response_code(503);
    if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Không thể kết nối hệ thống']);
    } else {
        echo '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><title>Lỗi hệ thống</title></head>'
           . '<body style="font-family:sans-serif;padding:40px"><h2>Không thể kết nối hệ thống</h2>'
           . '<p>Vui lòng thử lại sau. Nếu đang chạy XAMPP, hãy kiểm tra MySQL đã bật chưa.</p></body></html>';
    }
    exit;
}
