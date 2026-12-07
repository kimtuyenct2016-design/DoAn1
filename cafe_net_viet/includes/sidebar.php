<?php
// menu trái, hiển thị theo vai trò của người đn
$cur_user = get_current_user_info();
$cur_page = basename($_SERVER['PHP_SELF']);

$menu_theo_vai_tro = [
    'quan_ly' => [
        ['bao_cao.php', 'Báo cáo doanh thu'],
        ['lich_su_don.php', 'Lịch sử đơn hàng'],
        ['thuc_don.php', 'Quản lý thực đơn'],
        ['nhan_vien.php', 'Quản lý nhân viên'],
        ['sao_luu.php', 'Sao lưu CSDL (Timer)'],
    ],
    'thu_ngan' => [
        ['tao_don.php', 'Tạo đơn hàng'],
        ['thanh_toan.php', 'Thanh toán'],
        ['lich_su_don.php', 'Lịch sử đơn hàng'],
        ['pha_che.php', 'Tình trạng món (còn/hết)'],
    ],
    'pha_che' => [
        ['pha_che.php', 'Màn hình pha chế'],
    ],
];
$menu_hien_tai = $menu_theo_vai_tro[$cur_user['vai_tro']] ?? [];
?>

<div class="sidebar">
    <div>
        <div class="brand">
            <div class="brand-badge">NV</div>
            <div>
                <div class="brand-name">Nét Việt</div>
                <div style="font-size: 10px; color: #a7f3d0; letter-spacing: 0.5px;">CTUT · ĐỒ ÁN 1</div>
            </div>
        </div>

        <div class="user-badge">
            <div class="role-title"><?php echo esc(vai_tro_ten($cur_user['vai_tro'])); ?></div>
            <div class="user-name"><?php echo esc($cur_user['ho_ten']); ?></div>
        </div>

        <div class="nav-menu">
            <?php foreach ($menu_hien_tai as $mn): ?>
                <a href="<?php echo esc($mn[0]); ?>" class="nav-item <?php echo ($cur_page === $mn[0]) ? 'active' : ''; ?>">
                    <?php echo esc($mn[1]); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="sidebar-bottom">
        <a href="tai_khoan.php" class="nav-item <?php echo ($cur_page === 'tai_khoan.php') ? 'active' : ''; ?>">
            Tài khoản
        </a>
        <a href="javascript:void(0)" onclick="confirmLogout()" class="nav-item">
            Đăng xuất
        </a>

        <!-- info nhóm sv thực hiện -->
        <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 11px; color: #94a3b8; line-height: 1.5;">
            <div style="font-weight: 700; color: #a7f3d0; margin-bottom: 2px;">Nhóm sinh viên thực hiện:</div>
            <div>• Tô Tấn Thịnh - HTTT2411023</div>
            <div>• Phạm Khắc Đạt - HTTT2411025</div>
            <div>• La Thanh Sơn - HTTT2411015</div>
            <div style="margin-top: 4px; color: #cbd5e1;">Lớp: <strong>HTTT2411</strong></div>
            <div>GVHD: ThS. Trần Thị Thùy Dương</div>
        </div>
    </div>
</div>

<!-- modal xác nhận trước khi logout -->
<div class="modal-overlay" id="logout_modal">
    <div class="keypad-modal" style="width: 360px;">
        <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 10px;">Xác nhận đăng xuất</h3>
        <p style="font-size: 13px; color: #4b5563; margin-bottom: 20px;">
            Bạn có chắc chắn muốn kết thúc phiên làm việc và đăng xuất khỏi hệ thống không?
        </p>
        <form method="POST" action="dang_xuat.php" style="display: flex; gap: 10px; justify-content: flex-end;">
            <?php echo csrf_field(); ?>
            <button type="button" class="btn btn-outline" onclick="closeLogoutModal()">Hủy</button>
            <button type="submit" class="btn btn-danger">Xác nhận đăng xuất</button>
        </form>
    </div>
</div>

<script>
function confirmLogout() {
    document.getElementById('logout_modal').classList.add('show');
}
function closeLogoutModal() {
    document.getElementById('logout_modal').classList.remove('show');
}
</script>
