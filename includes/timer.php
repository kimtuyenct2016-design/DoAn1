<?php
// timer (scheduler): tự động backup csdl mỗi ngày lúc 00:00
// cách chạy: (1) lazy - lần truy cập đầu tiên trong ngày sẽ tạo bản backup, hoặc
// (2) đặt windows task scheduler chạy "php timer_sao_luu.php" lúc 00:00 (xem README)

define('THU_MUC_SAO_LUU', __DIR__ . '/../backups');

function dinh_dang_dung_luong($bytes) {
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    return round($bytes / 1024, 1) . ' KB';
}

function chuan_bi_thu_muc_sao_luu() {
    if (!is_dir(THU_MUC_SAO_LUU)) {
        mkdir(THU_MUC_SAO_LUU, 0755, true);
    }
    // chặn truy cập trực tiếp qua web, chỉ tải về qua sao_luu.php (có kt quyền)
    if (!file_exists(THU_MUC_SAO_LUU . '/.htaccess')) {
        file_put_contents(THU_MUC_SAO_LUU . '/.htaccess', "Require all denied\n");
    }
}

// dump toàn bộ bảng ra file .sql bằng pdo (k cần mysqldump nên chạy được trên xampp)
function sao_luu_tao_file(PDO $conn, $loai) {
    chuan_bi_thu_muc_sao_luu();
    $ten_file = 'backup_' . ($loai === 'tu_dong' ? 'auto' : 'manual') . '_' . date('Ymd_His') . '.sql';
    $duong_dan = THU_MUC_SAO_LUU . '/' . $ten_file;

    $f = fopen($duong_dan, 'wb');
    if (!$f) throw new RuntimeException('Không ghi được file sao lưu');

    fwrite($f, "-- sao luu cafe_net_viet luc " . date('Y-m-d H:i:s') . "\n");
    fwrite($f, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

    $bang = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    foreach ($bang as $b) {
        $t = $b[0];
        $create = $conn->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        fwrite($f, "DROP TABLE IF EXISTS `$t`;\n" . $create[1] . ";\n\n");

        $rs = $conn->query("SELECT * FROM `$t`");
        $cot = null;
        $lo = [];
        while ($row = $rs->fetch(PDO::FETCH_ASSOC)) {
            if ($cot === null) {
                $cot = '`' . implode('`, `', array_keys($row)) . '`';
            }
            $gt = [];
            foreach ($row as $v) {
                $gt[] = ($v === null) ? 'NULL' : $conn->quote((string)$v);
            }
            $lo[] = '(' . implode(', ', $gt) . ')';
            if (count($lo) >= 200) {
                fwrite($f, "INSERT INTO `$t` ($cot) VALUES\n" . implode(",\n", $lo) . ";\n");
                $lo = [];
            }
        }
        if ($lo) {
            fwrite($f, "INSERT INTO `$t` ($cot) VALUES\n" . implode(",\n", $lo) . ";\n");
        }
        fwrite($f, "\n");
    }
    fwrite($f, "SET FOREIGN_KEY_CHECKS = 1;\n");
    fclose($f);

    $st = $conn->prepare("INSERT INTO sao_luu (ten_file, dung_luong, loai) VALUES (?, ?, ?)");
    $st->execute([$ten_file, dinh_dang_dung_luong(filesize($duong_dan)), $loai]);
    return $ten_file;
}

// gọi ở header.php: hôm nay chưa có bản tự động thì tạo
function timer_sao_luu_tu_dong(PDO $conn) {
    try {
        $da_co = $conn->query("SELECT COUNT(*) FROM sao_luu WHERE loai = 'tu_dong' AND DATE(thoi_gian) = CURDATE()")->fetchColumn();
        if ($da_co == 0) {
            $ten = sao_luu_tao_file($conn, 'tu_dong');
            ghi_lich_su('sao_luu_tu_dong', 'Timer tạo bản sao lưu ' . $ten, null, 'timer');
        }
    } catch (Throwable $e) {
        error_log('[cafe_net_viet] timer sao luu loi: ' . $e->getMessage());
    }
}
