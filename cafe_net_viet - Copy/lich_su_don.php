<?php
// trang tra cứu lịch sử đơn hàng, ql và tn đều xem đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['thu_ngan', 'quan_ly']);
$la_thu_ngan = ($_SESSION['user']['vai_tro'] === 'thu_ngan');

$page_title = 'Lịch sử đơn hàng';
$page_subtitle = 'Tra cứu theo ngày, trạng thái, thanh toán, mã đơn · bấm một dòng để xem chi tiết';

// ---------- bộ lọc ----------
$ngay_ok = function ($s) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) !== false; };
$tu_ngay = trim($_GET['tu_ngay'] ?? '');
$den_ngay = trim($_GET['den_ngay'] ?? '');
$trang_thai = $_GET['trang_thai'] ?? '';
$tt_tien = $_GET['thanh_toan'] ?? '';
$ma_don = trim($_GET['ma_don'] ?? '');
if (!$ngay_ok($tu_ngay)) $tu_ngay = '';
if (!$ngay_ok($den_ngay)) $den_ngay = '';
if (!in_array($trang_thai, ['cho_xu_ly', 'dang_pha_che', 'hoan_thanh', 'da_huy'], true)) $trang_thai = '';
if (!in_array($tt_tien, ['chua', 'da'], true)) $tt_tien = '';

$loi_loc = '';
if ($tu_ngay !== '' && $den_ngay !== '' && $tu_ngay > $den_ngay) {
    $loi_loc = 'Khoảng ngày không hợp lệ: "Từ ngày" phải trước hoặc bằng "Đến ngày".';
    $tu_ngay = $den_ngay = '';
}

$loc_query = http_build_query(array_filter([
    'tu_ngay' => $tu_ngay, 'den_ngay' => $den_ngay, 'trang_thai' => $trang_thai, 'thanh_toan' => $tt_tien, 'ma_don' => $ma_don,
], function ($v) { return $v !== ''; }));

// ---------- hủy đơn (chỉ tn, đơn chưa tt và chưa xong) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_huy_don'])) {
    csrf_check();
    check_role(['thu_ngan']);
    $id = (int)($_POST['don_id'] ?? 0);
    try {
        $conn->beginTransaction();
        $st = $conn->prepare("SELECT * FROM don_hang WHERE id = ? FOR UPDATE");
        $st->execute([$id]);
        $dh = $st->fetch();
        if (!$dh) throw new RuntimeException('Không tìm thấy đơn hàng.');
        if ($dh['trang_thai_thanh_toan'] === 'da_thanh_toan') throw new RuntimeException('Đơn đã thanh toán, không thể hủy.');
        if (!in_array($dh['trang_thai_don'], ['cho_xu_ly', 'dang_pha_che'], true)) throw new RuntimeException('Chỉ hủy được đơn đang chờ xử lý hoặc đang pha chế.');

        $conn->prepare("UPDATE don_hang SET trang_thai_don = 'da_huy' WHERE id = ?")->execute([$id]);
        $conn->prepare("UPDATE thiet_bi_nhan_mon SET trang_thai = 'san_sang' WHERE ma_thiet_bi = ? AND trang_thai = 'dang_dung'")->execute([$dh['thiet_bi_nhan_mon']]);
        $conn->commit();
        ghi_lich_su('huy_don', 'Hủy đơn ' . $dh['ma_don']);
        flash('success', 'Đã hủy đơn ' . $dh['ma_don'] . ' và trả thiết bị nhận món số ' . $dh['thiet_bi_nhan_mon'] . '.');
    } catch (RuntimeException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        flash('error', $e->getMessage());
    } catch (PDOException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('[cafe_net_viet] huy don loi: ' . $e->getMessage());
        flash('error', 'Lỗi hệ thống, chưa hủy được đơn.');
    }
    header('Location: lich_su_don.php?' . $loc_query . ($loc_query ? '&' : '') . 'view_id=' . $id);
    exit;
}

