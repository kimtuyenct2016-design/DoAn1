<?php
// trang thông tin cá nhân và đổi mk, ai cũng vào đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_login();
$page_title = 'Tài khoản của tôi';
$page_subtitle = 'Xem và đổi thông tin cá nhân';

$user_id = (int)$_SESSION['user']['id'];
$err_info = '';
$err_pass = '';

// ---- cập nhật thông tin cá nhân ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_update_info'])) {
    csrf_check();
    $ho_ten = trim($_POST['ho_ten'] ?? '');
    $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');

    if ($ho_ten === '' || $so_dien_thoai === '') {
        $err_info = 'Vui lòng không để trống họ tên hoặc số điện thoại.';
    } elseif (mb_strlen($ho_ten) > 100) {
        $err_info = 'Họ tên tối đa 100 ký tự.';
    } elseif (!hop_le_sdt($so_dien_thoai)) {
        $err_info = 'Số điện thoại không đúng định dạng (bắt đầu bằng 0, 10-11 chữ số).';
    } else {
        $st = $conn->prepare("UPDATE nhan_vien SET ho_ten = ?, so_dien_thoai = ? WHERE id = ?");
        $st->execute([$ho_ten, $so_dien_thoai, $user_id]);
        ghi_lich_su('cap_nhat_thong_tin', 'Cập nhật thông tin cá nhân');
        flash('success', 'Cập nhật thông tin thành công!');
        header('Location: tai_khoan.php');
        exit;
    }
}

// ---- đổi mk ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_update_pass'])) {
    csrf_check();
    $pass_cu = (string)($_POST['mat_khau_hien_tai'] ?? '');
    $pass_moi = (string)($_POST['mat_khau_moi'] ?? '');
    $pass_nl = (string)($_POST['nhap_lai_mat_khau'] ?? '');

    if ($pass_cu === '' || $pass_moi === '' || $pass_nl === '') {
        $err_pass = 'Vui lòng điền đầy đủ các ô mật khẩu.';
    } elseif ($pass_moi !== $pass_nl) {
        $err_pass = 'Mật khẩu xác nhận không khớp.';             // e3
    } else {
        try {
            $st = $conn->prepare("SELECT mat_khau FROM nhan_vien WHERE id = ?");
            $st->execute([$user_id]);
            $row = $st->fetch();

            if (!$row || !password_verify($pass_cu, $row['mat_khau'])) {
                $err_pass = 'Mật khẩu hiện tại không đúng.';       // e1
            } elseif (!hop_le_mat_khau($pass_moi) || $pass_moi === $pass_cu) {
                $err_pass = 'Mật khẩu mới không hợp lệ (từ 6 đến 64 ký tự và phải khác mật khẩu cũ).'; // e2
            } else {
                $conn->prepare("UPDATE nhan_vien SET mat_khau = ? WHERE id = ?")
                     ->execute([password_hash($pass_moi, PASSWORD_DEFAULT), $user_id]);
                ghi_lich_su('doi_mat_khau', 'Đổi mật khẩu');          // buoc 11: luu lich su doi mat khau
                flash('success', 'Đổi mật khẩu thành công!');
                header('Location: tai_khoan.php');
                exit;
            }
        } catch (PDOException $e) {
            error_log('[cafe_net_viet] doi mat khau loi: ' . $e->getMessage());
            $err_pass = 'Lỗi hệ thống. Vui lòng thử lại sau.';       // e4
        }
    }
}

// dl mới nhất để đổ vào form
$st = $conn->prepare("SELECT * FROM nhan_vien WHERE id = ?");
$st->execute([$user_id]);
$u_data = $st->fetch();

$st = $conn->prepare("SELECT hanh_dong, noi_dung, dia_chi_ip, thoi_gian FROM lich_su_hoat_dong WHERE id_nhan_vien = ? ORDER BY id DESC LIMIT 8");
$st->execute([$user_id]);
$hoat_dong = $st->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
    <!-- card trái: thông tin -->
    <div class="card">
        <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 18px; color: #111827;">Thông tin cá nhân</h3>

        <?php if ($err_info !== ''): ?>
            <div class="alert alert-danger"><?php echo esc($err_info); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label class="form-label">Họ tên</label>
                <input type="text" name="ho_ten" class="form-control" maxlength="100" value="<?php echo esc($_POST['ho_ten'] ?? $u_data['ho_ten']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Số điện thoại</label>
                <input type="text" name="so_dien_thoai" class="form-control" maxlength="11" value="<?php echo esc($_POST['so_dien_thoai'] ?? $u_data['so_dien_thoai']); ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label">Vai trò</label>
                <input type="text" class="form-control" value="<?php
                    $role_map = ['quan_ly' => 'Quản lý (Manager)', 'thu_ngan' => 'Thu ngân (Cashier)', 'pha_che' => 'Pha chế (Barista)'];
                    echo esc($role_map[$u_data['vai_tro']] ?? $u_data['vai_tro']);
                ?>" disabled style="background-color: #f9fafb;">
            </div>

            <div class="form-group">
                <label class="form-label">Tên đăng nhập</label>
                <input type="text" class="form-control" value="<?php echo esc($u_data['ten_dang_nhap']); ?>" disabled style="background-color: #f9fafb;">
            </div>

            <button type="submit" name="btn_update_info" class="btn btn-primary" style="margin-top: 10px;">Lưu thông tin</button>
        </form>
    </div>

    <!-- card phải: đổi mk -->
    <div class="card">
        <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 18px; color: #111827;">Đổi mật khẩu</h3>

        <?php if ($err_pass !== ''): ?>
            <div class="alert alert-danger"><?php echo esc($err_pass); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label class="form-label">Mật khẩu hiện tại</label>
                <input type="password" name="mat_khau_hien_tai" class="form-control" placeholder="Nhập mật khẩu đang dùng" required>
            </div>

            <div class="form-group">
                <label class="form-label">Mật khẩu mới</label>
                <input type="password" name="mat_khau_moi" class="form-control" placeholder="Từ 6 ký tự trở lên" required>
            </div>

            <div class="form-group">
                <label class="form-label">Nhập lại mật khẩu mới</label>
                <input type="password" name="nhap_lai_mat_khau" class="form-control" placeholder="Xác nhận mật khẩu mới" required>
            </div>

            <button type="submit" name="btn_update_pass" class="btn btn-primary" style="margin-top: 10px;">Đổi mật khẩu</button>
        </form>
    </div>
</div>

<!-- lịch sử hđ của chính mình -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; font-weight: 700; font-size: 15px;">Hoạt động gần đây của bạn</div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>Thời gian</th><th>Hoạt động</th><th>Chi tiết</th><th>Địa chỉ IP</th></tr>
            </thead>
            <tbody>
                <?php if (empty($hoat_dong)): ?>
                    <tr><td colspan="4" style="text-align: center; color: #9ca3af; padding: 24px;">Chưa có hoạt động nào</td></tr>
                <?php else: ?>
                    <?php foreach ($hoat_dong as $h): ?>
                        <tr>
                            <td><?php echo date('d/m/Y H:i:s', strtotime($h['thoi_gian'])); ?></td>
                            <td style="font-weight: 600;"><?php echo esc(ten_hanh_dong($h['hanh_dong'])); ?></td>
                            <td><?php echo esc($h['noi_dung']); ?></td>
                            <td><code><?php echo esc($h['dia_chi_ip']); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
