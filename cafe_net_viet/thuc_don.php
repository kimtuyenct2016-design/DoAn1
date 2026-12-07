<?php
// trang ql thực đơn và giá bán, chỉ ql mới chỉnh sửa đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['quan_ly']);
$page_title = 'Quản lý thực đơn';
$page_subtitle = 'Lưu lịch sử mọi thay đổi';

$err = '';
$user_id = (int)$_SESSION['user']['id'];
$ds_trang_thai = ['dang_ban', 'het', 'ngung_ban'];
$ten_trang_thai = ['dang_ban' => 'Đang bán', 'het' => 'Hết', 'ngung_ban' => 'Ngừng bán'];
const GIA_TOI_DA = 10000000;

function ghi_log_thuc_don(PDO $conn, $id_mon, $id_nv, $noi_dung) {
    $conn->prepare("INSERT INTO lich_su_thuc_don (id_mon, id_nhan_vien, noi_dung) VALUES (?, ?, ?)")
         ->execute([$id_mon, $id_nv, mb_substr($noi_dung, 0, 255)]);
}

function lay_mon(PDO $conn, $id) {
    $st = $conn->prepare("SELECT m.*, d.ten_dm FROM mon_an m JOIN danh_muc d ON m.id_danh_muc = d.id WHERE m.id = ?");
    $st->execute([(int)$id]);
    return $st->fetch();
}