// ---------- truy vấn có phân trang ----------
$where = " WHERE 1=1";
$params = [];
if ($tu_ngay !== '')  { $where .= " AND DATE(d.thoi_gian_tao) >= ?"; $params[] = $tu_ngay; }
if ($den_ngay !== '') { $where .= " AND DATE(d.thoi_gian_tao) <= ?"; $params[] = $den_ngay; }
if ($trang_thai !== '') { $where .= " AND d.trang_thai_don = ?"; $params[] = $trang_thai; }
if ($tt_tien === 'da')   $where .= " AND d.trang_thai_thanh_toan = 'da_thanh_toan'";
if ($tt_tien === 'chua') $where .= " AND d.trang_thai_thanh_toan = 'chua_thanh_toan'";
if ($ma_don !== '') {
    // escape ký tự đặc biệt của like
    $where .= " AND d.ma_don LIKE ?";
    $params[] = '%' . addcslashes($ma_don, '%_\\') . '%';
}

$per_page = 10;
$st = $conn->prepare("SELECT COUNT(*) FROM don_hang d" . $where);
$st->execute($params);
$tong_don = (int)$st->fetchColumn();
$tong_trang = max(1, (int)ceil($tong_don / $per_page));
$trang = min(max(1, (int)($_GET['trang'] ?? 1)), $tong_trang);
$offset = ($trang - 1) * $per_page;

$st = $conn->prepare("SELECT d.*, nv.ho_ten AS ten_nhan_vien FROM don_hang d JOIN nhan_vien nv ON d.id_nhan_vien = nv.id"
    . $where . " ORDER BY d.id DESC LIMIT $per_page OFFSET $offset");
$st->execute($params);
$don_hangs = $st->fetchAll();

// ---------- đơn đang xem chi tiết ----------
$selected_id = isset($_GET['view_id']) ? (int)$_GET['view_id'] : (count($don_hangs) > 0 ? (int)$don_hangs[0]['id'] : 0);
$detail_order = null;
$detail_items = [];
$hoa_don_id = 0;
if ($selected_id > 0) {
    $st = $conn->prepare("SELECT d.*, nv.ho_ten AS ten_nhan_vien FROM don_hang d JOIN nhan_vien nv ON d.id_nhan_vien = nv.id WHERE d.id = ?");
    $st->execute([$selected_id]);
    $detail_order = $st->fetch();
    if ($detail_order) {
        $st = $conn->prepare("SELECT ct.*, m.ten_mon, m.trang_thai AS trang_thai_mon FROM chi_tiet_don_hang ct JOIN mon_an m ON ct.id_mon = m.id WHERE ct.id_don_hang = ? ORDER BY ct.id");
        $st->execute([$selected_id]);
        $detail_items = $st->fetchAll();
        $st = $conn->prepare("SELECT id FROM hoa_don WHERE id_don_hang = ?");
        $st->execute([$selected_id]);
        $hoa_don_id = (int)$st->fetchColumn();
    }
}

$ten_tt_don = ['cho_xu_ly' => ['Chờ xử lý', 'badge-gray'], 'dang_pha_che' => ['Đang pha chế', 'badge-warning'], 'hoan_thanh' => ['Hoàn thành', 'badge-success'], 'da_huy' => ['Đã hủy', 'badge-danger']];

function link_trang($n, $loc_query) {
    return 'lich_su_don.php?' . $loc_query . ($loc_query ? '&' : '') . 'trang=' . $n;
}

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($loi_loc !== ''): ?><div class="alert alert-danger"><?php echo esc($loi_loc); ?></div><?php endif; ?>

