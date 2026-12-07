<?php
// mh tn tạo đơn, giá lấy từ db k tin giá bên browser gửi lên
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['thu_ngan']);
$page_title = 'Tạo đơn hàng';
$page_subtitle = 'Chọn món, nhập ghi chú và gửi sang quầy pha chế';

class LoiNghiepVu extends Exception {}

const SL_TOI_DA = 99;
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_data'])) {
    csrf_check();
    $thiet_bi = trim($_POST['thiet_bi_nhan_mon'] ?? '');
    $cart_items = json_decode($_POST['cart_data'] ?? '[]', true);

    try {
        if (!is_array($cart_items) || empty($cart_items)) {
            throw new LoiNghiepVu('Vui lòng chọn ít nhất một món vào đơn hàng.');
        }

        // gom các dòng trùng món, kt sl + gc
        $dong = [];
        foreach ($cart_items as $it) {
            $id = filter_var($it['id'] ?? null, FILTER_VALIDATE_INT);
            $sl = filter_var($it['soLuong'] ?? null, FILTER_VALIDATE_INT);
            $ghi_chu = trim((string)($it['ghiChu'] ?? ''));
            if (!$id || !$sl || $sl < 1 || $sl > SL_TOI_DA) {
                throw new LoiNghiepVu('Số lượng món không hợp lệ (từ 1 đến ' . SL_TOI_DA . ').');
            }
            if (mb_strlen($ghi_chu) > 255) {
                throw new LoiNghiepVu('Ghi chú mỗi món tối đa 255 ký tự.');
            }
            if (isset($dong[$id])) {
                $dong[$id]['so_luong'] += $sl;
                if ($ghi_chu !== '') $dong[$id]['ghi_chu'] = trim($dong[$id]['ghi_chu'] . ' ' . $ghi_chu);
            } else {
                $dong[$id] = ['so_luong' => $sl, 'ghi_chu' => $ghi_chu];
            }
        }

        $conn->beginTransaction();

        // gắn tb nhận món: phải tồn tại và đang sẵn sàng (e1: bị lỗi / hết pin thì báo lỗi)
        $st = $conn->prepare("SELECT trang_thai FROM thiet_bi_nhan_mon WHERE ma_thiet_bi = ? FOR UPDATE");
        $st->execute([$thiet_bi]);
        $tb = $st->fetch();
        if (!$tb) {
            throw new LoiNghiepVu('Vui lòng chọn thiết bị nhận món hợp lệ.');
        } elseif ($tb['trang_thai'] === 'loi') {
            throw new LoiNghiepVu('Thiết bị số ' . $thiet_bi . ' đang mất kết nối hoặc hết pin. Vui lòng chọn thiết bị khác.');
        } elseif ($tb['trang_thai'] === 'dang_dung') {
            throw new LoiNghiepVu('Thiết bị số ' . $thiet_bi . ' đang được gán cho đơn khác. Vui lòng chọn thiết bị khác.');
        }

        // lấy giá và tt thật của từng món từ db để tránh gian lận giá
        $ids = array_keys($dong);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $conn->prepare("SELECT id, ten_mon, gia_ban, trang_thai FROM mon_an WHERE id IN ($ph)");
        $st->execute($ids);
        $mon_db = [];
        foreach ($st->fetchAll() as $m) $mon_db[$m['id']] = $m;

        $tong_tien = 0;
        foreach ($dong as $id => $d) {
            if (!isset($mon_db[$id])) {
                throw new LoiNghiepVu('Có món trong đơn không còn tồn tại trong thực đơn.');
            }
            if ($mon_db[$id]['trang_thai'] !== 'dang_ban') {
                $ly_do = ($mon_db[$id]['trang_thai'] === 'het') ? 'đã hết' : 'đã ngừng bán';
                throw new LoiNghiepVu('Món "' . $mon_db[$id]['ten_mon'] . '" ' . $ly_do . ', không thể thêm vào đơn hàng.');
            }
            $dong[$id]['don_gia'] = (int)$mon_db[$id]['gia_ban'];
            $dong[$id]['thanh_tien'] = (int)$mon_db[$id]['gia_ban'] * $d['so_luong'];
            $tong_tien += $dong[$id]['thanh_tien'];
        }

        // lưu đơn: mã đơn sinh theo id (#0128...) nên k bị trùng khi 2 tn cùng gửi
        $conn->prepare("INSERT INTO don_hang (ma_don, id_nhan_vien, thiet_bi_nhan_mon, tong_tien, trang_thai_don, trang_thai_thanh_toan) VALUES (?, ?, ?, ?, 'cho_xu_ly', 'chua_thanh_toan')")
             ->execute(['TMP' . bin2hex(random_bytes(6)), $_SESSION['user']['id'], $thiet_bi, $tong_tien]);
        $don_hang_id = (int)$conn->lastInsertId();
        $ma_don = '#0' . (120 + $don_hang_id);
        $conn->prepare("UPDATE don_hang SET ma_don = ? WHERE id = ?")->execute([$ma_don, $don_hang_id]);

        $conn->prepare("UPDATE thiet_bi_nhan_mon SET trang_thai = 'dang_dung' WHERE ma_thiet_bi = ?")->execute([$thiet_bi]);

        $st_item = $conn->prepare("INSERT INTO chi_tiet_don_hang (id_don_hang, id_mon, so_luong, don_gia, thanh_tien, ghi_chu) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($dong as $id => $d) {
            $st_item->execute([$don_hang_id, $id, $d['so_luong'], $d['don_gia'], $d['thanh_tien'], $d['ghi_chu']]);
        }
        $conn->commit();

        ghi_lich_su('tao_don', 'Tạo đơn ' . $ma_don . ' (' . count($dong) . ' món, ' . number_format($tong_tien, 0, ',', '.') . 'đ, thiết bị ' . $thiet_bi . ')');
        flash('success', "Đã gửi đơn hàng $ma_don sang quầy pha chế (thiết bị số $thiet_bi, tổng " . number_format($tong_tien, 0, ',', '.') . 'đ).');
        header('Location: tao_don.php');
        exit;
    } catch (LoiNghiepVu $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $err = $e->getMessage();
    } catch (PDOException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('[cafe_net_viet] tao don loi: ' . $e->getMessage());
        $err = 'Lỗi hệ thống, đơn hàng chưa được lưu. Vui lòng thử lại.';
    }
}

