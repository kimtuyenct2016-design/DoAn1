<?php
// trang ql nv và pq, chỉ ql mới vào đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['quan_ly']);
$page_title = 'Quản lý nhân viên';
$page_subtitle = 'Thêm, sửa, khóa, xóa tài khoản và phân quyền theo vai trò';

$err = '';
$ds_vai_tro = ['quan_ly', 'thu_ngan', 'pha_che'];
$id_dang_nhap = (int)$_SESSION['user']['id'];

// đếm số ql đang hđ (trừ 1 người) để k cho khóa / xóa / hạ quyền ql cuối cùng
function dem_quan_ly_hoat_dong(PDO $conn, $tru_id) {
    $st = $conn->prepare("SELECT COUNT(*) FROM nhan_vien WHERE vai_tro = 'quan_ly' AND trang_thai = 1 AND id <> ?");
    $st->execute([(int)$tru_id]);
    return (int)$st->fetchColumn();
}

function lay_nhan_vien(PDO $conn, $id) {
    $st = $conn->prepare("SELECT * FROM nhan_vien WHERE id = ?");
    $st->execute([(int)$id]);
    return $st->fetch();
}

// ---------------- xử lý các thao tác (tất cả đều post + csrf) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // ---- xóa ----
    if (isset($_POST['btn_xoa_nv'])) {
        $del_id = (int)($_POST['nv_id'] ?? 0);
        $nv = lay_nhan_vien($conn, $del_id);
        if (!$nv) {
            flash('error', 'Không tìm thấy nhân viên cần xóa.');
        } elseif ($del_id === $id_dang_nhap) {
            flash('error', 'Không thể tự xóa tài khoản của chính mình đang đăng nhập!');
        } elseif ($nv['vai_tro'] === 'quan_ly' && $nv['trang_thai'] == 1 && dem_quan_ly_hoat_dong($conn, $del_id) === 0) {
            flash('error', 'Hệ thống phải còn ít nhất một quản lý đang hoạt động.');
        } else {
            // e3: có ràng buộc dl thì k cho xóa, gợi ý khóa tk
            $st = $conn->prepare("SELECT (SELECT COUNT(*) FROM don_hang WHERE id_nhan_vien = :a)
                                       + (SELECT COUNT(*) FROM hoa_don WHERE id_nhan_vien = :b)
                                       + (SELECT COUNT(*) FROM lich_su_thuc_don WHERE id_nhan_vien = :c)");
            $st->execute([':a' => $del_id, ':b' => $del_id, ':c' => $del_id]);
            $so_rang_buoc = (int)$st->fetchColumn();

            if ($so_rang_buoc > 0) {
                flash('error', 'Không thể xóa "' . $nv['ho_ten'] . '" vì đã phát sinh dữ liệu (đơn hàng, hóa đơn hoặc lịch sử thực đơn). Hãy dùng chức năng Khóa tài khoản.');
            } else {
                $conn->prepare("DELETE FROM nhan_vien WHERE id = ?")->execute([$del_id]);
                ghi_lich_su('xoa_nhan_vien', 'Xóa nhân viên ' . $nv['ma_nv'] . ' - ' . $nv['ho_ten']);
                flash('success', 'Đã xóa nhân viên ' . $nv['ho_ten'] . '.');
            }
        }
        header('Location: nhan_vien.php');
        exit;
    }

    // ---- khóa / mở khóa ----
    if (isset($_POST['btn_khoa_nv'])) {
        $kid = (int)($_POST['nv_id'] ?? 0);
        $khoa = ($_POST['khoa'] ?? '1') === '1';
        $nv = lay_nhan_vien($conn, $kid);
        if (!$nv) {
            flash('error', 'Không tìm thấy nhân viên.');
        } elseif ($khoa && $kid === $id_dang_nhap) {
            flash('error', 'Không thể tự khóa tài khoản của chính mình.');
        } elseif ($khoa && $nv['vai_tro'] === 'quan_ly' && dem_quan_ly_hoat_dong($conn, $kid) === 0) {
            flash('error', 'Hệ thống phải còn ít nhất một quản lý đang hoạt động.');
        } else {
            $conn->prepare("UPDATE nhan_vien SET trang_thai = ? WHERE id = ?")->execute([$khoa ? 0 : 1, $kid]);
            ghi_lich_su($khoa ? 'khoa_tai_khoan' : 'mo_khoa_tai_khoan', ($khoa ? 'Khóa ' : 'Mở khóa ') . $nv['ma_nv'] . ' - ' . $nv['ho_ten']);
            flash('success', ($khoa ? 'Đã khóa tài khoản ' : 'Đã mở khóa tài khoản ') . $nv['ten_dang_nhap'] . '.');
        }
        header('Location: nhan_vien.php');
        exit;
    }

    // ---- thêm / sửa ----
    if (isset($_POST['btn_save_nv'])) {
        $nv_id = (int)($_POST['nv_id'] ?? 0);
        $is_edit = $nv_id > 0;
        $ho_ten = trim($_POST['ho_ten'] ?? '');
        $sdt = trim($_POST['so_dien_thoai'] ?? '');
        $vai_tro = $_POST['vai_tro'] ?? '';
        $ten_dn = trim($_POST['ten_dang_nhap'] ?? '');
        $mat_khau = (string)($_POST['mat_khau'] ?? '');
        $nv_cu = $is_edit ? lay_nhan_vien($conn, $nv_id) : null;

        // b8: kt dl (e1 dl k hợp lệ, e2 trùng tk)
        if ($ho_ten === '' || $sdt === '' || $ten_dn === '') {
            $err = 'Vui lòng điền đầy đủ thông tin bắt buộc (họ tên, số điện thoại, tên đăng nhập).';
        } elseif (mb_strlen($ho_ten) > 100) {
            $err = 'Họ tên tối đa 100 ký tự.';
        } elseif (!hop_le_sdt($sdt)) {
            $err = 'Số điện thoại không đúng định dạng (bắt đầu bằng 0, gồm 10-11 chữ số).';
        } elseif (!in_array($vai_tro, $ds_vai_tro, true)) {
            $err = 'Vai trò không hợp lệ.';
        } elseif (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $ten_dn)) {
            $err = 'Tên đăng nhập gồm 4-30 ký tự: chữ, số, dấu chấm hoặc gạch dưới.';
        } elseif (!$is_edit && !hop_le_mat_khau($mat_khau)) {
            $err = 'Mật khẩu ban đầu không hợp lệ (từ 6 đến 64 ký tự).';
        } elseif ($is_edit && $mat_khau !== '' && !hop_le_mat_khau($mat_khau)) {
            $err = 'Mật khẩu mới không hợp lệ (từ 6 đến 64 ký tự).';
        } elseif ($is_edit && !$nv_cu) {
            $err = 'Không tìm thấy nhân viên cần sửa.';
        } else {
            $st = $conn->prepare("SELECT id FROM nhan_vien WHERE ten_dang_nhap = ? AND id <> ?");
            $st->execute([$ten_dn, $nv_id]);
            if ($st->fetch()) {
                $err = 'Tài khoản đã tồn tại, vui lòng chọn tên đăng nhập khác.';
            } elseif ($is_edit && $nv_id === $id_dang_nhap && $vai_tro !== $nv_cu['vai_tro']) {
                $err = 'Không thể tự đổi vai trò của chính mình.';
            } elseif ($is_edit && $nv_cu['vai_tro'] === 'quan_ly' && $vai_tro !== 'quan_ly' && $nv_cu['trang_thai'] == 1 && dem_quan_ly_hoat_dong($conn, $nv_id) === 0) {
                $err = 'Hệ thống phải còn ít nhất một quản lý đang hoạt động.';
            }
        }

        if ($err === '') {
            try {
                if ($is_edit) {
                    if ($mat_khau !== '') {
                        $conn->prepare("UPDATE nhan_vien SET ho_ten = ?, so_dien_thoai = ?, vai_tro = ?, ten_dang_nhap = ?, mat_khau = ? WHERE id = ?")
                             ->execute([$ho_ten, $sdt, $vai_tro, $ten_dn, password_hash($mat_khau, PASSWORD_DEFAULT), $nv_id]);
                    } else {
                        $conn->prepare("UPDATE nhan_vien SET ho_ten = ?, so_dien_thoai = ?, vai_tro = ?, ten_dang_nhap = ? WHERE id = ?")
                             ->execute([$ho_ten, $sdt, $vai_tro, $ten_dn, $nv_id]);
                    }
                    $ghi = 'Sửa ' . $nv_cu['ma_nv'] . ' - ' . $ho_ten . ' (vai trò: ' . vai_tro_ten($vai_tro) . ($mat_khau !== '' ? ', có đổi mật khẩu' : '') . ')';
                    ghi_lich_su('sua_nhan_vien', $ghi);
                    flash('success', 'Đã cập nhật nhân viên ' . $ho_ten . '.');
                } else {
                    // mã nv tự sinh theo id (NV06...) nên k bao giờ trùng
                    $conn->beginTransaction();
                    $conn->prepare("INSERT INTO nhan_vien (ma_nv, ho_ten, so_dien_thoai, vai_tro, ten_dang_nhap, mat_khau) VALUES (?, ?, ?, ?, ?, ?)")
                         ->execute(['TMP' . bin2hex(random_bytes(4)), $ho_ten, $sdt, $vai_tro, $ten_dn, password_hash($mat_khau, PASSWORD_DEFAULT)]);
                    $moi_id = (int)$conn->lastInsertId();
                    $ma_nv = 'NV' . str_pad((string)$moi_id, 2, '0', STR_PAD_LEFT);
                    $conn->prepare("UPDATE nhan_vien SET ma_nv = ? WHERE id = ?")->execute([$ma_nv, $moi_id]);
                    $conn->commit();
                    ghi_lich_su('them_nhan_vien', 'Thêm ' . $ma_nv . ' - ' . $ho_ten . ' (' . vai_tro_ten($vai_tro) . ')');
                    flash('success', 'Đã thêm nhân viên ' . $ho_ten . ' (' . $ma_nv . ').');
                }
                header('Location: nhan_vien.php');
                exit;
            } catch (PDOException $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                error_log('[cafe_net_viet] luu nhan vien loi: ' . $e->getMessage());
                $err = 'Lỗi hệ thống khi lưu nhân viên. Vui lòng thử lại.';
            }
        }
    }
}

