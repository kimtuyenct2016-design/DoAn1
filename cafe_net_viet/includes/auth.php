<?php
// phiên đn, pq, csrf, flash, nk hđ - các trang đều xài chung file này
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// ---------- tiện ích nhỏ ----------
function esc($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function so_tien($n) {
    return number_format((float)$n, 0, ',', '.') . 'đ';
}

function client_ip() {
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}

function hop_le_sdt($s) {
    return (bool)preg_match('/^0\d{9,10}$/', $s);
}

// e2: mk mới phải từ 6 ký tự trở lên
function hop_le_mat_khau($s) {
    return strlen($s) >= 6 && strlen($s) <= 64;
}

function vai_tro_ten($vt) {
    $map = ['quan_ly' => 'Quản lý', 'thu_ngan' => 'Thu ngân', 'pha_che' => 'Pha chế'];
    return $map[$vt] ?? 'Nhân viên';
}

function trang_chu_theo_vai_tro($vt) {
    if ($vt === 'quan_ly') return 'bao_cao.php';
    if ($vt === 'thu_ngan') return 'tao_don.php';
    if ($vt === 'pha_che') return 'pha_che.php';
    return 'dang_nhap.php';
}

// tên hiển thị của từng hành động trong nk hđ
function ten_hanh_dong($k) {
    $map = [
        'dang_nhap' => 'Đăng nhập', 'dang_xuat' => 'Đăng xuất', 'dang_nhap_that_bai' => 'Đăng nhập thất bại',
        'dang_nhap_bi_khoa' => 'Đăng nhập (tài khoản khóa)', 'doi_mat_khau' => 'Đổi mật khẩu',
        'quen_mk_yeu_cau' => 'Yêu cầu mã xác nhận', 'quen_mk_that_bai' => 'Khôi phục thất bại',
        'quen_mat_khau' => 'Khôi phục mật khẩu', 'cap_nhat_thong_tin' => 'Cập nhật thông tin',
        'them_nhan_vien' => 'Thêm nhân viên', 'sua_nhan_vien' => 'Sửa nhân viên', 'xoa_nhan_vien' => 'Xóa nhân viên',
        'khoa_tai_khoan' => 'Khóa tài khoản', 'mo_khoa_tai_khoan' => 'Mở khóa tài khoản',
        'tao_don' => 'Tạo đơn hàng', 'huy_don' => 'Hủy đơn hàng', 'thanh_toan' => 'Thanh toán',
        'tach_hoa_don' => 'Tách hóa đơn', 'sao_luu_thu_cong' => 'Sao lưu thủ công',
        'sao_luu_tu_dong' => 'Sao lưu tự động'
    ];
    return $map[$k] ?? $k;
}

// ---------- flash (hiện 1 lần sau redirect) ----------
function flash($type, $msg) {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flash_render() {
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $cls = ($f['type'] === 'success') ? 'alert-success' : 'alert-danger';
        $html .= '<div class="alert ' . $cls . '">' . esc($f['msg']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

// ---------- csrf ----------
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . esc(csrf_token()) . '">';
}

function csrf_valid() {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && $t !== '' && hash_equals($_SESSION['csrf'] ?? '', $t);
}

// dùng cho form thường: sai token thì quay lại chính trang đó
function csrf_check() {
    if (!csrf_valid()) {
        flash('error', 'Phiên làm việc không hợp lệ, vui lòng thử lại.');
        header('Location: ' . basename($_SERVER['PHP_SELF']));
        exit;
    }
}

// ---------- json cho api ----------
function json_out($code, $message, $extra = []) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['status' => $code < 300 ? 'success' : 'error', 'message' => $message], $extra));
    exit;
}

// ---------- nk hđ (nfr bm: lưu lịch sử thao tác để truy vết) ----------
function ghi_lich_su($hanh_dong, $noi_dung = '', $id_nv = null, $ten_dn = '') {
    global $conn;
    if ($id_nv === null && isset($_SESSION['user'])) {
        $id_nv = $_SESSION['user']['id'];
        $ten_dn = $_SESSION['user']['ten_dang_nhap'];
    }
    try {
        $st = $conn->prepare("INSERT INTO lich_su_hoat_dong (id_nhan_vien, ten_dang_nhap, hanh_dong, noi_dung, dia_chi_ip) VALUES (?, ?, ?, ?, ?)");
        $st->execute([$id_nv, mb_substr($ten_dn, 0, 50), $hanh_dong, mb_substr($noi_dung, 0, 255), client_ip()]);
    } catch (PDOException $e) {
        error_log('[cafe_net_viet] ko ghi duoc nhat ky: ' . $e->getMessage());
    }
}

// ---------- đn / pq ----------
// mỗi request đều lấy lại vai trò + tt từ db, nên khóa tk là có hq ngay
function check_login($json = false) {
    global $conn;
    if (!isset($_SESSION['user'])) {
        if ($json) json_out(401, 'Phiên đăng nhập đã hết hạn, vui lòng đăng nhập lại.');
        header('Location: dang_nhap.php');
        exit;
    }

    $st = $conn->prepare("SELECT id, ma_nv, ho_ten, so_dien_thoai, vai_tro, ten_dang_nhap, trang_thai FROM nhan_vien WHERE id = ?");
    $st->execute([$_SESSION['user']['id']]);
    $u = $st->fetch();

    if (!$u || (int)$u['trang_thai'] !== 1) {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        if ($json) json_out(401, 'Tài khoản đã bị khóa hoặc không còn tồn tại.');
        flash('error', 'Tài khoản đã bị khóa. Vui lòng liên hệ quản lý.');
        header('Location: dang_nhap.php');
        exit;
    }

    unset($u['trang_thai']);
    $_SESSION['user'] = $u;
}

// kt quyền: mỗi vai trò chỉ được vào đúng trang của mình thui
function check_role($allowed_roles = [], $json = false) {
    check_login($json);
    if (!in_array($_SESSION['user']['vai_tro'], $allowed_roles, true)) {
        if ($json) json_out(403, 'Bạn không có quyền thực hiện chức năng này.');
        flash('error', 'Bạn không có quyền truy cập chức năng này.');
        header('Location: index.php');
        exit;
    }
}

function get_current_user_info() {
    return isset($_SESSION['user']) ? $_SESSION['user'] : null;
}
