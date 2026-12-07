<?php
// api pc: lấy dsach đơn, đổi tt, báo thiếu nl
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

check_role(['pha_che'], true);

$action = $_GET['action'] ?? '';
$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($is_post && !csrf_valid()) {
    json_out(419, 'Phiên làm việc không hợp lệ, vui lòng tải lại trang.');
}

// "5p trước", "2h trước"...
function time_ago($datetime) {
    $s = max(0, time() - strtotime($datetime));
    if ($s < 60) return 'Vừa xong';
    if ($s < 3600) return floor($s / 60) . ' phút trước';
    if ($s < 86400) return floor($s / 3600) . ' giờ trước';
    return floor($s / 86400) . ' ngày trước';
}

try {
    // ---------- lay danh sach don cho man hinh kds ----------
    if ($action === 'get_orders' && !$is_post) {
        $sql = "SELECT id, ma_don, thiet_bi_nhan_mon, trang_thai_don, thoi_gian_tao, thoi_gian_cap_nhat
                FROM don_hang
                WHERE trang_thai_don IN ('cho_xu_ly', 'dang_pha_che')
                   OR (trang_thai_don = 'hoan_thanh' AND DATE(thoi_gian_cap_nhat) = CURDATE())
                ORDER BY thoi_gian_tao ASC, id ASC";
        $orders = $conn->query($sql)->fetchAll();

        $ids = array_column($orders, 'id');
        $items_by_order = [];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st = $conn->prepare("SELECT ct.id, ct.id_don_hang, ct.id_mon, ct.so_luong, ct.ghi_chu, m.ten_mon, m.trang_thai AS trang_thai_mon
                                  FROM chi_tiet_don_hang ct JOIN mon_an m ON ct.id_mon = m.id
                                  WHERE ct.id_don_hang IN ($ph) ORDER BY ct.id");
            $st->execute($ids);
            foreach ($st->fetchAll() as $r) {
                $items_by_order[$r['id_don_hang']][] = [
                    'id' => (int)$r['id'], 'id_mon' => (int)$r['id_mon'], 'ten_mon' => $r['ten_mon'],
                    'so_luong' => (int)$r['so_luong'], 'ghi_chu' => $r['ghi_chu'], 'trang_thai_mon' => $r['trang_thai_mon'],
                ];
            }
        }

        $data = ['cho_xu_ly' => [], 'dang_pha_che' => [], 'hoan_thanh' => []];
        foreach ($orders as $o) {
            $data[$o['trang_thai_don']][] = [
                'id' => (int)$o['id'],
                'ma_don' => $o['ma_don'],
                'thiet_bi_nhan_mon' => $o['thiet_bi_nhan_mon'],
                'time_ago' => time_ago($o['thoi_gian_tao']),
                'thoi_gian_tao' => $o['thoi_gian_tao'],
                'items' => $items_by_order[$o['id']] ?? [],
            ];
        }
        // đơn hthanh mới nhất lên đầu
        $data['hoan_thanh'] = array_reverse($data['hoan_thanh']);
        json_out(200, 'ok', ['data' => $data]);
    }

    // ---------- dsach tb sẵn sàng (khi tb cũ bị lỗi) ----------
    if ($action === 'get_devices' && !$is_post) {
        $rows = $conn->query("SELECT ma_thiet_bi FROM thiet_bi_nhan_mon WHERE trang_thai = 'san_sang' ORDER BY ma_thiet_bi")->fetchAll(PDO::FETCH_COLUMN);
        json_out(200, 'ok', ['data' => $rows]);
    }

    if (!$is_post) {
        json_out(400, 'Hành động không hợp lệ.');
    }

    // ---------- đổi tt đơn ----------
    if ($action === 'update_status') {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $new = $_POST['new_status'] ?? '';
        $thiet_bi_moi = trim((string)($_POST['thiet_bi_moi'] ?? ''));
        $bo_qua_loi = ($_POST['bo_qua_thiet_bi'] ?? '') === '1';

        if ($order_id <= 0 || !in_array($new, ['dang_pha_che', 'hoan_thanh'], true)) {
            json_out(400, 'Dữ liệu không hợp lệ.');
        }

        $conn->beginTransaction();
        $st = $conn->prepare("SELECT * FROM don_hang WHERE id = ? FOR UPDATE");
        $st->execute([$order_id]);
        $dh = $st->fetch();

        if (!$dh) { $conn->rollBack(); json_out(404, 'Không tìm thấy đơn hàng.'); }
        if ($dh['trang_thai_don'] === 'da_huy') { $conn->rollBack(); json_out(409, 'Đơn hàng đã bị hủy.'); }
        if ($dh['trang_thai_don'] === 'hoan_thanh') { $conn->rollBack(); json_out(409, 'Đơn hàng đã hoàn thành trước đó.'); } // e1

        // chỉ đi tiến: cho_xu_ly -> dang_pha_che -> hoan_thanh
        $hop_le = ($dh['trang_thai_don'] === 'cho_xu_ly' && $new === 'dang_pha_che')
               || ($dh['trang_thai_don'] === 'dang_pha_che' && $new === 'hoan_thanh');
        if (!$hop_le) {
            $conn->rollBack();
            json_out(409, 'Trạng thái đơn đã thay đổi, vui lòng xem lại danh sách.');
        }

        $thong_bao = 'Đã chuyển đơn ' . $dh['ma_don'] . ' sang "Đang pha chế".';

        if ($new === 'hoan_thanh') {
            $st = $conn->prepare("SELECT * FROM thiet_bi_nhan_mon WHERE ma_thiet_bi = ? FOR UPDATE");
            $st->execute([$dh['thiet_bi_nhan_mon']]);
            $tb = $st->fetch();
            $ma_tb_cuoi = $dh['thiet_bi_nhan_mon'];

            if ($tb && $tb['trang_thai'] === 'loi') {
                if ($thiet_bi_moi !== '') {
                    // đổi sang tb khác còn sẵn sàng
                    $st = $conn->prepare("SELECT * FROM thiet_bi_nhan_mon WHERE ma_thiet_bi = ? FOR UPDATE");
                    $st->execute([$thiet_bi_moi]);
                    $tb_moi = $st->fetch();
                    if (!$tb_moi || $tb_moi['trang_thai'] !== 'san_sang') {
                        $conn->rollBack();
                        json_out(409, 'Thiết bị ' . $thiet_bi_moi . ' không còn sẵn sàng, hãy chọn thiết bị khác.');
                    }
                    $conn->prepare("UPDATE thiet_bi_nhan_mon SET trang_thai = 'dang_dung' WHERE id = ?")->execute([$tb_moi['id']]);
                    $conn->prepare("UPDATE don_hang SET thiet_bi_nhan_mon = ? WHERE id = ?")->execute([$thiet_bi_moi, $order_id]);
                    $ma_tb_cuoi = $thiet_bi_moi;
                    $thong_bao = 'Thiết bị cũ bị lỗi, đã gán thiết bị ' . $thiet_bi_moi . ' và gọi khách nhận món.';
                } elseif (!$bo_qua_loi) {
                    // e2: báo lỗi để ui chọn tb khác hoặc báo trực tiếp
                    $conn->rollBack();
                    $rows = $conn->query("SELECT ma_thiet_bi FROM thiet_bi_nhan_mon WHERE trang_thai = 'san_sang' ORDER BY ma_thiet_bi")->fetchAll(PDO::FETCH_COLUMN);
                    json_out(409, 'Thiết bị nhận món ' . $dh['thiet_bi_nhan_mon'] . ' đang bị lỗi, chưa gọi được khách.', ['code' => 'thiet_bi_loi', 'thiet_bi_ranh' => $rows]);
                } else {
                    $thong_bao = 'Thiết bị ' . $dh['thiet_bi_nhan_mon'] . ' bị lỗi, hãy thông báo trực tiếp cho khách đơn ' . $dh['ma_don'] . '.';
                }
            } else {
                $thong_bao = 'Đơn ' . $dh['ma_don'] . ' hoàn thành, đã gọi thiết bị nhận món số ' . $dh['thiet_bi_nhan_mon'] . '.';
            }

            // trả tb về sẵn sàng (chỉ khi đang dùng, k đụng tb lỗi)
            if ($ma_tb_cuoi === $dh['thiet_bi_nhan_mon'] && $tb && $tb['trang_thai'] === 'dang_dung') {
                $conn->prepare("UPDATE thiet_bi_nhan_mon SET trang_thai = 'san_sang' WHERE id = ?")->execute([$tb['id']]);
            } elseif ($ma_tb_cuoi !== $dh['thiet_bi_nhan_mon']) {
                $conn->prepare("UPDATE thiet_bi_nhan_mon SET trang_thai = 'san_sang' WHERE id = ?")->execute([$tb_moi['id']]);
            }
        }

        $conn->prepare("UPDATE don_hang SET trang_thai_don = ? WHERE id = ?")->execute([$new, $order_id]);
        $conn->commit();

        ghi_lich_su('doi_trang_thai_don', $dh['ma_don'] . ' → ' . ($new === 'hoan_thanh' ? 'hoàn thành' : 'đang pha chế'));
        json_out(200, $thong_bao);
    }

    // ---------- báo thiếu nl cho 1 món ----------
    if ($action === 'bao_thieu') {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $item_id = (int)($_POST['item_id'] ?? 0); // id dong chi tiet

        $st = $conn->prepare("SELECT ct.id_mon, m.ten_mon, m.trang_thai, d.ma_don, d.trang_thai_don
                              FROM chi_tiet_don_hang ct JOIN mon_an m ON ct.id_mon = m.id JOIN don_hang d ON ct.id_don_hang = d.id
                              WHERE ct.id = ? AND ct.id_don_hang = ?");
        $st->execute([$item_id, $order_id]);
        $r = $st->fetch();
        if (!$r) json_out(404, 'Không tìm thấy món trong đơn này.');
        if ($r['trang_thai'] === 'ngung_ban') json_out(409, 'Món này đã ngừng bán.');
        if ($r['trang_thai'] === 'het') json_out(200, 'Món "' . $r['ten_mon'] . '" đã ở trạng thái Hết từ trước.');

        $conn->beginTransaction();
        $conn->prepare("UPDATE mon_an SET trang_thai = 'het' WHERE id = ? AND trang_thai = 'dang_ban'")->execute([$r['id_mon']]);
        $conn->prepare("INSERT INTO lich_su_thuc_don (id_mon, id_nhan_vien, noi_dung) VALUES (?, ?, ?)")
             ->execute([$r['id_mon'], $_SESSION['user']['id'], 'Báo hết "' . $r['ten_mon'] . '" (thiếu nguyên liệu, đơn ' . $r['ma_don'] . ')']);
        $conn->commit();

        ghi_lich_su('bao_het_mon', $r['ten_mon'] . ' - đơn ' . $r['ma_don']);
        json_out(200, 'Đã chuyển món "' . $r['ten_mon'] . '" sang Hết. Thu ngân sẽ thấy ngay.');
    }

    json_out(400, 'Hành động không hợp lệ.');
} catch (PDOException $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('[cafe_net_viet] api_pha_che loi: ' . $e->getMessage());
    json_out(500, 'Lỗi hệ thống, vui lòng thử lại.');
}