// ---------------- dl hiển thị ----------------
$tim = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM nhan_vien WHERE 1=1";
$params = [];
if ($tim !== '') {
    $sql .= " AND (ho_ten LIKE ? OR so_dien_thoai LIKE ? OR ma_nv LIKE ? OR ten_dang_nhap LIKE ?)";
    $like = '%' . $tim . '%';
    $params = [$like, $like, $like, $like];
}
$sql .= " ORDER BY id ASC";
$st = $conn->prepare($sql);
$st->execute($params);
$nhan_viens = $st->fetchAll();

// dl đổ vào form: sửa (lấy từ db) hoặc lỗi (giữ lại giá trị vừa nhập)
$edit_nv = isset($_GET['edit_id']) ? lay_nhan_vien($conn, (int)$_GET['edit_id']) : null;
$form = [
    'id' => $edit_nv['id'] ?? 0, 'ma_nv' => $edit_nv['ma_nv'] ?? '',
    'ho_ten' => $edit_nv['ho_ten'] ?? '', 'so_dien_thoai' => $edit_nv['so_dien_thoai'] ?? '',
    'vai_tro' => $edit_nv['vai_tro'] ?? 'thu_ngan', 'ten_dang_nhap' => $edit_nv['ten_dang_nhap'] ?? ''
];
if ($err !== '' && isset($_POST['btn_save_nv'])) {
    $form['id'] = (int)($_POST['nv_id'] ?? 0);
    $form['ho_ten'] = $_POST['ho_ten'] ?? '';
    $form['so_dien_thoai'] = $_POST['so_dien_thoai'] ?? '';
    $form['vai_tro'] = $_POST['vai_tro'] ?? 'thu_ngan';
    $form['ten_dang_nhap'] = $_POST['ten_dang_nhap'] ?? '';
    if ($form['id'] > 0 && $form['ma_nv'] === '') {
        $nv_form = lay_nhan_vien($conn, $form['id']);
        $form['ma_nv'] = $nv_form['ma_nv'] ?? '';
    }
}
$dang_sua = $form['id'] > 0;