// ---------------- xử lý thao tác (post + csrf) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // ---- xóa món ----
    if (isset($_POST['btn_xoa_mon'])) {
        $del_id = (int)($_POST['mon_id'] ?? 0);
        $mon = lay_mon($conn, $del_id);
        if (!$mon) {
            flash('error', 'Không tìm thấy món cần xóa.');
        } else {
            $st = $conn->prepare("SELECT COUNT(*) FROM chi_tiet_don_hang WHERE id_mon = ?");
            $st->execute([$del_id]);
            $so_dung = (int)$st->fetchColumn();

            if ($so_dung > 0) {
                // e3: món đã nằm trong đơn/hóa đơn thì k xóa đc
                flash('error', 'Không thể xóa "' . $mon['ten_mon'] . '" vì đang được sử dụng trong ' . $so_dung . ' dòng đơn hàng/hóa đơn. Hãy chuyển trạng thái sang "Ngừng bán".');
            } else {
                try {
                    $conn->beginTransaction();
                    ghi_log_thuc_don($conn, $del_id, $user_id, 'Xóa món ' . $mon['ten_mon']);
                    $conn->prepare("DELETE FROM mon_an WHERE id = ?")->execute([$del_id]); // log giu lai, id_mon tu ve null
                    $conn->commit();
                    flash('success', 'Đã xóa món ' . $mon['ten_mon'] . '.');
                } catch (PDOException $e) {
                    if ($conn->inTransaction()) $conn->rollBack();
                    error_log('[cafe_net_viet] xoa mon loi: ' . $e->getMessage());
                    flash('error', 'Lỗi hệ thống, chưa xóa được món. Vui lòng thử lại.');
                }
            }
        }
        header('Location: thuc_don.php');
        exit;
    }

    // ---- ẩn / hiện món nhanh (a3) ----
    if (isset($_POST['btn_an_hien'])) {
        $mon = lay_mon($conn, (int)($_POST['mon_id'] ?? 0));
        if ($mon) {
            $moi = ($mon['trang_thai'] === 'ngung_ban') ? 'dang_ban' : 'ngung_ban';
            $conn->prepare("UPDATE mon_an SET trang_thai = ? WHERE id = ?")->execute([$moi, $mon['id']]);
            ghi_log_thuc_don($conn, $mon['id'], $user_id, ($moi === 'ngung_ban' ? 'Ngừng kinh doanh ' : 'Mở bán lại ') . $mon['ten_mon']);
            flash('success', ($moi === 'ngung_ban' ? 'Đã ẩn món ' : 'Đã mở bán lại món ') . $mon['ten_mon'] . '.');
        }
        header('Location: thuc_don.php');
        exit;
    }

    // ---- thêm / sửa ----
    if (isset($_POST['btn_save_mon'])) {
        $m_id = (int)($_POST['mon_id'] ?? 0);
        $is_edit = $m_id > 0;
        $ten_mon = trim($_POST['ten_mon'] ?? '');
        $id_dm = (int)($_POST['id_danh_muc'] ?? 0);
        $gia_raw = trim($_POST['gia_ban'] ?? '');
        $trang_thai = $_POST['trang_thai'] ?? 'dang_ban';
        $old = $is_edit ? lay_mon($conn, $m_id) : null;

        // b8: kt dl (e1 k hợp lệ, e2 trùng tên)
        if ($ten_mon === '' || $id_dm <= 0 || $gia_raw === '') {
            $err = 'Vui lòng nhập đầy đủ thông tin món ăn (tên, danh mục, giá).';
        } elseif (mb_strlen($ten_mon) > 100) {
            $err = 'Tên món tối đa 100 ký tự.';
        } elseif (!ctype_digit($gia_raw) || (int)$gia_raw <= 0 || (int)$gia_raw > GIA_TOI_DA) {
            $err = 'Giá bán không hợp lệ (số nguyên dương, tối đa ' . number_format(GIA_TOI_DA, 0, ',', '.') . 'đ).';
        } elseif (!in_array($trang_thai, $ds_trang_thai, true)) {
            $err = 'Trạng thái món không hợp lệ.';
        } elseif ($is_edit && !$old) {
            $err = 'Không tìm thấy món cần sửa.';
        } else {
            $st = $conn->prepare("SELECT id FROM danh_muc WHERE id = ?");
            $st->execute([$id_dm]);
            if (!$st->fetch()) {
                $err = 'Danh mục không tồn tại.';
            } else {
                $st = $conn->prepare("SELECT id FROM mon_an WHERE ten_mon = ? AND id <> ?");
                $st->execute([$ten_mon, $m_id]);
                if ($st->fetch()) {
                    $err = 'Món đã tồn tại, vui lòng nhập tên khác.';
                }
            }
        }

        if ($err === '') {
            $gia_ban = (int)$gia_raw;
            try {
                if ($is_edit) {
                    // so sánh để ghi log đúng thay đổi
                    $thay_doi = [];
                    if ($old['ten_mon'] !== $ten_mon) $thay_doi[] = 'Đổi tên ' . $old['ten_mon'] . ' → ' . $ten_mon;
                    if ((int)$old['gia_ban'] !== $gia_ban) $thay_doi[] = 'Đổi giá ' . $ten_mon . ': ' . number_format($old['gia_ban'], 0, ',', '.') . 'đ → ' . number_format($gia_ban, 0, ',', '.') . 'đ';
                    if ((int)$old['id_danh_muc'] !== $id_dm) $thay_doi[] = 'Đổi danh mục ' . $ten_mon;
                    if ($old['trang_thai'] !== $trang_thai) {
                        $tt = ($trang_thai === 'ngung_ban') ? 'Ngừng kinh doanh' : (($trang_thai === 'het') ? 'Báo hết món' : 'Mở bán lại');
                        $thay_doi[] = $tt . ' ' . $ten_mon;
                    }

                    if (empty($thay_doi)) {
                        flash('success', 'Không có thay đổi nào để lưu.');
                    } else {
                        $conn->beginTransaction();
                        $conn->prepare("UPDATE mon_an SET ten_mon = ?, id_danh_muc = ?, gia_ban = ?, trang_thai = ? WHERE id = ?")
                             ->execute([$ten_mon, $id_dm, $gia_ban, $trang_thai, $m_id]);
                        ghi_log_thuc_don($conn, $m_id, $user_id, implode('; ', $thay_doi));
                        $conn->commit();
                        flash('success', 'Đã cập nhật món ' . $ten_mon . '.');
                    }
                } else {
                    // mã món tự sinh theo id (SP10...) nên k bao giờ trùng
                    $conn->beginTransaction();
                    $conn->prepare("INSERT INTO mon_an (ma_mon, ten_mon, id_danh_muc, gia_ban, trang_thai) VALUES (?, ?, ?, ?, ?)")
                         ->execute(['TMP' . bin2hex(random_bytes(4)), $ten_mon, $id_dm, $gia_ban, $trang_thai]);
                    $moi_id = (int)$conn->lastInsertId();
                    $conn->prepare("UPDATE mon_an SET ma_mon = ? WHERE id = ?")->execute(['SP' . str_pad((string)$moi_id, 2, '0', STR_PAD_LEFT), $moi_id]);
                    ghi_log_thuc_don($conn, $moi_id, $user_id, 'Thêm món ' . $ten_mon);
                    $conn->commit();
                    flash('success', 'Đã thêm món ' . $ten_mon . ' vào thực đơn.');
                }
                header('Location: thuc_don.php');
                exit;
            } catch (PDOException $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                error_log('[cafe_net_viet] luu mon loi: ' . $e->getMessage());
                $err = 'Lỗi hệ thống khi lưu món. Vui lòng thử lại.';
            }
        }
    }
}