<!-- bộ lọc tìm kiếm -->
<div class="card no-print" style="padding: 16px;">
    <form method="GET" action="lich_su_don.php" style="display: flex; gap: 14px; flex-wrap: wrap; align-items: flex-end;">
        <div style="flex: 1; min-width: 130px;">
            <label class="form-label" style="font-size: 12px;">Từ ngày</label>
            <input type="date" name="tu_ngay" class="form-control" value="<?php echo esc($tu_ngay); ?>">
        </div>
        <div style="flex: 1; min-width: 130px;">
            <label class="form-label" style="font-size: 12px;">Đến ngày</label>
            <input type="date" name="den_ngay" class="form-control" value="<?php echo esc($den_ngay); ?>">
        </div>
        <div style="flex: 1; min-width: 130px;">
            <label class="form-label" style="font-size: 12px;">Trạng thái đơn</label>
            <select name="trang_thai" class="form-control">
                <option value="">Tất cả</option>
                <?php foreach ($ten_tt_don as $k => $v): ?>
                    <option value="<?php echo $k; ?>" <?php echo $trang_thai === $k ? 'selected' : ''; ?>><?php echo $v[0]; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 1; min-width: 130px;">
            <label class="form-label" style="font-size: 12px;">Thanh toán</label>
            <select name="thanh_toan" class="form-control">
                <option value="">Tất cả</option>
                <option value="da" <?php echo $tt_tien === 'da' ? 'selected' : ''; ?>>Đã thanh toán</option>
                <option value="chua" <?php echo $tt_tien === 'chua' ? 'selected' : ''; ?>>Chưa thanh toán</option>
            </select>
        </div>
        <div style="flex: 1.3; min-width: 150px;">
            <label class="form-label" style="font-size: 12px;">Mã đơn</label>
            <input type="text" name="ma_don" class="form-control" maxlength="20" placeholder="Tìm mã đơn..." value="<?php echo esc($ma_don); ?>">
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="submit" class="btn btn-primary" style="padding: 10px 22px;">Lọc</button>
            <a href="lich_su_don.php" class="btn btn-outline" style="padding: 10px 16px;">Xóa lọc</a>
        </div>
    </form>
</div>

