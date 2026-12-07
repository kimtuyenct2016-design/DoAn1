<?php
// trang quên mk, làm 3 bước: nhập tên đn -> nhập otp -> đặt mk mới
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

const OTP_PHUT_HIEU_LUC = 5;
const OTP_SAI_TOI_DA = 5;

function xoa_phien_khoi_phuc() {
    foreach (['reset_step', 'reset_user_id', 'reset_ten_dn', 'reset_ma_id'] as $k) {
        unset($_SESSION[$k]);
    }
}

// ?reset=1 -> quay lại b1 (link "nhập lại sdt" và "quên mk" bên trang login)
if (isset($_GET['reset'])) {
    xoa_phien_khoi_phuc();
    header('Location: quen_mat_khau.php');
    exit;
}

$error = '';
$success = '';
$buoc_hien_tai = $_SESSION['reset_step'] ?? 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $error = 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.';
    }

    // ---- b1: nhập tên đn + sdt ----
    elseif (isset($_POST['btn_gui_ma'])) {
        $ten_dang_nhap = trim($_POST['ten_dang_nhap'] ?? '');
        $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');

        if ($ten_dang_nhap === '' || $so_dien_thoai === '') {
            $error = 'Vui lòng nhập đầy đủ thông tin.';
        } else {
            $st = $conn->prepare("SELECT * FROM nhan_vien WHERE ten_dang_nhap = ? AND so_dien_thoai = ? AND trang_thai = 1 LIMIT 1");
            $st->execute([$ten_dang_nhap, $so_dien_thoai]);
            $user = $st->fetch();

            if (!$user) {
                ghi_lich_su('quen_mk_that_bai', 'Không tìm thấy tài khoản khi khôi phục', null, $ten_dang_nhap);
                $error = 'Không tìm thấy tài khoản. Vui lòng kiểm tra lại tên đăng nhập và số điện thoại.';
            } else {
                // hủy mã cũ, tạo mã 6 số mới, hết hạn sau 5p
                $conn->prepare("UPDATE ma_xac_nhan SET da_dung = 1 WHERE id_nhan_vien = ? AND da_dung = 0")->execute([$user['id']]);
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $st = $conn->prepare("INSERT INTO ma_xac_nhan (id_nhan_vien, ten_dang_nhap, so_dien_thoai, otp, het_han) VALUES (?, ?, ?, ?, (NOW() + INTERVAL " . OTP_PHUT_HIEU_LUC . " MINUTE))");
                $st->execute([$user['id'], $user['ten_dang_nhap'], $user['so_dien_thoai'], password_hash($otp, PASSWORD_DEFAULT)]);

                $_SESSION['reset_user_id'] = (int)$user['id'];
                $_SESSION['reset_ten_dn'] = $user['ten_dang_nhap'];
                $_SESSION['reset_ma_id'] = (int)$conn->lastInsertId();
                $_SESSION['reset_step'] = 2;
                ghi_lich_su('quen_mk_yeu_cau', 'Yêu cầu mã xác nhận khôi phục mật khẩu', $user['id'], $user['ten_dang_nhap']);
                $buoc_hien_tai = 2;

                // chưa có sms nên ở chế độ demo thì hiện mã luôn trên mh
                if (OTP_DEMO_MODE) {
                    $success = 'Chế độ demo (chưa nối SMS): mã xác nhận của bạn là ' . $otp . ' (hiệu lực ' . OTP_PHUT_HIEU_LUC . ' phút).';
                } else {
                    $success = 'Đã gửi mã xác nhận đến số điện thoại đăng ký.';
                }
            }
        }
    }

    // ---- b2: kt otp ----
    elseif (isset($_POST['btn_xac_nhan_otp']) && ($_SESSION['reset_step'] ?? 1) === 2) {
        $otp_nhap = trim($_POST['otp'] ?? '');
        $st = $conn->prepare("SELECT * FROM ma_xac_nhan WHERE id = ? AND id_nhan_vien = ? AND da_dung = 0");
        $st->execute([$_SESSION['reset_ma_id'] ?? 0, $_SESSION['reset_user_id'] ?? 0]);
        $ma = $st->fetch();

        if (!$ma || strtotime($ma['het_han']) < time() || $ma['so_lan_sai'] >= OTP_SAI_TOI_DA) {
            xoa_phien_khoi_phuc();
            $buoc_hien_tai = 1;
            $error = 'Mã xác nhận đã hết hạn hoặc bị khóa. Vui lòng yêu cầu mã mới.';
        } elseif (password_verify($otp_nhap, $ma['otp'])) {
            $conn->prepare("UPDATE ma_xac_nhan SET da_dung = 1 WHERE id = ?")->execute([$ma['id']]);
            $_SESSION['reset_step'] = 3;
            $buoc_hien_tai = 3;
        } else {
            $conn->prepare("UPDATE ma_xac_nhan SET so_lan_sai = so_lan_sai + 1 WHERE id = ?")->execute([$ma['id']]);
            $con_lai = OTP_SAI_TOI_DA - ($ma['so_lan_sai'] + 1);
            $error = 'Mã OTP không chính xác. Còn ' . max(0, $con_lai) . ' lần thử.';
        }
    }

    // ---- b3: đặt mk mới (chỉ khi đã qua b2) ----
    elseif (isset($_POST['btn_doi_pass'])) {
        if (($_SESSION['reset_step'] ?? 1) !== 3 || empty($_SESSION['reset_user_id'])) {
            xoa_phien_khoi_phuc();
            $buoc_hien_tai = 1;
            $error = 'Bạn cần xác nhận mã OTP trước khi đặt mật khẩu mới.';
        } else {
            $pass_moi = (string)($_POST['mat_khau_moi'] ?? '');
            $pass_nl = (string)($_POST['nhap_lai_mat_khau'] ?? '');

            if ($pass_moi === '' || $pass_nl === '') {
                $error = 'Vui lòng nhập đầy đủ mật khẩu mới.';
            } elseif ($pass_moi !== $pass_nl) {
                $error = 'Mật khẩu xác nhận không khớp.';
            } elseif (!hop_le_mat_khau($pass_moi)) {
                $error = 'Mật khẩu mới không hợp lệ (từ 6 đến 64 ký tự).';
            } else {
                try {
                    $conn->prepare("UPDATE nhan_vien SET mat_khau = ? WHERE id = ?")
                         ->execute([password_hash($pass_moi, PASSWORD_DEFAULT), $_SESSION['reset_user_id']]);
                    ghi_lich_su('quen_mat_khau', 'Đặt lại mật khẩu bằng mã xác nhận', $_SESSION['reset_user_id'], $_SESSION['reset_ten_dn'] ?? '');
                    xoa_phien_khoi_phuc();
                    flash('success', 'Khôi phục mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
                    header('Location: dang_nhap.php');
                    exit;
                } catch (PDOException $e) {
                    error_log('[cafe_net_viet] doi mk loi: ' . $e->getMessage());
                    $error = 'Lỗi hệ thống. Vui lòng thử lại sau.';
                }
            }
        }
    }
}

