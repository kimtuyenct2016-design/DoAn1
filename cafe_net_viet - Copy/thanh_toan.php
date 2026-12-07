<?php
// trang tt đơn hàng và tách hóa đơn, đơn phải hthanh pc mới tt đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['thu_ngan']);
$page_title = 'Thanh toán đơn hàng';

class LoiNghiepVu extends Exception {}

$don_hang_id = isset($_GET['don_hang_id']) ? (int)$_GET['don_hang_id'] : 0;
$err = '';

// ---------- xử lý tt / tách hóa đơn trước khi in ra html ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $don_hang_id > 0) {
    csrf_check();

    // ---- xác nhận tt ----
    if (isset($_POST['btn_xac_nhan_thanh_toan'])) {
        $phuong_thuc = $_POST['phuong_thuc'] ?? '';
        try {
            if (!in_array($phuong_thuc, ['tien_mat', 'chuyen_khoan'], true)) {
                throw new LoiNghiepVu('Vui lòng chọn phương thức thanh toán.');
            }
            $conn->beginTransaction();

            $st = $conn->prepare("SELECT * FROM don_hang WHERE id = ? FOR UPDATE");
            $st->execute([$don_hang_id]);
            $dh = $st->fetch();
            if (!$dh) throw new LoiNghiepVu('Không tìm thấy đơn hàng.');
            if ($dh['trang_thai_thanh_toan'] === 'da_thanh_toan') throw new LoiNghiepVu('Đơn hàng này đã được thanh toán trước đó.');
            if ($dh['trang_thai_don'] !== 'hoan_thanh') throw new LoiNghiepVu('Đơn hàng chưa hoàn thành pha chế nên chưa thể thanh toán.');

            // tính lại tổng tiền từ bảng chi tiết cho chắc, k tin số đã lưu sẵn
            $st = $conn->prepare("SELECT COALESCE(SUM(thanh_tien), 0) FROM chi_tiet_don_hang WHERE id_don_hang = ?");
            $st->execute([$don_hang_id]);
            $tong_tien = (int)$st->fetchColumn();
            if ($tong_tien <= 0) throw new LoiNghiepVu('Đơn hàng không có món nào để thanh toán.');

            if ($phuong_thuc === 'tien_mat') {
                $khach_raw = trim((string)($_POST['tien_khach_dua'] ?? ''));
                if ($khach_raw === '' || !ctype_digit($khach_raw)) {
                    throw new LoiNghiepVu('Số tiền khách đưa không hợp lệ.');
                }
                $tien_khach_dua = (int)$khach_raw;
                if ($tien_khach_dua < $tong_tien) {
                    throw new LoiNghiepVu('Tiền khách đưa chưa đủ để thanh toán.');
                }
                $tien_thua = $tien_khach_dua - $tong_tien;
            } else {
                $tien_khach_dua = $tong_tien;
                $tien_thua = 0;
            }

            // mã hóa đơn sinh theo id: HD0040, HD0041...
            $conn->prepare("INSERT INTO hoa_don (ma_hoa_don, id_don_hang, id_nhan_vien, phuong_thuc, tong_tien, tien_khach_dua, tien_thua) VALUES (?, ?, ?, ?, ?, ?, ?)")
                 ->execute(['TMP' . bin2hex(random_bytes(6)), $don_hang_id, $_SESSION['user']['id'], $phuong_thuc, $tong_tien, $tien_khach_dua, $tien_thua]);
            $hd_id = (int)$conn->lastInsertId();
            $ma_hoa_don = 'HD' . str_pad((string)(39 + $hd_id), 4, '0', STR_PAD_LEFT);
            $conn->prepare("UPDATE hoa_don SET ma_hoa_don = ? WHERE id = ?")->execute([$ma_hoa_don, $hd_id]);

            $conn->prepare("UPDATE don_hang SET tong_tien = ?, trang_thai_thanh_toan = 'da_thanh_toan' WHERE id = ?")->execute([$tong_tien, $don_hang_id]);
            $conn->commit();

            ghi_lich_su('thanh_toan', 'Thanh toán ' . $dh['ma_don'] . ' - ' . $ma_hoa_don . ' - ' . number_format($tong_tien, 0, ',', '.') . 'đ (' . ($phuong_thuc === 'tien_mat' ? 'tiền mặt' : 'chuyển khoản') . ')');
            flash('success', 'Thanh toán thành công. Hệ thống đã xuất hóa đơn ' . $ma_hoa_don . '.');
            header('Location: hoa_don.php?id=' . $hd_id);
            exit;
        } catch (LoiNghiepVu $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $err = $e->getMessage();
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('[cafe_net_viet] thanh toan loi: ' . $e->getMessage());
            $err = 'Thanh toán không thành công. Vui lòng thực hiện lại giao dịch.'; // e2
        }
    }

    // ---- tách hóa đơn (a3) ----
    if (isset($_POST['btn_tach_hoa_don'])) {
        $tach = array_values(array_unique(array_map('intval', (array)($_POST['tach_item_id'] ?? []))));
        try {
            $conn->beginTransaction();
            $st = $conn->prepare("SELECT * FROM don_hang WHERE id = ? FOR UPDATE");
            $st->execute([$don_hang_id]);
            $dh = $st->fetch();
            if (!$dh || $dh['trang_thai_thanh_toan'] === 'da_thanh_toan' || $dh['trang_thai_don'] !== 'hoan_thanh') {
                throw new LoiNghiepVu('Chỉ tách được hóa đơn của đơn đã hoàn thành và chưa thanh toán.');
            }

            $st = $conn->prepare("SELECT id FROM chi_tiet_don_hang WHERE id_don_hang = ?");
            $st->execute([$don_hang_id]);
            $id_trong_don = array_map('intval', array_column($st->fetchAll(), 'id'));
            $tach = array_values(array_intersect($tach, $id_trong_don));

            if (count($tach) < 1 || count($tach) >= count($id_trong_don)) {
                throw new LoiNghiepVu('Vui lòng chọn ít nhất 1 món và không được chọn toàn bộ món để tách đơn.');
            }

            $conn->prepare("INSERT INTO don_hang (ma_don, id_nhan_vien, thiet_bi_nhan_mon, tong_tien, trang_thai_don, trang_thai_thanh_toan) VALUES (?, ?, ?, 0, ?, 'chua_thanh_toan')")
                 ->execute(['TMP' . bin2hex(random_bytes(6)), $_SESSION['user']['id'], $dh['thiet_bi_nhan_mon'], $dh['trang_thai_don']]);
            $new_id = (int)$conn->lastInsertId();
            $new_ma = '#0' . (120 + $new_id);
            $conn->prepare("UPDATE don_hang SET ma_don = ? WHERE id = ?")->execute([$new_ma, $new_id]);

            $ph = implode(',', array_fill(0, count($tach), '?'));
            $conn->prepare("UPDATE chi_tiet_don_hang SET id_don_hang = ? WHERE id_don_hang = ? AND id IN ($ph)")
                 ->execute(array_merge([$new_id, $don_hang_id], $tach));

            // tính lại tổng tiền cho cả 2 đơn từ chi tiết
            $conn->prepare("UPDATE don_hang d SET d.tong_tien = (SELECT COALESCE(SUM(c.thanh_tien), 0) FROM chi_tiet_don_hang c WHERE c.id_don_hang = d.id) WHERE d.id IN (?, ?)")
                 ->execute([$don_hang_id, $new_id]);
            $conn->commit();

            ghi_lich_su('tach_hoa_don', 'Tách ' . count($tach) . ' món từ ' . $dh['ma_don'] . ' sang ' . $new_ma);
            flash('success', 'Đã tách sang đơn mới ' . $new_ma . '. Bạn đang ở màn hình thanh toán của đơn vừa tách.');
            header('Location: thanh_toan.php?don_hang_id=' . $new_id);
            exit;
        } catch (LoiNghiepVu $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $err = $e->getMessage();
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('[cafe_net_viet] tach hoa don loi: ' . $e->getMessage());
            $err = 'Lỗi hệ thống, chưa tách được hóa đơn. Vui lòng thử lại.';
        }
    }
}