<div style="display: grid; grid-template-columns: 1.6fr 1fr; gap: 24px;">
    <!-- dsach đơn hàng -->
    <div class="card no-print" style="padding: 0; overflow: hidden;">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Thời gian</th>
                        <th>Nhân viên</th>
                        <th style="text-align: right;">Tổng tiền</th>
                        <th style="text-align: center;">Trạng thái</th>
                        <th style="text-align: center;">Thanh toán</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($don_hangs)): ?>
                        <tr><td colspan="6" style="text-align: center; color: #9ca3af; padding: 30px;">Không có đơn hàng</td></tr>
                    <?php endif; ?>
                    <?php foreach ($don_hangs as $dh): ?>
                        <?php $active = ($detail_order && (int)$detail_order['id'] === (int)$dh['id']); ?>
                        <tr style="cursor: pointer; <?php echo $active ? 'background-color: #ecfdf5;' : ''; ?>"
                            onclick="window.location='lich_su_don.php?<?php echo esc($loc_query . ($loc_query ? '&' : '') . 'trang=' . $trang . '&view_id=' . (int)$dh['id']); ?>'">
                            <td style="font-weight: 700; color: #15382b;"><?php echo esc($dh['ma_don']); ?></td>
                            <td><?php echo date('d/m H:i', strtotime($dh['thoi_gian_tao'])); ?></td>
                            <td><?php echo esc($dh['ten_nhan_vien']); ?></td>
                            <td style="text-align: right; font-weight: 600;"><?php echo so_tien($dh['tong_tien']); ?></td>
                            <td style="text-align: center;"><span class="badge <?php echo $ten_tt_don[$dh['trang_thai_don']][1]; ?>"><?php echo $ten_tt_don[$dh['trang_thai_don']][0]; ?></span></td>
                            <td style="text-align: center;">
                                <?php if ($dh['trang_thai_thanh_toan'] === 'da_thanh_toan'): ?>
                                    <span style="color: #065f46; font-size: 12px; font-weight: 600;">Đã thanh toán</span>
                                <?php elseif ($dh['trang_thai_don'] === 'da_huy'): ?>
                                    <span style="color: #6b7280; font-size: 12px;">—</span>
                                <?php else: ?>
                                    <span style="color: #991b1b; font-size: 12px; font-weight: 600;">Chưa thanh toán</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="pager-bar">
            <span>Tổng <?php echo $tong_don; ?> đơn · trang <?php echo $trang; ?>/<?php echo $tong_trang; ?></span>
            <span style="display: flex; gap: 8px;">
                <?php if ($trang > 1): ?><a class="btn btn-outline btn-sm" href="<?php echo esc(link_trang($trang - 1, $loc_query)); ?>">‹ Trước</a><?php endif; ?>
                <?php if ($trang < $tong_trang): ?><a class="btn btn-outline btn-sm" href="<?php echo esc(link_trang($trang + 1, $loc_query)); ?>">Sau ›</a><?php endif; ?>
            </span>
        </div>
    </div>

    <!-- chi tiết đơn đang xem -->
    <div>
        <?php if ($detail_order): ?>
            <?php $d = $detail_order; ?>
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                    <h3 style="font-size: 17px; font-weight: 800; color: #111827;">Đơn <?php echo esc($d['ma_don']); ?></h3>
                    <span class="badge <?php echo $ten_tt_don[$d['trang_thai_don']][1]; ?>"><?php echo $ten_tt_don[$d['trang_thai_don']][0]; ?></span>
                </div>

                <div style="font-size: 12px; color: #6b7280; line-height: 1.8; margin-bottom: 16px; border-bottom: 1px solid #f3f4f6; padding-bottom: 12px;">
                    <div><strong>Giờ tạo:</strong> <?php echo date('d/m/Y H:i', strtotime($d['thoi_gian_tao'])); ?></div>
                    <div><strong>Nhân viên:</strong> <?php echo esc($d['ten_nhan_vien']); ?></div>
                    <div><strong>Thiết bị nhận món:</strong> Số <?php echo esc($d['thiet_bi_nhan_mon']); ?></div>
                    <div><strong>Thanh toán:</strong> <?php echo $d['trang_thai_thanh_toan'] === 'da_thanh_toan' ? 'Đã thanh toán' : 'Chưa thanh toán'; ?></div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 18px;">
                    <?php foreach ($detail_items as $it): ?>
                        <div style="display: flex; justify-content: space-between; font-size: 13px;">
                            <div>
                                <span style="font-weight: 700;"><?php echo (int)$it['so_luong']; ?>×</span> <?php echo esc($it['ten_mon']); ?>
                                <?php if ($it['ghi_chu'] !== ''): ?><div style="font-size: 11px; color: #b45309;"><?php echo esc($it['ghi_chu']); ?></div><?php endif; ?>
                                <?php if ($it['trang_thai_mon'] === 'het' && in_array($d['trang_thai_don'], ['cho_xu_ly', 'dang_pha_che'], true)): ?>
                                    <div style="font-size: 11px; color: #b91c1c; font-weight: 600;">Món này hiện đang hết nguyên liệu</div>
                                <?php endif; ?>
                            </div>
                            <span style="font-weight: 600;"><?php echo so_tien($it['thanh_tien']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 14px; border-top: 2px dashed #e5e7eb; margin-bottom: 20px;">
                    <span style="font-weight: 600;">Tổng tiền:</span>
                    <span style="font-size: 20px; font-weight: 800; color: #15382b;"><?php echo so_tien($d['tong_tien']); ?></span>
                </div>

                <div class="no-print" style="display: flex; flex-direction: column; gap: 8px;">
                    <?php if ($hoa_don_id > 0): ?>
                        <a href="hoa_don.php?id=<?php echo $hoa_don_id; ?>" class="btn btn-primary" style="width: 100%;">Xem / in hóa đơn</a>
                    <?php endif; ?>

                    <?php if ($la_thu_ngan && $d['trang_thai_don'] === 'hoan_thanh' && $d['trang_thai_thanh_toan'] === 'chua_thanh_toan'): ?>
                        <a href="thanh_toan.php?don_hang_id=<?php echo (int)$d['id']; ?>" class="btn btn-primary" style="width: 100%;">Thanh toán đơn này</a>
                    <?php endif; ?>

                    <?php if ($la_thu_ngan && in_array($d['trang_thai_don'], ['cho_xu_ly', 'dang_pha_che'], true) && $d['trang_thai_thanh_toan'] === 'chua_thanh_toan'): ?>
                        <form method="POST" action="lich_su_don.php" onsubmit="return confirm('Hủy đơn <?php echo esc($d['ma_don']); ?>? Thiết bị nhận món sẽ được trả về trạng thái sẵn sàng.');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="don_id" value="<?php echo (int)$d['id']; ?>">
                            <button type="submit" name="btn_huy_don" class="btn btn-outline" style="width: 100%; color: #b91c1c; border-color: #fca5a5;">Hủy đơn</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card" style="text-align: center; color: #9ca3af; padding: 40px;">Chọn một đơn hàng để xem chi tiết</div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