$step = $buoc_hien_tai;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quên mật khẩu - Cà phê Nét Việt</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/bo_sung.css">
    <style>
        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 24px;
            margin-bottom: 24px;
            font-size: 13px;
            font-weight: 600;
            color: #9ca3af;
        }
        .step-item.active {
            color: #15382b;
            border-bottom: 2px solid #15382b;
            padding-bottom: 4px;
        }
    </style>
</head>
<body style="background-color: #f3f5f4; display: flex; align-items: center; justify-content: center; min-height: 100vh;">
    <div style="width: 100%; max-width: 480px; padding: 20px;">
        <div style="display: flex; align-items: center; justify-content: center; gap: 10px; margin-bottom: 24px;">
            <div class="brand-badge" style="background:#15382b; color:#fff;">NV</div>
            <div style="font-size: 20px; font-weight: 700; color: #15382b;">Cà phê Nét Việt</div>
        </div>

        <div class="step-indicator">
            <span class="step-item <?php echo ($step == 1) ? 'active' : ''; ?>">1. Xác định tài khoản</span>
            <span class="step-item <?php echo ($step == 2) ? 'active' : ''; ?>">2. Nhập mã xác nhận</span>
            <span class="step-item <?php echo ($step == 3) ? 'active' : ''; ?>">3. Mật khẩu mới</span>
        </div>

        <div class="card" style="padding: 30px;">
            <h2 style="font-size: 22px; font-weight: 700; margin-bottom: 8px;">Quên mật khẩu</h2>
            <p style="font-size: 13px; color: #6b7280; margin-bottom: 20px;">
                <?php if ($step == 1): ?>
                    Nhập tên đăng nhập và số điện thoại đã đăng ký. Hệ thống gửi mã xác nhận để bạn đặt lại mật khẩu.
                <?php elseif ($step == 2): ?>
                    Nhập mã xác nhận gồm 6 chữ số vừa được gửi đến số điện thoại của bạn.
                <?php else: ?>
                    Thiết lập mật khẩu mới để đăng nhập lại hệ thống.
                <?php endif; ?>
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?php echo esc($error); ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="alert alert-success"><?php echo esc($success); ?></div>
            <?php endif; ?>

            <?php if ($step == 1): ?>
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label">Tên đăng nhập</label>
                        <input type="text" name="ten_dang_nhap" class="form-control" placeholder="Nhập tên đăng nhập" value="<?php echo esc($_POST['ten_dang_nhap'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Số điện thoại</label>
                        <input type="text" name="so_dien_thoai" class="form-control" placeholder="Nhập số điện thoại đăng ký" value="<?php echo esc($_POST['so_dien_thoai'] ?? ''); ?>" required>
                    </div>
                    <button type="submit" name="btn_gui_ma" class="btn btn-primary" style="width: 100%; padding: 12px; margin-top: 10px;">Gửi mã xác nhận</button>
                    <div style="text-align: center; margin-top: 16px;">
                        <a href="dang_nhap.php" style="color: #4b5563; font-size: 13px; text-decoration: none;">← Quay lại đăng nhập</a>
                    </div>
                </form>

            <?php elseif ($step == 2): ?>
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label">Mã xác nhận (OTP)</label>
                        <input type="text" name="otp" class="form-control" placeholder="Nhập 6 số OTP" maxlength="6" inputmode="numeric" required autofocus>
                    </div>
                    <button type="submit" name="btn_xac_nhan_otp" class="btn btn-primary" style="width: 100%; padding: 12px; margin-top: 10px;">Tiếp tục</button>
                    <div style="text-align: center; margin-top: 16px;">
                        <a href="quen_mat_khau.php?reset=1" style="color: #4b5563; font-size: 13px; text-decoration: none;">← Nhập lại thông tin tài khoản</a>
                    </div>
                </form>

            <?php else: ?>
                <form method="POST" action="">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label">Mật khẩu mới</label>
                        <input type="password" name="mat_khau_moi" class="form-control" placeholder="Từ 6 ký tự trở lên" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nhập lại mật khẩu mới</label>
                        <input type="password" name="nhap_lai_mat_khau" class="form-control" placeholder="Nhập lại mật khẩu mới" required>
                    </div>
                    <button type="submit" name="btn_doi_pass" class="btn btn-primary" style="width: 100%; padding: 12px; margin-top: 10px;">Đổi mật khẩu</button>
                </form>
            <?php endif; ?>
        </div>

        <div style="text-align: center; font-size: 12px; color: #9ca3af;">
            Mã xác nhận có hiệu lực <?php echo OTP_PHUT_HIEU_LUC; ?> phút và chỉ được thử sai tối đa <?php echo OTP_SAI_TOI_DA; ?> lần.
        </div>
    </div>
</body>
</html>
