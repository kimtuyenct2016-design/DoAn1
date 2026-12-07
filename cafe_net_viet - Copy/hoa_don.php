<?php
// trang in hóa đơn cho khách sau khi tt xong
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['thu_ngan', 'quan_ly']);
$page_title = 'Hóa đơn';

$hd_id = (int)($_GET['id'] ?? 0);
$dh_id = (int)($_GET['don_hang_id'] ?? 0);

$sql = "SELECT hd.*, d.ma_don, d.thiet_bi_nhan_mon, d.thoi_gian_tao, nv.ho_ten AS thu_ngan, nvd.ho_ten AS nguoi_tao_don
        FROM hoa_don hd
        JOIN don_hang d ON hd.id_don_hang = d.id
        JOIN nhan_vien nv ON hd.id_nhan_vien = nv.id
        JOIN nhan_vien nvd ON d.id_nhan_vien = nvd.id
        WHERE " . ($hd_id > 0 ? "hd.id = ?" : "hd.id_don_hang = ?");
$st = $conn->prepare($sql);
$st->execute([$hd_id > 0 ? $hd_id : $dh_id]);
$hd = $st->fetch();

if (!$hd) {
    flash('error', 'Không tìm thấy hóa đơn. Đơn hàng có thể chưa được thanh toán.');
    header('Location: lich_su_don.php');
    exit;
}

$st = $conn->prepare("SELECT ct.*, m.ten_mon FROM chi_tiet_don_hang ct JOIN mon_an m ON ct.id_mon = m.id WHERE ct.id_don_hang = ? ORDER BY ct.id");
$st->execute([$hd['id_don_hang']]);
$items = $st->fetchAll();

$page_subtitle = 'Hóa đơn ' . $hd['ma_hoa_don'] . ' · đơn ' . $hd['ma_don'];
$quay_lai = ($cur_user_vai_tro = $_SESSION['user']['vai_tro']) === 'quan_ly' ? 'bao_cao.php' : 'lich_su_don.php';
require_once __DIR__ . '/includes/header.php';
?>

<div class="no-print" style="margin-bottom: 16px; display: flex; gap: 10px;">
    <a href="<?php echo $quay_lai; ?>" class="btn btn-outline btn-sm">← Quay lại</a>
    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">In hóa đơn</button>
</div>

<div class="card invoice-sheet">
    <div style="text-align: center; margin-bottom: 14px;">
        <div style="font-size: 20px; font-weight: 800; color: #15382b;">CÀ PHÊ NÉT VIỆT</div>
        <div style="font-size: 12px; color: #6b7280;">HÓA ĐƠN THANH TOÁN</div>
    </div>

    <div style="font-size: 12px; color: #4b5563; line-height: 1.8; border-bottom: 1px dashed #d1d5db; padding-bottom: 10px; margin-bottom: 10px;">
        <div><strong>Mã hóa đơn:</strong> <?php echo esc($hd['ma_hoa_don']); ?></div>
        <div><strong>Mã đơn:</strong> <?php echo esc($hd['ma_don']); ?> · Thiết bị nhận món số <?php echo esc($hd['thiet_bi_nhan_mon']); ?></div>
        <div><strong>Giờ tạo đơn:</strong> <?php echo date('d/m/Y H:i', strtotime($hd['thoi_gian_tao'])); ?></div>
        <div><strong>Giờ thanh toán:</strong> <?php echo date('d/m/Y H:i', strtotime($hd['thoi_gian_thanh_toan'])); ?></div>
        <div><strong>Thu ngân:</strong> <?php echo esc($hd['thu_ngan']); ?></div>
    </div>

    <table class="table" style="font-size: 13px;">
        <thead>
            <tr><th>Món</th><th style="text-align: center;">SL</th><th style="text-align: right;">Đơn giá</th><th style="text-align: right;">Thành tiền</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td>
                        <?php echo esc($it['ten_mon']); ?>
                        <?php if ($it['ghi_chu'] !== ''): ?><div style="font-size: 11px; color: #6b7280;">(<?php echo esc($it['ghi_chu']); ?>)</div><?php endif; ?>
                    </td>
                    <td style="text-align: center;"><?php echo (int)$it['so_luong']; ?></td>
                    <td style="text-align: right;"><?php echo so_tien($it['don_gia']); ?></td>
                    <td style="text-align: right;"><?php echo so_tien($it['thanh_tien']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div style="border-top: 2px dashed #d1d5db; margin-top: 10px; padding-top: 12px; font-size: 13px; display: flex; flex-direction: column; gap: 6px;">
        <div style="display: flex; justify-content: space-between; font-size: 17px; font-weight: 800; color: #15382b;">
            <span>Tổng cộng</span><span><?php echo so_tien($hd['tong_tien']); ?></span>
        </div>
        <div style="display: flex; justify-content: space-between;">
            <span>Phương thức</span><span><?php echo ($hd['phuong_thuc'] === 'tien_mat') ? 'Tiền mặt' : 'Chuyển khoản'; ?></span>
        </div>
        <?php if ($hd['phuong_thuc'] === 'tien_mat'): ?>
            <div style="display: flex; justify-content: space-between;"><span>Khách đưa</span><span><?php echo so_tien($hd['tien_khach_dua']); ?></span></div>
            <div style="display: flex; justify-content: space-between;"><span>Tiền thừa</span><span><?php echo so_tien($hd['tien_thua']); ?></span></div>
        <?php endif; ?>
        <div style="display: flex; justify-content: space-between;"><span>Trạng thái</span><strong style="color: #065f46;">Đã thanh toán</strong></div>
    </div>

    <div style="text-align: center; font-size: 12px; color: #6b7280; margin-top: 18px;">Cảm ơn quý khách - hẹn gặp lại!</div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
