<?php
// trang bc doanh thu theo ngày / tháng / năm, chỉ ql mới xem đc
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

check_role(['quan_ly']);
$page_title = 'Báo cáo doanh thu';

// ---------- kỳ báo cáo ----------
$ky = $_GET['ky'] ?? 'ngay';
if (!in_array($ky, ['ngay', 'thang', 'nam'], true)) $ky = 'ngay';

$loi = '';
$date = trim($_GET['date'] ?? '');
$hop_le = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
if (!$hop_le) {
    if ($date !== '') $loi = 'Ngày chọn không hợp lệ, hệ thống đang hiển thị ngày gần nhất có doanh thu.';
    try {
        $moi_nhat = $conn->query("SELECT DATE(MAX(thoi_gian_thanh_toan)) FROM hoa_don")->fetchColumn();
    } catch (PDOException $e) {
        $moi_nhat = null;
    }
    $date = $moi_nhat ?: date('Y-m-d');
}

$t = strtotime($date);
if ($ky === 'ngay') {
    $tu = date('Y-m-d', $t);
    $den = date('Y-m-d', strtotime('+1 day', $t));
    $nhan_ky = 'ngày ' . date('d/m/Y', $t);
} elseif ($ky === 'thang') {
    $tu = date('Y-m-01', $t);
    $den = date('Y-m-01', strtotime('+1 month', strtotime($tu)));
    $nhan_ky = 'tháng ' . date('m/Y', $t);
} else {
    $tu = date('Y-01-01', $t);
    $den = date('Y-01-01', strtotime('+1 year', strtotime($tu)));
    $nhan_ky = 'năm ' . date('Y', $t);
}
$page_subtitle = 'Chỉ Quản lý xem được · ' . $nhan_ky;

$dm_loc = (int)($_GET['dm'] ?? 0);