// ---------------- dl hiển thị ----------------
$search = trim($_GET['search'] ?? '');
$cat_filter = (int)($_GET['cat'] ?? 0);

$sql_m = "SELECT m.*, d.ten_dm FROM mon_an m JOIN danh_muc d ON m.id_danh_muc = d.id WHERE 1=1";
$params_m = [];
if ($search !== '') {
    $sql_m .= " AND m.ten_mon LIKE ?";
    $params_m[] = '%' . $search . '%';
}
if ($cat_filter > 0) {
    $sql_m .= " AND m.id_danh_muc = ?";
    $params_m[] = $cat_filter;
}
$sql_m .= " ORDER BY m.id ASC";
$st = $conn->prepare($sql_m);
$st->execute($params_m);
$mon_ans = $st->fetchAll();

$danh_mucs = $conn->query("SELECT * FROM danh_muc ORDER BY id ASC")->fetchAll();

$lich_sus = $conn->query("
    SELECT ls.*, nv.ho_ten AS ten_nhan_vien
    FROM lich_su_thuc_don ls
    JOIN nhan_vien nv ON ls.id_nhan_vien = nv.id
    ORDER BY ls.id DESC
    LIMIT 8
")->fetchAll();

$edit_mon = isset($_GET['edit_id']) ? lay_mon($conn, (int)$_GET['edit_id']) : null;
$form = [
    'id' => $edit_mon['id'] ?? 0, 'ma_mon' => $edit_mon['ma_mon'] ?? '', 'ten_mon' => $edit_mon['ten_mon'] ?? '',
    'id_danh_muc' => $edit_mon['id_danh_muc'] ?? ($danh_mucs[0]['id'] ?? 0),
    'gia_ban' => isset($edit_mon['gia_ban']) ? (string)(int)$edit_mon['gia_ban'] : '30000',
    'trang_thai' => $edit_mon['trang_thai'] ?? 'dang_ban'
];
if ($err !== '' && isset($_POST['btn_save_mon'])) {
    $form['id'] = (int)($_POST['mon_id'] ?? 0);
    $form['ten_mon'] = $_POST['ten_mon'] ?? '';
    $form['id_danh_muc'] = (int)($_POST['id_danh_muc'] ?? 0);
    $form['gia_ban'] = $_POST['gia_ban'] ?? '';
    $form['trang_thai'] = $_POST['trang_thai'] ?? 'dang_ban';
    if ($form['id'] > 0) {
        $m_form = lay_mon($conn, $form['id']);
        $form['ma_mon'] = $m_form['ma_mon'] ?? '';
    }
}
$dang_sua = $form['id'] > 0;

$top_bar_extra = '<a href="thuc_don.php#form_mon" class="btn btn-primary btn-sm">+ Thêm món mới</a>';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($err !== ''): ?>
    <div class="alert alert-danger"><?php echo esc($err); ?></div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1.6fr 1fr; gap: 24px;">
    <!-- trái: bảng thực đơn -->
    <div>
        <div class="card" style="padding: 14px; margin-bottom: 16px;">
            <form method="GET" action="" style="display: flex; gap: 12px;">
                <input type="text" name="search" class="form-control" placeholder="Tìm theo tên món..." value="<?php echo esc($search); ?>">
                <select name="cat" class="form-control" style="width: 180px;" onchange="this.form.submit()">
                    <option value="0">Tất cả danh mục</option>
                    <?php foreach ($danh_mucs as $dm): ?>
                        <option value="<?php echo (int)$dm['id']; ?>" <?php echo ($cat_filter == $dm['id']) ? 'selected' : ''; ?>>
                            <?php echo esc($dm['ten_dm']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm" style="padding: 0 16px;">Lọc</button>
            </form>
        </div>

        <div class="card" style="padding: 0; overflow: hidden;">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Tên món</th>
                            <th>Danh mục</th>
                            <th style="text-align: right;">Giá bán</th>
                            <th style="text-align: center;">Trạng thái</th>
                            <th style="text-align: center;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($mon_ans)): ?>
                            <tr><td colspan="6" style="text-align: center; color: #9ca3af; padding: 30px;">Không có món nào phù hợp</td></tr>
                        <?php endif; ?>
                        <?php foreach ($mon_ans as $m): ?>
                            <tr>
                                <td style="font-weight: 700; color: #15382b;"><?php echo esc($m['ma_mon']); ?></td>
                                <td style="font-weight: 600;"><?php echo esc($m['ten_mon']); ?></td>
                                <td><?php echo esc($m['ten_dm']); ?></td>
                                <td style="text-align: right;"><?php echo so_tien($m['gia_ban']); ?></td>
                                <td style="text-align: center;">
                                    <?php
                                        if ($m['trang_thai'] === 'dang_ban') echo '<span class="badge badge-success">Đang bán</span>';
                                        elseif ($m['trang_thai'] === 'het') echo '<span class="badge badge-warning">Hết</span>';
                                        else echo '<span class="badge badge-gray">Ngừng bán</span>';
                                    ?>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <a href="thuc_don.php?edit_id=<?php echo (int)$m['id']; ?>#form_mon" class="link-btn" style="color: #15382b;">Sửa</a>
                                    <form method="POST" action="" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="mon_id" value="<?php echo (int)$m['id']; ?>">
                                        <button type="submit" name="btn_an_hien" class="link-btn" style="color: #b45309;">
                                            <?php echo ($m['trang_thai'] === 'ngung_ban') ? 'Hiện' : 'Ẩn'; ?>
                                        </button>
                                    </form>
                                    <form method="POST" action="" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="mon_id" value="<?php echo (int)$m['id']; ?>">
                                        <button type="submit" name="btn_xoa_mon" class="link-btn" style="color: #dc2626;"
                                                onclick="return confirm('Bạn có chắc muốn xóa món này?')">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- phải: form thêm / sửa và lịch sử -->
    <div>
        <div class="card" id="form_mon">
            <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px;">
                <?php echo $dang_sua ? ('Sửa món · ' . esc($form['ma_mon'])) : 'Thêm món mới'; ?>
            </h3>

            <form method="POST" action="thuc_don.php">
                <?php echo csrf_field(); ?>
                <?php if ($dang_sua): ?>
                    <input type="hidden" name="mon_id" value="<?php echo (int)$form['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label">Tên món</label>
                    <input type="text" name="ten_mon" class="form-control" maxlength="100" value="<?php echo esc($form['ten_mon']); ?>" placeholder="vd: Trà đào" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Danh mục</label>
                    <select name="id_danh_muc" class="form-control" required>
                        <?php foreach ($danh_mucs as $dm): ?>
                            <option value="<?php echo (int)$dm['id']; ?>" <?php echo ((int)$form['id_danh_muc'] === (int)$dm['id']) ? 'selected' : ''; ?>>
                                <?php echo esc($dm['ten_dm']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Giá bán (đ)</label>
                    <input type="number" name="gia_ban" class="form-control" value="<?php echo esc($form['gia_ban']); ?>" min="1000" max="<?php echo GIA_TOI_DA; ?>" step="1000" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Trạng thái</label>
                    <select name="trang_thai" class="form-control">
                        <?php foreach ($ten_trang_thai as $gt => $nhan): ?>
                            <option value="<?php echo $gt; ?>" <?php echo ($form['trang_thai'] === $gt) ? 'selected' : ''; ?>><?php echo $nhan; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" name="btn_save_mon" class="btn btn-primary" style="flex: 1;">Lưu</button>
                    <?php if ($dang_sua): ?>
                        <a href="thuc_don.php" class="btn btn-outline" style="flex: 1;">Hủy</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- lịch sử thay đổi thực đơn -->
        <div class="card">
            <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 14px;">Lịch sử thay đổi thực đơn</h3>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php if (empty($lich_sus)): ?>
                    <div style="font-size: 13px; color: #9ca3af;">Chưa có lịch sử thay đổi</div>
                <?php else: ?>
                    <?php foreach ($lich_sus as $ls): ?>
                        <div style="font-size: 12px; border-bottom: 1px solid #f3f4f6; padding-bottom: 8px;">
                            <div style="color: #6b7280; margin-bottom: 2px;">
                                <?php echo date('d/m/Y H:i', strtotime($ls['thoi_gian'])); ?> · <?php echo esc($ls['ten_nhan_vien']); ?>
                            </div>
                            <div style="color: #111827; font-weight: 600;">
                                <?php echo esc($ls['noi_dung']); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