$danh_mucs = $conn->query("SELECT * FROM danh_muc ORDER BY id ASC")->fetchAll();
$mon_ans = $conn->query("SELECT m.*, d.ten_dm FROM mon_an m JOIN danh_muc d ON m.id_danh_muc = d.id ORDER BY m.id_danh_muc ASC, m.id ASC")->fetchAll();
$thiet_bis = $conn->query("SELECT ma_thiet_bi, trang_thai FROM thiet_bi_nhan_mon ORDER BY ma_thiet_bi ASC")->fetchAll();
$tb_san_sang = array_values(array_filter($thiet_bis, function ($t) { return $t['trang_thai'] === 'san_sang'; }));
$tb_chon = $_POST['thiet_bi_nhan_mon'] ?? ($tb_san_sang[0]['ma_thiet_bi'] ?? '');

$extra_js = 'pos.js';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($err !== ''): ?>
    <div class="alert alert-danger"><?php echo esc($err); ?></div>
<?php endif; ?>

<div class="pos-container">
    <!-- cột trái: thực đơn và lọc -->
    <div class="pos-left">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <div class="category-filter" style="margin-bottom: 0;">
                <button type="button" class="cat-btn active" onclick="filterCategory('all', this)">Tất cả</button>
                <?php foreach ($danh_mucs as $dm): ?>
                    <button type="button" class="cat-btn" onclick="filterCategory('<?php echo (int)$dm['id']; ?>', this)">
                        <?php echo esc($dm['ten_dm']); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div style="width: 220px;">
                <input type="text" class="form-control" placeholder="Tìm món..." oninput="searchMenu(this.value)">
            </div>
        </div>

        <div class="menu-grid" id="menu_grid">
            <?php foreach ($mon_ans as $mon): ?>
                <?php
                    $is_disabled = ($mon['trang_thai'] !== 'dang_ban');
                    $badge_text = '';
                    if ($mon['trang_thai'] === 'het') $badge_text = 'Hết';
                    elseif ($mon['trang_thai'] === 'ngung_ban') $badge_text = 'Ngừng bán';
                ?>
                <div class="menu-item-card <?php echo $is_disabled ? 'disabled' : ''; ?>"
                     data-id="<?php echo (int)$mon['id']; ?>"
                     data-cat="<?php echo (int)$mon['id_danh_muc']; ?>"
                     data-name="<?php echo esc($mon['ten_mon']); ?>"
                     data-ma="<?php echo esc($mon['ma_mon']); ?>"
                     data-price="<?php echo (int)$mon['gia_ban']; ?>"
                     data-status="<?php echo esc($mon['trang_thai']); ?>">

                    <div style="display: flex; justify-content: flex-end; align-items: flex-start; margin-bottom: 8px; min-height: 22px;">
                        <span class="badge js-badge <?php echo ($mon['trang_thai'] === 'het') ? 'badge-danger' : 'badge-gray'; ?>" <?php echo $badge_text === '' ? 'style="display:none"' : ''; ?>>
                            <?php echo esc($badge_text); ?>
                        </span>
                    </div>

                    <div>
                        <div class="menu-item-name"><?php echo esc($mon['ten_mon']); ?></div>
                        <div class="menu-item-price"><?php echo so_tien($mon['gia_ban']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="font-size: 12px; color: #6b7280; margin-top: 10px;">
            Món "Hết" hoặc "Ngừng bán" bị làm mờ và không thể thêm vào đơn; tình trạng món tự cập nhật khi pha chế báo hết. Bấm lại món đã có trong đơn sẽ tự tăng số lượng, bấm vào số lượng để nhập nhanh bằng bàn phím.
        </div>
    </div>

    <!-- cột phải: giỏ hàng đơn hàng -->
    <div class="pos-right">
        <form method="POST" action="" id="form_order" style="display: flex; flex-direction: column; height: 100%;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="cart_data" id="input_cart_data" value="[]">

            <div class="pos-cart-header">
                <div>
                    <h3 style="font-size: 15px; font-weight: 700;">Đơn mới</h3>
                    <div style="font-size: 12px; color: #6b7280; margin-top: 2px;">
                        Chờ xử lý · Thu ngân: <?php echo esc($cur_user['ho_ten']); ?>
                    </div>
                </div>

                <div style="display: flex; align-items: center; gap: 8px;">
                    <label style="font-size: 12px; font-weight: 600;">Thiết bị:</label>
                    <select name="thiet_bi_nhan_mon" id="select_thiet_bi" class="form-control" style="width: 120px; padding: 4px 8px; font-size: 13px;">
                        <?php foreach ($thiet_bis as $tb): ?>
                            <?php
                                $ghi_chu_tb = '';
                                if ($tb['trang_thai'] === 'dang_dung') $ghi_chu_tb = ' (đang dùng)';
                                elseif ($tb['trang_thai'] === 'loi') $ghi_chu_tb = ' (lỗi)';
                            ?>
                            <option value="<?php echo esc($tb['ma_thiet_bi']); ?>"
                                    <?php echo ($tb['trang_thai'] !== 'san_sang') ? 'disabled' : ''; ?>
                                    <?php echo ($tb['ma_thiet_bi'] === $tb_chon) ? 'selected' : ''; ?>>
                                Số <?php echo esc($tb['ma_thiet_bi'] . $ghi_chu_tb); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if (empty($tb_san_sang)): ?>
                <div class="alert alert-danger" style="margin: 10px;">Hiện không còn thiết bị nhận món trống. Vui lòng chờ đơn khác hoàn thành.</div>
            <?php endif; ?>

            <div class="cart-items-list" id="cart_items_container">
                <div style="text-align: center; color: #9ca3af; margin-top: 50px;">Chưa có món nào trong đơn</div>
            </div>

            <div class="pos-cart-footer">
                <div class="summary-row">
                    <span>Số món</span>
                    <strong id="cart_total_items">0</strong>
                </div>
                <div class="summary-row total">
                    <span>Tổng tiền</span>
                    <span id="cart_total_amount">0đ</span>
                </div>

                <div class="pos-actions">
                    <button type="button" id="btn_gui_phache" class="btn btn-primary btn-full" disabled
                            <?php echo empty($tb_san_sang) ? 'data-khoa="1"' : ''; ?> onclick="submitOrder()">
                        Xác nhận & gửi pha chế
                    </button>
                    <button type="button" class="btn btn-outline" onclick="clearCart()">
                        Hủy đơn
                    </button>
                </div>
                <div style="font-size: 11px; color: #6b7280; margin-top: 8px; line-height: 1.4;">
                    Thanh toán thực hiện sau khi pha chế xong: vào mục "Thanh toán" ở menu trái.
                </div>
            </div>
        </form>
    </div>
</div>

<!-- modal keypad nhập số -->
<div class="modal-overlay" id="keypad_modal">
    <div class="keypad-modal">
        <div style="font-size: 13px; font-weight: 600; color: #4b5563; margin-bottom: 6px;">
            Nhập số lượng · <span id="keypad_item_name">Món</span>
        </div>
        <div class="keypad-display" id="keypad_display">1</div>
        <div class="keypad-grid">
            <button type="button" class="keypad-btn" onclick="keypadPress(1)">1</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(2)">2</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(3)">3</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(4)">4</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(5)">5</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(6)">6</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(7)">7</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(8)">8</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(9)">9</button>
            <button type="button" class="keypad-btn" onclick="keypadPress('B')">⌫</button>
            <button type="button" class="keypad-btn" onclick="keypadPress(0)">0</button>
            <button type="button" class="keypad-btn" onclick="keypadPress('C')">C</button>
            <button type="button" class="keypad-btn keypad-ok" onclick="closeKeypad()">OK</button>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
