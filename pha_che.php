<?php
// mh pha chế: show đơn cần pha + bảng tt món còn/hết, tn chỉ xem tt thui
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['pha_che', 'thu_ngan']);
$la_pha_che = ($_SESSION['user']['vai_tro'] === 'pha_che');

$page_title = $la_pha_che ? 'Màn hình pha chế' : 'Tình trạng món';
$page_subtitle = $la_pha_che ? 'Đơn mới tự cập nhật, không cần tải lại trang' : 'Báo món còn / hết để thu ngân và pha chế cùng thấy';

if ($la_pha_che) {
    $top_bar_extra = '
    <div style="display: flex; gap: 10px; font-size: 13px; font-weight: 600;">
        <span style="background: #f3f4f6; padding: 6px 12px; border-radius: 8px;">Chờ xử lý · <strong id="count_cho_xu_ly">0</strong></span>
        <span style="background: #fef3c7; color: #92400e; padding: 6px 12px; border-radius: 8px;">Đang pha chế · <strong id="count_dang_pha_che">0</strong></span>
        <span style="background: #d1fae5; color: #065f46; padding: 6px 12px; border-radius: 8px;">Hoàn thành hôm nay · <strong id="count_hoan_thanh">0</strong></span>
    </div>';
}

// món đang bán / hết (món ngưng bán thuộc quyền ql)
$mon_ans = $conn->query("SELECT m.id, m.ten_mon, m.trang_thai, dm.ten_dm FROM mon_an m JOIN danh_muc dm ON m.id_danh_muc = dm.id
                         WHERE m.trang_thai <> 'ngung_ban' ORDER BY m.id_danh_muc, m.id")->fetchAll();

$extra_js = 'pha_che.js';
require_once __DIR__ . '/includes/header.php';

// khung bảng tt món dùng chung cho 2 vai trò
ob_start();
?>
<div class="stock-toggle-box" id="stock_box">
    <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 4px;">Tình trạng món</h3>
    <p style="font-size: 12px; color: #6b7280; margin-bottom: 12px; line-height: 1.4;">
        Chọn một hoặc nhiều món rồi bấm "Hết" khi thiếu nguyên liệu – thu ngân thấy ngay.
    </p>

    <?php if (empty($mon_ans)): ?>
        <div style="text-align: center; color: #9ca3af; padding: 20px 0; font-size: 13px;">Chưa có món nào</div>
    <?php else: ?>
        <label style="display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb; cursor: pointer;">
            <input type="checkbox" id="stock_check_all"> Chọn tất cả
        </label>

        <div id="stock_list" style="display: flex; flex-direction: column;">
            <?php foreach ($mon_ans as $mon): $con = ($mon['trang_thai'] === 'dang_ban'); ?>
                <label class="stock-toggle-item" style="cursor: pointer;" data-id="<?php echo (int)$mon['id']; ?>">
                    <span style="display: flex; align-items: center; gap: 8px;">
                        <input type="checkbox" class="stock-check" value="<?php echo (int)$mon['id']; ?>">
                        <span class="stock-name" style="<?php echo $con ? '' : 'color: #9ca3af; text-decoration: line-through;'; ?>"><?php echo esc($mon['ten_mon']); ?></span>
                    </span>
                    <span class="badge stock-badge <?php echo $con ? 'badge-success' : 'badge-danger'; ?>"><?php echo $con ? 'Còn' : 'Hết'; ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div style="display: flex; gap: 8px; margin-top: 14px;">
            <button type="button" class="btn btn-outline btn-sm" style="flex: 1;" onclick="doiTinhTrangDaChon('dang_ban')">Đặt "Còn"</button>
            <button type="button" class="btn btn-primary btn-sm" style="flex: 1;" onclick="doiTinhTrangDaChon('het')">Đặt "Hết"</button>
        </div>
    <?php endif; ?>
</div>
<?php
$khung_tinh_trang = ob_get_clean();
?>

<?php if ($la_pha_che): ?>
    <div class="no-print" style="display: flex; gap: 12px; align-items: center; margin-bottom: 14px; flex-wrap: wrap;">
        <label style="font-size: 13px; font-weight: 600;">Hiển thị:
            <select id="kds_loc" class="form-control" style="display: inline-block; width: auto; padding: 6px 10px;" onchange="veLaiKds()">
                <option value="all">Tất cả đơn</option>
                <option value="chua_lam">Chưa làm</option>
                <option value="dang_lam">Đang làm</option>
            </select>
        </label>
        <label style="font-size: 13px; font-weight: 600;">Sắp xếp:
            <select id="kds_sap_xep" class="form-control" style="display: inline-block; width: auto; padding: 6px 10px;" onchange="veLaiKds()">
                <option value="cu">Đơn cũ trước</option>
                <option value="moi">Đơn mới trước</option>
            </select>
        </label>
        <span id="kds_loi" style="display: none; color: #b91c1c; font-size: 13px; font-weight: 600;">
            Không tải được đơn hàng.
            <button type="button" class="btn btn-outline btn-sm" onclick="loadKdsOrders()">Thử lại</button>
        </span>
    </div>

    <div class="kds-container">
        <div class="kds-column" id="kds_wrap_cho_xu_ly">
            <div class="kds-col-header" style="color: #4b5563;">
                <span>Chờ xử lý</span>
                <span style="font-size: 12px; font-weight: normal;">Đơn mới</span>
            </div>
            <div class="kds-orders-list" id="kds_col_cho_xu_ly">
                <div style="text-align: center; color: #9ca3af; margin-top: 30px;">Đang tải dữ liệu...</div>
            </div>
        </div>

        <div class="kds-column" id="kds_wrap_dang_pha_che" style="background: #fbf5e8;">
            <div class="kds-col-header" style="color: #b45309;">
                <span>Đang pha chế</span>
                <span style="font-size: 12px; font-weight: normal;">Đang thực hiện</span>
            </div>
            <div class="kds-orders-list" id="kds_col_dang_pha_che">
                <div style="text-align: center; color: #9ca3af; margin-top: 30px;">Đang tải dữ liệu...</div>
            </div>
        </div>

        <div class="kds-column" id="kds_wrap_hoan_thanh" style="background: #e8f5ee;">
            <div class="kds-col-header" style="color: #065f46;">
                <span>Hoàn thành</span>
                <span style="font-size: 12px; font-weight: normal;">Hôm nay</span>
            </div>
            <div class="kds-orders-list" id="kds_col_hoan_thanh">
                <div style="text-align: center; color: #9ca3af; margin-top: 30px;">Đang tải dữ liệu...</div>
            </div>
        </div>

        <?php echo $khung_tinh_trang; ?>
    </div>

    <!-- modal cp đổi tb nhận món khi cái cũ bị lỗi -->
    <div class="modal-overlay" id="device_modal">
        <div class="keypad-modal" style="width: 400px;">
            <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 8px;">Thiết bị nhận món bị lỗi</h3>
            <p id="device_modal_msg" style="font-size: 13px; color: #6b7280; margin-bottom: 14px;"></p>
            <div id="device_modal_list" style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px;"></div>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="hoanThanhKhongThietBi()">Báo khách trực tiếp</button>
                <button type="button" class="btn btn-outline" onclick="dongModalThietBi()">Đóng</button>
            </div>
        </div>
    </div>
<?php else: ?>
    <div style="max-width: 520px;"><?php echo $khung_tinh_trang; ?></div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
