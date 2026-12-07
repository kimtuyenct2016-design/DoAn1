<?php
// trang backup dl, file .sql lưu vào thư mục backups/, chỉ ql xem đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/timer.php';

check_role(['quan_ly']);

// ---------- tải về (kt quyền + chỉ cho file có trong bảng sao_luu) ----------
if (isset($_GET['tai'])) {
    $id = (int)$_GET['tai'];
    $st = $conn->prepare("SELECT ten_file FROM sao_luu WHERE id = ?");
    $st->execute([$id]);
    $ten = $st->fetchColumn();
    $duong_dan = $ten ? THU_MUC_SAO_LUU . '/' . basename($ten) : '';

    if (!$ten || !preg_match('/^backup_(auto|manual)_\d{8}_\d{6}\.sql$/', $ten) || !is_file($duong_dan)) {
        flash('error', 'Không tìm thấy file sao lưu. File có thể đã bị xóa khỏi máy chủ.');
        header('Location: sao_luu.php');
        exit;
    }
    ghi_lich_su('tai_sao_luu', $ten);
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $ten . '"');
    header('Content-Length: ' . filesize($duong_dan));
    header('X-Content-Type-Options: nosniff');
    readfile($duong_dan);
    exit;
}

// ---------- backup thủ công ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_backup_now'])) {
    csrf_check();
    try {
        $ten = sao_luu_tao_file($conn, 'thu_cong');
        ghi_lich_su('sao_luu_thu_cong', 'Tạo bản sao lưu ' . $ten);
        flash('success', 'Đã sao lưu dữ liệu thành công: ' . $ten);
    } catch (Throwable $e) {
        error_log('[cafe_net_viet] sao luu thu cong loi: ' . $e->getMessage());
        flash('error', 'Sao lưu không thành công. Hãy kiểm tra quyền ghi của thư mục backups.');
    }
    header('Location: sao_luu.php');
    exit;
}

$page_title = 'Sao lưu dữ liệu (Timer)';
$page_subtitle = 'Bộ định thời sao lưu dữ liệu tự động hằng ngày lúc 00:00';

$backups = $conn->query("SELECT * FROM sao_luu ORDER BY id DESC LIMIT 100")->fetchAll();
$lan_cuoi = $conn->query("SELECT MAX(thoi_gian) FROM sao_luu WHERE loai = 'tu_dong'")->fetchColumn();
$hom_nay_da_sao = ($lan_cuoi && date('Y-m-d', strtotime($lan_cuoi)) === date('Y-m-d'));

require_once __DIR__ . '/includes/header.php';
?>

<div class="card" style="margin-bottom: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div>
            <h3 style="font-size: 16px; font-weight: 700; color: #111827;">Tác nhân hệ thống: Timer & Sao lưu tự động</h3>
            <p style="font-size: 13px; color: #6b7280; margin-top: 4px; line-height: 1.6;">
                Timer sao lưu CSDL mỗi ngày một lần (lên lịch 00:00 bằng Task Scheduler, xem README; nếu chưa lên lịch thì lần truy cập đầu tiên trong ngày sẽ tự tạo).<br>
                Lần sao lưu tự động gần nhất:
                <strong><?php echo $lan_cuoi ? date('d/m/Y H:i', strtotime($lan_cuoi)) : 'chưa có'; ?></strong>
                <?php if ($hom_nay_da_sao): ?><span class="badge badge-success">Hôm nay đã sao lưu</span><?php endif; ?>
            </p>
        </div>
        <form method="POST" action="sao_luu.php">
            <?php echo csrf_field(); ?>
            <button type="submit" name="btn_backup_now" class="btn btn-primary">Thực hiện sao lưu ngay</button>
        </form>
    </div>
</div>

<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; font-weight: 700; font-size: 15px;">Lịch sử các bản sao lưu</div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Tên file sao lưu</th>
                    <th>Thời gian tạo</th>
                    <th>Dung lượng</th>
                    <th style="text-align: center;">Loại sao lưu</th>
                    <th style="text-align: center;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($backups)): ?>
                    <tr><td colspan="5" style="text-align: center; color: #9ca3af; padding: 30px;">Chưa có bản sao lưu nào</td></tr>
                <?php endif; ?>
                <?php foreach ($backups as $b): $con_file = is_file(THU_MUC_SAO_LUU . '/' . basename($b['ten_file'])); ?>
                    <tr>
                        <td style="font-weight: 600; color: #15382b;"><?php echo esc($b['ten_file']); ?></td>
                        <td><?php echo date('d/m/Y H:i:s', strtotime($b['thoi_gian'])); ?></td>
                        <td><?php echo esc($b['dung_luong']); ?></td>
                        <td style="text-align: center;">
                            <?php if ($b['loai'] === 'tu_dong'): ?>
                                <span class="badge badge-success">Timer tự động</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Thủ công</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center;">
                            <?php if ($con_file): ?>
                                <a href="sao_luu.php?tai=<?php echo (int)$b['id']; ?>" class="btn btn-outline btn-sm">Tải về</a>
                            <?php else: ?>
                                <span style="font-size: 12px; color: #9ca3af;">File không còn</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