// ---------- chưa chọn đơn: hiện dsach đơn để tt ----------
if ($don_hang_id <= 0) {
    $page_subtitle = 'Đơn đã pha chế xong và chưa thanh toán';
    $cho_tt = $conn->query("SELECT d.*, nv.ho_ten AS ten_nhan_vien FROM don_hang d JOIN nhan_vien nv ON d.id_nhan_vien = nv.id
                            WHERE d.trang_thai_don = 'hoan_thanh' AND d.trang_thai_thanh_toan = 'chua_thanh_toan' ORDER BY d.id ASC")->fetchAll();
    $dang_lam = $conn->query("SELECT d.*, nv.ho_ten AS ten_nhan_vien FROM don_hang d JOIN nhan_vien nv ON d.id_nhan_vien = nv.id
                              WHERE d.trang_thai_don IN ('cho_xu_ly', 'dang_pha_che') AND d.trang_thai_thanh_toan = 'chua_thanh_toan' ORDER BY d.id ASC")->fetchAll();
    require_once __DIR__ . '/includes/header.php';
    ?>
    <?php if ($err !== ''): ?><div class="alert alert-danger"><?php echo esc($err); ?></div><?php endif; ?>

    <div class="card" style="padding: 0; overflow: hidden;">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; font-weight: 700; font-size: 15px;">Đơn chờ thanh toán (<?php echo count($cho_tt); ?>)</div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Mã đơn</th><th>Giờ tạo</th><th>Thiết bị</th><th>Thu ngân</th><th style="text-align: right;">Tổng tiền</th><th style="text-align: center;">Thao tác</th></tr></thead>
                <tbody>
                    <?php if (empty($cho_tt)): ?>
                        <tr><td colspan="6" style="text-align: center; color: #9ca3af; padding: 30px;">Chưa có đơn nào chờ thanh toán</td></tr>
                    <?php endif; ?>
                    <?php foreach ($cho_tt as $d): ?>
                        <tr>
                            <td style="font-weight: 700; color: #15382b;"><?php echo esc($d['ma_don']); ?></td>
                            <td><?php echo date('H:i', strtotime($d['thoi_gian_tao'])); ?></td>
                            <td>Số <?php echo esc($d['thiet_bi_nhan_mon']); ?></td>
                            <td><?php echo esc($d['ten_nhan_vien']); ?></td>
                            <td style="text-align: right; font-weight: 600;"><?php echo so_tien($d['tong_tien']); ?></td>
                            <td style="text-align: center;"><a href="thanh_toan.php?don_hang_id=<?php echo (int)$d['id']; ?>" class="btn btn-primary btn-sm">Thanh toán</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="padding: 0; overflow: hidden;">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; font-weight: 700; font-size: 15px;">Đơn đang pha chế - chưa thể thanh toán (<?php echo count($dang_lam); ?>)</div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Mã đơn</th><th>Giờ tạo</th><th>Thiết bị</th><th style="text-align: right;">Tổng tiền</th><th style="text-align: center;">Trạng thái</th></tr></thead>
                <tbody>
                    <?php if (empty($dang_lam)): ?>
                        <tr><td colspan="5" style="text-align: center; color: #9ca3af; padding: 30px;">Không có đơn nào đang pha chế</td></tr>
                    <?php endif; ?>
                    <?php foreach ($dang_lam as $d): ?>
                        <tr>
                            <td style="font-weight: 700; color: #15382b;"><?php echo esc($d['ma_don']); ?></td>
                            <td><?php echo date('H:i', strtotime($d['thoi_gian_tao'])); ?></td>
                            <td>Số <?php echo esc($d['thiet_bi_nhan_mon']); ?></td>
                            <td style="text-align: right; font-weight: 600;"><?php echo so_tien($d['tong_tien']); ?></td>
                            <td style="text-align: center;">
                                <?php echo ($d['trang_thai_don'] === 'cho_xu_ly') ? '<span class="badge badge-gray">Chờ xử lý</span>' : '<span class="badge badge-warning">Đang pha chế</span>'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// ---------- đã chọn đơn: kt điều kiện rồi hiện mh tt ----------
$st = $conn->prepare("SELECT d.*, nv.ho_ten AS ten_nhan_vien FROM don_hang d JOIN nhan_vien nv ON d.id_nhan_vien = nv.id WHERE d.id = ?");
$st->execute([$don_hang_id]);
$don_hang = $st->fetch();

if (!$don_hang) {
    flash('error', 'Không tìm thấy đơn hàng.');
    header('Location: thanh_toan.php');
    exit;
}
if ($don_hang['trang_thai_thanh_toan'] === 'da_thanh_toan') {
    $st = $conn->prepare("SELECT id FROM hoa_don WHERE id_don_hang = ?");
    $st->execute([$don_hang_id]);
    $hd_co = $st->fetch();
    flash('success', 'Đơn ' . $don_hang['ma_don'] . ' đã được thanh toán.');
    header('Location: ' . ($hd_co ? 'hoa_don.php?id=' . $hd_co['id'] : 'thanh_toan.php'));
    exit;
}
if ($don_hang['trang_thai_don'] === 'da_huy') {
    flash('error', 'Đơn ' . $don_hang['ma_don'] . ' đã bị hủy, không thể thanh toán.');
    header('Location: thanh_toan.php');
    exit;
}
if ($don_hang['trang_thai_don'] !== 'hoan_thanh') {
    flash('error', 'Đơn ' . $don_hang['ma_don'] . ' chưa hoàn thành pha chế nên chưa thể thanh toán.');
    header('Location: thanh_toan.php');
    exit;
}

$st = $conn->prepare("SELECT ct.*, m.ten_mon FROM chi_tiet_don_hang ct JOIN mon_an m ON ct.id_mon = m.id WHERE ct.id_don_hang = ? ORDER BY ct.id");
$st->execute([$don_hang_id]);
$items = $st->fetchAll();
$tong_hien_thi = 0;
foreach ($items as $it) $tong_hien_thi += (int)$it['thanh_tien'];

$page_subtitle = 'Thiết bị nhận món ' . $don_hang['thiet_bi_nhan_mon'] . ' · Thu ngân: ' . $don_hang['ten_nhan_vien'];
$top_bar_extra = '<div style="display: flex; gap: 8px;">'
    . '<span class="badge badge-success">Hoàn thành pha chế</span>'
    . '<span class="badge badge-danger">Hóa đơn: chưa thanh toán</span></div>';

require_once __DIR__ . '/includes/header.php';
?>

<div style="margin-bottom: 16px;">
    <a href="thanh_toan.php" class="btn btn-outline btn-sm">← Danh sách chờ thanh toán</a>
</div>

<?php if ($err !== ''): ?>
    <div class="alert alert-danger"><?php echo esc($err); ?></div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 24px;">
    <!-- trái: chi tiết đơn hàng -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 16px; font-weight: 700;">Chi tiết đơn hàng <?php echo esc($don_hang['ma_don']); ?></h3>
            <?php if (count($items) > 1): ?>
                <button type="button" class="btn btn-outline btn-sm" onclick="toggleSplitModal()">Tách hóa đơn</button>
            <?php endif; ?>
        </div>

        <table class="table">
            <thead>
                <tr>
                    <th>Món</th>
                    <th style="text-align: center;">SL</th>
                    <th style="text-align: right;">Đơn giá</th>
                    <th style="text-align: right;">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <strong><?php echo esc($it['ten_mon']); ?></strong>
                            <?php if ($it['ghi_chu'] !== ''): ?>
                                <div style="font-size: 11px; color: #b45309;"><?php echo esc($it['ghi_chu']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center;"><?php echo (int)$it['so_luong']; ?></td>
                        <td style="text-align: right;"><?php echo so_tien($it['don_gia']); ?></td>
                        <td style="text-align: right; font-weight: 600;"><?php echo so_tien($it['thanh_tien']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top: 24px; padding-top: 16px; border-top: 2px dashed #e5e7eb; display: flex; justify-content: space-between; align-items: center;">
            <span style="font-size: 16px; font-weight: 600;">Tổng tiền:</span>
            <span style="font-size: 24px; font-weight: 800; color: #15382b;"><?php echo so_tien($tong_hien_thi); ?></span>
        </div>
    </div>

    <!-- phải: phương thức tt -->
    <div class="card">
        <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px;">Phương thức thanh toán</h3>

        <form method="POST" action="thanh_toan.php?don_hang_id=<?php echo $don_hang_id; ?>">
            <?php echo csrf_field(); ?>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px;">
                <label style="cursor: pointer;">
                    <input type="radio" name="phuong_thuc" value="tien_mat" checked onchange="togglePaymentMethod('tien_mat')" style="display: none;">
                    <div id="btn_pt_tien_mat" class="btn btn-outline" style="width: 100%; border-color: #15382b; background: #e8f5e9; font-weight: 700;">Tiền mặt</div>
                </label>
                <label style="cursor: pointer;">
                    <input type="radio" name="phuong_thuc" value="chuyen_khoan" onchange="togglePaymentMethod('chuyen_khoan')" style="display: none;">
                    <div id="btn_pt_chuyen_khoan" class="btn btn-outline" style="width: 100%;">Chuyển khoản</div>
                </label>
            </div>

            <!-- khu vực tiền mặt -->
            <div id="box_tien_mat">
                <div class="form-group">
                    <label class="form-label">Tiền khách đưa (VNĐ)</label>
                    <input type="number" id="input_tien_khach" name="tien_khach_dua" class="form-control"
                           value="<?php echo $tong_hien_thi; ?>" min="<?php echo $tong_hien_thi; ?>" step="1000" oninput="calculateChange()">
                </div>

                <div style="background: #f9fafb; border-radius: 8px; padding: 14px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-size: 13px; font-weight: 600; color: #4b5563;">Tiền thừa trả khách:</span>
                    <span id="lbl_tien_thua" style="font-size: 18px; font-weight: 800; color: #15382b;">0đ</span>
                </div>
            </div>

            <!-- khu vực chuyển khoản qr -->
            <div id="box_chuyen_khoan" style="display: none; text-align: center; margin-bottom: 20px; padding: 14px; background: #f9fafb; border-radius: 8px;">
                <div style="font-size: 13px; color: #4b5563; margin-bottom: 8px;">Quét mã VietQR để thanh toán:</div>
                <img src="https://api.vietqr.io/image/<?php echo esc(QR_NGAN_HANG . '-' . QR_SO_TAI_KHOAN); ?>-compact2.jpg?amount=<?php echo $tong_hien_thi; ?>&addInfo=<?php echo urlencode($don_hang['ma_don']); ?>"
                     alt="VietQR" style="max-width: 180px; border-radius: 8px; border: 1px solid #d1d5db;">
                <div style="font-size: 12px; color: #6b7280; margin-top: 8px;">Chỉ bấm xác nhận khi đã thấy tiền về tài khoản.</div>
            </div>

            <button type="submit" name="btn_xac_nhan_thanh_toan" class="btn btn-primary" style="width: 100%; padding: 14px; font-size: 15px;">
                Xác nhận thanh toán & xuất hóa đơn
            </button>
        </form>

        <div style="font-size: 12px; color: #6b7280; margin-top: 20px; line-height: 1.5; border-top: 1px solid #e5e7eb; padding-top: 14px;">
            Sau khi thanh toán, trạng thái hóa đơn đổi thành "Đã thanh toán" và hệ thống tự tạo hóa đơn.
        </div>
    </div>
</div>

<!-- modal tách hóa đơn -->
<div class="modal-overlay" id="split_modal">
    <div class="keypad-modal" style="width: 440px;">
        <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;">Tách hóa đơn mới</h3>
        <p style="font-size: 13px; color: #6b7280; margin-bottom: 16px;">Chọn các món muốn tách sang hóa đơn mới:</p>

        <form method="POST" action="thanh_toan.php?don_hang_id=<?php echo $don_hang_id; ?>">
            <?php echo csrf_field(); ?>
            <div style="max-height: 220px; overflow-y: auto; margin-bottom: 16px;">
                <?php foreach ($items as $it): ?>
                    <label style="display: flex; align-items: center; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f3f4f6; cursor: pointer;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="tach_item_id[]" value="<?php echo (int)$it['id']; ?>">
                            <span style="font-size: 13px; font-weight: 600;"><?php echo esc($it['ten_mon']); ?> (x<?php echo (int)$it['so_luong']; ?>)</span>
                        </div>
                        <span style="font-size: 13px;"><?php echo so_tien($it['thanh_tien']); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="toggleSplitModal()">Hủy</button>
                <button type="submit" name="btn_tach_hoa_don" class="btn btn-primary">Tách đơn ngay</button>
            </div>
        </form>
    </div>
</div>

<script>
var tongTien = <?php echo $tong_hien_thi; ?>;

function calculateChange() {
    var tienKhach = parseFloat(document.getElementById('input_tien_khach').value) || 0;
    var tienThua = tienKhach - tongTien;
    if (tienThua < 0) tienThua = 0;
    document.getElementById('lbl_tien_thua').innerText = tienThua.toLocaleString('vi-VN') + 'đ';
}

function setPt(btn, on) {
    btn.style.borderColor = on ? '#15382b' : '#d1d5db';
    btn.style.background = on ? '#e8f5e9' : 'transparent';
    btn.style.fontWeight = on ? '700' : 'normal';
}

function togglePaymentMethod(method) {
    var tienMat = (method === 'tien_mat');
    setPt(document.getElementById('btn_pt_tien_mat'), tienMat);
    setPt(document.getElementById('btn_pt_chuyen_khoan'), !tienMat);
    document.getElementById('box_tien_mat').style.display = tienMat ? 'block' : 'none';
    document.getElementById('box_chuyen_khoan').style.display = tienMat ? 'none' : 'block';
    if (tienMat) calculateChange();
}

function toggleSplitModal() {
    document.getElementById('split_modal').classList.toggle('show');
}

calculateChange();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