// nk hđ gần đây (truy vết)
$nhat_ky = $conn->query("SELECT * FROM lich_su_hoat_dong ORDER BY id DESC LIMIT 10")->fetchAll();

// bảng mô tả quyền hạn của từng vai trò để show lên ui
$ma_tran = [
    ['Quản lý thực đơn, giá bán', 1, 0, 0],
    ['Quản lý nhân viên, phân quyền', 1, 0, 0],
    ['Báo cáo doanh thu, thống kê', 1, 0, 0],
    ['Tạo đơn hàng, thanh toán', 0, 1, 0],
    ['Xem lịch sử đơn hàng', 1, 1, 0],
    ['Xem & cập nhật món cần pha chế', 0, 0, 1],
    ['Cập nhật tình trạng món (còn/hết)', 0, 1, 1],
    ['Đổi mật khẩu, cập nhật thông tin cá nhân', 1, 1, 1],
];

$top_bar_extra = '<a href="nhan_vien.php#form_nv" class="btn btn-primary btn-sm">+ Thêm nhân viên</a>';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($err !== ''): ?>
    <div class="alert alert-danger"><?php echo esc($err); ?></div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1.6fr 1fr; gap: 24px;">
    <!-- trái: dsach nv, ma trận quyền, nk -->
    <div>
        <div class="card" style="padding: 14px; margin-bottom: 16px;">
            <form method="GET" action="" style="display: flex; gap: 12px;">
                <input type="text" name="q" class="form-control" placeholder="Tìm theo tên, số điện thoại, mã NV, tài khoản..." value="<?php echo esc($tim); ?>">
                <button type="submit" class="btn btn-primary btn-sm" style="padding: 0 16px;">Tìm</button>
                <?php if ($tim !== ''): ?><a href="nhan_vien.php" class="btn btn-outline btn-sm">Xóa lọc</a><?php endif; ?>
            </form>
        </div>

        <div class="card" style="padding: 0; overflow: hidden; margin-bottom: 24px;">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Mã NV</th>
                            <th>Họ tên</th>
                            <th>Số điện thoại</th>
                            <th style="text-align: center;">Vai trò</th>
                            <th>Tài khoản</th>
                            <th style="text-align: center;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($nhan_viens)): ?>
                            <tr><td colspan="6" style="text-align: center; color: #9ca3af; padding: 30px;">Không tìm thấy nhân viên nào</td></tr>
                        <?php endif; ?>
                        <?php foreach ($nhan_viens as $nv): ?>
                            <tr style="<?php echo $nv['trang_thai'] ? '' : 'opacity: 0.55;'; ?>">
                                <td style="font-weight: 700; color: #15382b;"><?php echo esc($nv['ma_nv']); ?></td>
                                <td style="font-weight: 600;">
                                    <?php echo esc($nv['ho_ten']); ?>
                                    <?php if (!$nv['trang_thai']): ?><span class="badge badge-danger" style="margin-left: 4px;">Đã khóa</span><?php endif; ?>
                                </td>
                                <td><?php echo esc($nv['so_dien_thoai']); ?></td>
                                <td style="text-align: center;">
                                    <?php
                                        if ($nv['vai_tro'] === 'quan_ly') echo '<span class="badge" style="background:#e0e7ff; color:#3730a3;">Quản lý</span>';
                                        elseif ($nv['vai_tro'] === 'thu_ngan') echo '<span class="badge badge-success">Thu ngân</span>';
                                        else echo '<span class="badge badge-warning">Pha chế</span>';
                                    ?>
                                </td>
                                <td><code><?php echo esc($nv['ten_dang_nhap']); ?></code></td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <a href="nhan_vien.php?edit_id=<?php echo (int)$nv['id']; ?>#form_nv" class="link-btn" style="color: #15382b;">Sửa</a>
                                    <?php if ((int)$nv['id'] !== $id_dang_nhap): ?>
                                        <form method="POST" action="" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="nv_id" value="<?php echo (int)$nv['id']; ?>">
                                            <input type="hidden" name="khoa" value="<?php echo $nv['trang_thai'] ? '1' : '0'; ?>">
                                            <button type="submit" name="btn_khoa_nv" class="link-btn" style="color: #b45309;"
                                                    onclick="return confirm('<?php echo $nv['trang_thai'] ? 'Khóa' : 'Mở khóa'; ?> tài khoản này?')">
                                                <?php echo $nv['trang_thai'] ? 'Khóa' : 'Mở khóa'; ?>
                                            </button>
                                        </form>
                                        <form method="POST" action="" class="inline-form">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="nv_id" value="<?php echo (int)$nv['id']; ?>">
                                            <button type="submit" name="btn_xoa_nv" class="link-btn" style="color: #dc2626;"
                                                    onclick="return confirm('Bạn có chắc muốn xóa nhân viên này?')">Xóa</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- bảng quyền hạn theo từng vai trò -->
        <div class="card">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 14px;">Quyền theo vai trò</h3>
            <div class="table-responsive">
                <table class="table" style="font-size: 13px;">
                    <thead>
                        <tr>
                            <th>Chức năng</th>
                            <th style="text-align: center;">Quản lý</th>
                            <th style="text-align: center;">Thu ngân</th>
                            <th style="text-align: center;">Pha chế</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ma_tran as $dong): ?>
                            <tr>
                                <td><?php echo esc($dong[0]); ?></td>
                                <?php for ($i = 1; $i <= 3; $i++): ?>
                                    <?php if ($dong[$i]): ?>
                                        <td style="text-align: center; color: #065f46; font-weight: 700;">✓</td>
                                    <?php else: ?>
                                        <td style="text-align: center; color: #9ca3af;">–</td>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- nk hđ -->
        <div class="card" style="padding: 0; overflow: hidden;">
            <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; font-weight: 700; font-size: 15px;">Nhật ký hoạt động gần đây</div>
            <div class="table-responsive">
                <table class="table" style="font-size: 12px;">
                    <thead><tr><th>Thời gian</th><th>Tài khoản</th><th>Hoạt động</th><th>Chi tiết</th></tr></thead>
                    <tbody>
                        <?php if (empty($nhat_ky)): ?>
                            <tr><td colspan="4" style="text-align: center; color: #9ca3af; padding: 20px;">Chưa có hoạt động nào</td></tr>
                        <?php endif; ?>
                        <?php foreach ($nhat_ky as $k): ?>
                            <tr>
                                <td><?php echo date('d/m H:i:s', strtotime($k['thoi_gian'])); ?></td>
                                <td><code><?php echo esc($k['ten_dang_nhap']); ?></code></td>
                                <td style="font-weight: 600;"><?php echo esc(ten_hanh_dong($k['hanh_dong'])); ?></td>
                                <td><?php echo esc($k['noi_dung']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- phải: form thêm / sửa nv -->
    <div>
        <div class="card" id="form_nv">
            <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px;">
                <?php echo $dang_sua ? ('Sửa nhân viên · ' . esc($form['ma_nv'])) : 'Thêm nhân viên mới'; ?>
            </h3>

            <form method="POST" action="nhan_vien.php">
                <?php echo csrf_field(); ?>
                <?php if ($dang_sua): ?>
                    <input type="hidden" name="nv_id" value="<?php echo (int)$form['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Họ tên</label>
                    <input type="text" name="ho_ten" class="form-control" maxlength="100" value="<?php echo esc($form['ho_ten']); ?>" placeholder="vd: Tô Tấn Thịnh" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Số điện thoại</label>
                    <input type="text" name="so_dien_thoai" class="form-control" maxlength="11" value="<?php echo esc($form['so_dien_thoai']); ?>" placeholder="vd: 0901234567" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Vai trò</label>
                    <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 6px;">
                        <?php foreach (['quan_ly' => 'Quản lý (Manager)', 'thu_ngan' => 'Thu ngân (Cashier)', 'pha_che' => 'Pha chế (Barista)'] as $gt => $nhan): ?>
                            <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
                                <input type="radio" name="vai_tro" value="<?php echo $gt; ?>" <?php echo ($form['vai_tro'] === $gt) ? 'checked' : ''; ?>>
                                <?php echo $nhan; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Tên đăng nhập</label>
                    <input type="text" name="ten_dang_nhap" class="form-control" maxlength="30" value="<?php echo esc($form['ten_dang_nhap']); ?>" placeholder="vd: thungan03" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Mật khẩu <?php echo $dang_sua ? '(để trống nếu không đổi)' : 'ban đầu'; ?></label>
                    <input type="password" name="mat_khau" class="form-control" placeholder="Từ 6 ký tự trở lên" autocomplete="new-password" <?php echo $dang_sua ? '' : 'required'; ?>>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" name="btn_save_nv" class="btn btn-primary" style="flex: 1;">Lưu</button>
                    <?php if ($dang_sua): ?>
                        <a href="nhan_vien.php" class="btn btn-outline" style="flex: 1;">Hủy</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
