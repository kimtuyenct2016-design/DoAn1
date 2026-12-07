<?php
// api đọc & cập nhật tt còn/hết của món
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

check_role(['thu_ngan', 'pha_che'], true);

$action = $_GET['action'] ?? '';

try {
    // tn polling để cập nhật thẻ món
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
        $rows = $conn->query("SELECT id, trang_thai FROM mon_an")->fetchAll();
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        json_out(200, 'ok', ['data' => $rows]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, 'Phương thức không hợp lệ.');
    if (!csrf_valid()) json_out(419, 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.');

    // đổi hàng loạt (a2): ids[] + tt
    $trang_thai = $_POST['trang_thai'] ?? '';
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), function ($v) { return $v > 0; })));

    if (!in_array($trang_thai, ['dang_ban', 'het'], true)) json_out(400, 'Trạng thái không hợp lệ.');
    if (!$ids) json_out(400, 'Vui lòng chọn ít nhất một món.');

    $conn->beginTransaction();
    $ph = implode(',', array_fill(0, count($ids), '?'));
    // chỉ lấy món k phải ngưng_bán (k "hồi sinh" món đã ngưng bán)
    $st = $conn->prepare("SELECT id, ten_mon, trang_thai FROM mon_an WHERE id IN ($ph) AND trang_thai <> 'ngung_ban' FOR UPDATE");
    $st->execute($ids);
    $mons = $st->fetchAll();

    $doi = 0;
    $upd = $conn->prepare("UPDATE mon_an SET trang_thai = ? WHERE id = ?");
    $log = $conn->prepare("INSERT INTO lich_su_thuc_don (id_mon, id_nhan_vien, noi_dung) VALUES (?, ?, ?)");
    foreach ($mons as $m) {
        if ($m['trang_thai'] === $trang_thai) continue;
        $upd->execute([$trang_thai, $m['id']]);
        $log->execute([$m['id'], $_SESSION['user']['id'], 'Đổi "' . $m['ten_mon'] . '" sang ' . ($trang_thai === 'het' ? 'Hết' : 'Còn bán')]);
        $doi++;
    }
    $conn->commit();

    if ($doi > 0) ghi_lich_su('doi_tinh_trang_mon', $doi . ' món → ' . ($trang_thai === 'het' ? 'Hết' : 'Còn bán'));
    json_out(200, $doi > 0 ? 'Đã cập nhật ' . $doi . ' món.' : 'Các món đã chọn đã ở trạng thái này rồi.', ['so_mon' => $doi]);
} catch (PDOException $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('[cafe_net_viet] api_trang_thai_mon loi: ' . $e->getMessage());
    json_out(500, 'Lỗi hệ thống, chưa cập nhật được tình trạng món.');
}