// ---------- xuất csv (cùng kỳ đang xem) ----------
function csv_an_toan($v) {
    $v = (string)$v;
    // chống csv injection khi mở bằng excel
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

if (($_GET['export'] ?? '') === 'csv') {
    $st = $conn->prepare("SELECT hd.ma_hoa_don, d.ma_don, nv.ho_ten, hd.phuong_thuc, hd.tong_tien, hd.thoi_gian_thanh_toan
                          FROM hoa_don hd JOIN don_hang d ON hd.id_don_hang = d.id JOIN nhan_vien nv ON hd.id_nhan_vien = nv.id
                          WHERE hd.thoi_gian_thanh_toan >= ? AND hd.thoi_gian_thanh_toan < ? ORDER BY hd.id");
    $st->execute([$tu, $den]);
    $rows = $st->fetchAll(PDO::FETCH_NUM);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bao_cao_' . $ky . '_' . date('Ymd', $t) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // bom de excel doc dung tieng viet
    fputcsv($out, ['Mã hóa đơn', 'Mã đơn hàng', 'Thu ngân', 'Phương thức', 'Tổng tiền (VNĐ)', 'Thời gian thanh toán']);
    foreach ($rows as $r) {
        $r[3] = ($r[3] === 'tien_mat') ? 'Tiền mặt' : 'Chuyển khoản';
        fputcsv($out, array_map('csv_an_toan', $r));
    }
    fclose($out);
    ghi_lich_su('xuat_bao_cao', 'Xuất CSV ' . $nhan_ky);
    exit;
}

// ---------- số liệu ----------
$kpi = ['doanh_thu' => 0, 'so_hd' => 0, 'so_ly' => 0, 'so_don' => 0];
$cot = [];        // du lieu bieu do: nhan => doanh thu
$top = [];
$sp_ban = [];
$hoa_dons = [];
$danh_muc = [];
$loi_he_thong = '';

try {
    $danh_muc = $conn->query("SELECT id, ten_dm FROM danh_muc ORDER BY id")->fetchAll();

    $st = $conn->prepare("SELECT COALESCE(SUM(tong_tien), 0) AS dt, COUNT(*) AS so_hd FROM hoa_don WHERE thoi_gian_thanh_toan >= ? AND thoi_gian_thanh_toan < ?");
    $st->execute([$tu, $den]);
    $r = $st->fetch();
    $kpi['doanh_thu'] = (int)$r['dt'];
    $kpi['so_hd'] = (int)$r['so_hd'];

    $st = $conn->prepare("SELECT COALESCE(SUM(ct.so_luong), 0) FROM chi_tiet_don_hang ct JOIN hoa_don hd ON hd.id_don_hang = ct.id_don_hang
                          WHERE hd.thoi_gian_thanh_toan >= ? AND hd.thoi_gian_thanh_toan < ?");
    $st->execute([$tu, $den]);
    $kpi['so_ly'] = (int)$st->fetchColumn();

    // số đơn = đơn tạo trong kỳ, k tính đơn đã hủy
    $st = $conn->prepare("SELECT COUNT(*) FROM don_hang WHERE thoi_gian_tao >= ? AND thoi_gian_tao < ? AND trang_thai_don <> 'da_huy'");
    $st->execute([$tu, $den]);
    $kpi['so_don'] = (int)$st->fetchColumn();

    // biểu đồ
    if ($ky === 'ngay') {
        $sql = "SELECT HOUR(thoi_gian_thanh_toan) AS k, SUM(tong_tien) AS v FROM hoa_don WHERE thoi_gian_thanh_toan >= ? AND thoi_gian_thanh_toan < ? GROUP BY k";
    } elseif ($ky === 'thang') {
        $sql = "SELECT DAY(thoi_gian_thanh_toan) AS k, SUM(tong_tien) AS v FROM hoa_don WHERE thoi_gian_thanh_toan >= ? AND thoi_gian_thanh_toan < ? GROUP BY k";
    } else {
        $sql = "SELECT MONTH(thoi_gian_thanh_toan) AS k, SUM(tong_tien) AS v FROM hoa_don WHERE thoi_gian_thanh_toan >= ? AND thoi_gian_thanh_toan < ? GROUP BY k";
    }
    $st = $conn->prepare($sql);
    $st->execute([$tu, $den]);
    $theo = [];
    foreach ($st->fetchAll() as $r) $theo[(int)$r['k']] = (int)$r['v'];

    if ($ky === 'ngay') {
        $khoang = range(6, 22);
        foreach (array_keys($theo) as $h) if (!in_array($h, $khoang, true)) $khoang[] = $h;
        sort($khoang);
        foreach ($khoang as $h) $cot[$h . 'h'] = $theo[$h] ?? 0;
    } elseif ($ky === 'thang') {
        $so_ngay = (int)date('t', $t);
        for ($d = 1; $d <= $so_ngay; $d++) $cot[(string)$d] = $theo[$d] ?? 0;
    } else {
        for ($mo = 1; $mo <= 12; $mo++) $cot['T' . $mo] = $theo[$mo] ?? 0;
    }

    // sp đã bán (bảng đầy đủ) + top 5 có lọc dm
    $st = $conn->prepare("SELECT m.id, m.ten_mon, dm.id AS id_dm, dm.ten_dm, SUM(ct.so_luong) AS so_ly, SUM(ct.thanh_tien) AS doanh_thu
                          FROM chi_tiet_don_hang ct
                          JOIN hoa_don hd ON hd.id_don_hang = ct.id_don_hang
                          JOIN mon_an m ON ct.id_mon = m.id JOIN danh_muc dm ON m.id_danh_muc = dm.id
                          WHERE hd.thoi_gian_thanh_toan >= ? AND hd.thoi_gian_thanh_toan < ?
                          GROUP BY m.id, m.ten_mon, dm.id, dm.ten_dm ORDER BY so_ly DESC, m.ten_mon");
    $st->execute([$tu, $den]);
    $sp_ban = $st->fetchAll();
    foreach ($sp_ban as $s) {
        if ($dm_loc === 0 || (int)$s['id_dm'] === $dm_loc) $top[] = $s;
    }
    $top = array_slice($top, 0, 5);

    // dsach hóa đơn
    $st = $conn->prepare("SELECT hd.*, d.ma_don, nv.ho_ten FROM hoa_don hd JOIN don_hang d ON hd.id_don_hang = d.id JOIN nhan_vien nv ON hd.id_nhan_vien = nv.id
                          WHERE hd.thoi_gian_thanh_toan >= ? AND hd.thoi_gian_thanh_toan < ? ORDER BY hd.id DESC LIMIT 100");
    $st->execute([$tu, $den]);
    $hoa_dons = $st->fetchAll();
} catch (PDOException $e) {
    error_log('[cafe_net_viet] bao cao loi: ' . $e->getMessage());
    $loi_he_thong = 'Không thể tạo báo cáo lúc này. Vui lòng thử lại sau.';
}

$co_du_lieu = ($kpi['so_hd'] > 0);
$max_cot = $cot ? max(max($cot), 1) : 1;
$nhan_bieu_do = ['ngay' => 'Doanh thu theo giờ', 'thang' => 'Doanh thu theo ngày', 'nam' => 'Doanh thu theo tháng'][$ky];

function url_bc($ky, $date, $extra = []) {
    return 'bao_cao.php?' . http_build_query(array_merge(['ky' => $ky, 'date' => $date], $extra));
}

// thanh điều khiển ở top bar
$nut = '';
foreach (['ngay' => 'Ngày', 'thang' => 'Tháng', 'nam' => 'Năm'] as $k => $ten) {
    $nut .= '<a href="' . esc(url_bc($k, $date)) . '" class="seg-btn' . ($k === $ky ? ' active' : '') . '">' . $ten . '</a>';
}
$top_bar_extra = '
    <form method="GET" action="bao_cao.php" style="display: flex; gap: 10px; align-items: center;">
        <div class="seg">' . $nut . '</div>
        <input type="hidden" name="ky" value="' . esc($ky) . '">
        <input type="date" name="date" value="' . esc($date) . '" class="form-control" style="width: 150px; padding: 6px 10px; font-size: 13px;" onchange="this.form.submit()">
        <a href="' . esc(url_bc($ky, $date, ['export' => 'csv'])) . '" class="btn btn-outline btn-sm">Xuất CSV</a>
    </form>';

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($loi !== ''): ?><div class="alert alert-danger"><?php echo esc($loi); ?></div><?php endif; ?>
<?php if ($loi_he_thong !== ''): ?>
    <div class="alert alert-danger"><?php echo esc($loi_he_thong); ?></div>
<?php else: ?>

<!-- hàng 1: kpi -->
<div class="kpi-grid kpi-grid-4">
    <div class="kpi-card"><div class="kpi-title">Tổng doanh thu</div><div class="kpi-value"><?php echo so_tien($kpi['doanh_thu']); ?></div></div>
    <div class="kpi-card"><div class="kpi-title">Số hóa đơn</div><div class="kpi-value"><?php echo $kpi['so_hd']; ?></div></div>
    <div class="kpi-card"><div class="kpi-title">Số ly đã bán</div><div class="kpi-value"><?php echo $kpi['so_ly']; ?></div></div>
    <div class="kpi-card"><div class="kpi-title">Số đơn hàng</div><div class="kpi-value"><?php echo $kpi['so_don']; ?></div></div>
</div>

<?php if (!$co_du_lieu): ?>
    <div class="card" style="text-align: center; color: #9ca3af; padding: 50px;">
        Không có dữ liệu doanh thu trong <?php echo esc($nhan_ky); ?>
    </div>
<?php else: ?>

<!-- hàng 2: biểu đồ + top sp -->
<div style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 24px; margin-bottom: 24px;">
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h3 style="font-size: 15px; font-weight: 700;"><?php echo $nhan_bieu_do; ?></h3>
            <span style="font-size: 12px; color: #6b7280;">Đơn vị: nghìn đồng</span>
        </div>
        <div class="chart-bar-container">
            <?php foreach ($cot as $nhan => $val): $h = $val > 0 ? max(3, round($val / $max_cot * 100)) : 0; ?>
                <div class="chart-bar-col">
                    <span class="chart-bar-value"><?php echo $val > 0 ? number_format($val / 1000, 0, ',', '.') : ''; ?></span>
                    <div class="chart-bar-pill" style="height: <?php echo $h; ?>%;"></div>
                    <span class="chart-bar-label"><?php echo esc($nhan); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 6px;">
            <h3 style="font-size: 15px; font-weight: 700;">Sản phẩm bán chạy</h3>
            <div style="display: flex; gap: 6px; font-size: 11px;">
                <a href="<?php echo esc(url_bc($ky, $date)); ?>" class="cat-btn <?php echo $dm_loc === 0 ? 'active' : ''; ?>" style="padding: 3px 8px; font-size: 11px;">Tất cả</a>
                <?php foreach ($danh_muc as $dm): ?>
                    <a href="<?php echo esc(url_bc($ky, $date, ['dm' => $dm['id']])); ?>" class="cat-btn <?php echo $dm_loc === (int)$dm['id'] ? 'active' : ''; ?>" style="padding: 3px 8px; font-size: 11px;"><?php echo esc($dm['ten_dm']); ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (empty($top)): ?>
            <div style="color: #9ca3af; text-align: center; padding: 20px 0; font-size: 13px;">Không có dữ liệu</div>
        <?php else: ?>
            <?php $max_ly = max((int)$top[0]['so_ly'], 1); ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($top as $i => $p): ?>
                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; margin-bottom: 4px;">
                            <span><?php echo ($i + 1) . '. ' . esc($p['ten_mon']); ?></span>
                            <span style="color: #15382b;"><?php echo (int)$p['so_ly']; ?> ly</span>
                        </div>
                        <div style="background: #f3f4f6; height: 8px; border-radius: 4px; overflow: hidden;">
                            <div style="background: #15382b; height: 100%; width: <?php echo round($p['so_ly'] / $max_ly * 100); ?>%; border-radius: 4px;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- hàng 3: bảng sp đã bán -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb;"><h3 style="font-size: 15px; font-weight: 700;">Sản phẩm đã bán trong <?php echo esc($nhan_ky); ?></h3></div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Món</th><th>Danh mục</th><th style="text-align: right;">Số ly</th><th style="text-align: right;">Doanh thu</th></tr></thead>
            <tbody>
                <?php foreach ($sp_ban as $s): ?>
                    <tr>
                        <td style="font-weight: 600;"><?php echo esc($s['ten_mon']); ?></td>
                        <td><?php echo esc($s['ten_dm']); ?></td>
                        <td style="text-align: right;"><?php echo (int)$s['so_ly']; ?></td>
                        <td style="text-align: right; font-weight: 600;"><?php echo so_tien($s['doanh_thu']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- hàng 4: dsach hóa đơn -->
<div class="card" style="padding: 0; overflow: hidden;">
    <div style="padding: 16px 20px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center;">
        <h3 style="font-size: 15px; font-weight: 700;">Hóa đơn trong <?php echo esc($nhan_ky); ?></h3>
        <span style="font-size: 12px; color: #6b7280;">
            Bấm một hóa đơn để xem chi tiết<?php echo $kpi['so_hd'] > 100 ? ' · hiển thị 100 hóa đơn mới nhất, xuất CSV để lấy đủ' : ''; ?>
        </span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>Mã hóa đơn</th><th>Mã đơn</th><th>Thu ngân</th><th>Thời gian</th><th>Phương thức</th><th style="text-align: right;">Tổng tiền</th></tr>
            </thead>
            <tbody>
                <?php foreach ($hoa_dons as $hd): ?>
                    <tr style="cursor: pointer;" onclick="window.location='hoa_don.php?id=<?php echo (int)$hd['id']; ?>'">
                        <td style="font-weight: 700; color: #15382b;"><?php echo esc($hd['ma_hoa_don']); ?></td>
                        <td><?php echo esc($hd['ma_don']); ?></td>
                        <td><?php echo esc($hd['ho_ten']); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($hd['thoi_gian_thanh_toan'])); ?></td>
                        <td><?php echo $hd['phuong_thuc'] === 'tien_mat' ? 'Tiền mặt' : 'Chuyển khoản'; ?></td>
                        <td style="text-align: right; font-weight: 700;"><?php echo so_tien($hd['tong_tien']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
