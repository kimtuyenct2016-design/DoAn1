<?php
// trang login vào hệ thống
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// login rồi thì cho về trang chủ luôn
if (isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ten_dang_nhap = trim($_POST['ten_dang_nhap'] ?? '');
    $mat_khau = (string)($_POST['mat_khau'] ?? '');

    if (!csrf_valid()) {
        $error = 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.';
    } elseif ($ten_dang_nhap === '' || $mat_khau === '') {
        $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.';
    } else {
        $st = $conn->prepare("SELECT * FROM nhan_vien WHERE ten_dang_nhap = ? LIMIT 1");
        $st->execute([$ten_dang_nhap]);
        $user = $st->fetch();

        if (!$user || !password_verify($mat_khau, $user['mat_khau'])) {
            ghi_lich_su('dang_nhap_that_bai', 'Sai tên đăng nhập hoặc mật khẩu', $user['id'] ?? null, $ten_dang_nhap);
            $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
        } elseif ((int)$user['trang_thai'] !== 1) {
            // e2: đúng mk nhưng tk bị khóa
            ghi_lich_su('dang_nhap_bi_khoa', 'Tài khoản bị khóa cố đăng nhập', $user['id'], $ten_dang_nhap);
            $error = 'Tài khoản đã bị khóa. Vui lòng liên hệ quản lý để được cấp lại quyền.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int)$user['id'],
                'ma_nv' => $user['ma_nv'],
                'ho_ten' => $user['ho_ten'],
                'so_dien_thoai' => $user['so_dien_thoai'],
                'vai_tro' => $user['vai_tro'],
                'ten_dang_nhap' => $user['ten_dang_nhap']
            ];
            ghi_lich_su('dang_nhap', 'Đăng nhập với vai trò ' . vai_tro_ten($user['vai_tro']));
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - Cà phê Nét Việt</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/bo_sung.css">
</head>
<body>
    <div class="login-page">
        <div class="login-left">
            <div>
                <div class="brand">
                    <div class="brand-badge">NV</div>
                    <div class="brand-name">Cà phê Nét Việt</div>
                </div>
                <div style="margin-top: 60px;">
                    <h1>Hệ thống quản lý<br>bán hàng</h1>
                    <p style="margin-top: 20px;">Gọi món, pha chế, thanh toán và báo cáo doanh thu trên cùng một hệ thống. Mỗi nhân viên đăng nhập bằng tài khoản riêng.</p>
                </div>
            </div>

            <div class="role-tags">
                <span class="role-tag">Quản lý</span>
                <span class="role-tag">Thu ngân</span>
                <span class="role-tag">Pha chế</span>
            </div>
        </div>

        <div class="login-right">
            <div class="login-box">
                <h2>Đăng nhập</h2>
                <div class="desc">Nhập tài khoản được quản lý cấp.</div>

                <?php echo flash_render(); ?>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo esc($error); ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label">Tên đăng nhập</label>
                        <input type="text" name="ten_dang_nhap" class="form-control" placeholder="vd: thungan01" value="<?php echo esc($_POST['ten_dang_nhap'] ?? ''); ?>" required autofocus>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Mật khẩu</label>
                        <input type="password" id="input_mat_khau" name="mat_khau" class="form-control" placeholder="••••••••" required>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; font-size: 13px;">
                        <label style="display: flex; align-items: center; gap: 6px; cursor: pointer;">
                            <input type="checkbox" id="chk_show_pass" onchange="togglePassword()"> Hiện mật khẩu
                        </label>
                        <a href="quen_mat_khau.php?reset=1" style="color: #15382b; text-decoration: none; font-weight: 600;">Quên mật khẩu?</a>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px;">Đăng nhập</button>
                </form>

                <div style="margin-top: 24px; font-size: 12px; color: #6b7280; line-height: 1.5; border-top: 1px solid #e5e7eb; padding-top: 16px;">
                    Sau khi đăng nhập, hệ thống tự chuyển đến màn hình theo vai trò: Quản lý → Báo cáo, Thu ngân → Tạo đơn hàng, Pha chế → Màn hình pha chế.
                </div>
            </div>
        </div>
    </div>

    <script>
    function togglePassword() {
        var input = document.getElementById('input_mat_khau');
        input.type = (input.type === 'password') ? 'text' : 'password';
    }
    </script>
</body>
</html>
