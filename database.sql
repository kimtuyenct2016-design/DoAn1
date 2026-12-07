-- csdl he thong quan ly ban hang ca phe net viet
-- anh xa theo chuong 4 file word: moi lop = 1 bang, 1-N them khoa ngoai o phia N,
-- don_hang 1-1 voi hoa_don (unique id_don_hang), don_hang N-N voi mon_an qua chi_tiet_don_hang
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS `cafe_net_viet` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `cafe_net_viet`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `sao_luu`;
DROP TABLE IF EXISTS `ma_xac_nhan`;
DROP TABLE IF EXISTS `lich_su_hoat_dong`;
DROP TABLE IF EXISTS `hoa_don`;
DROP TABLE IF EXISTS `chi_tiet_don_hang`;
DROP TABLE IF EXISTS `don_hang`;
DROP TABLE IF EXISTS `thiet_bi_nhan_mon`;
DROP TABLE IF EXISTS `lich_su_thuc_don`;
DROP TABLE IF EXISTS `mon_an`;
DROP TABLE IF EXISTS `danh_muc`;
DROP TABLE IF EXISTS `nhan_vien`;
SET FOREIGN_KEY_CHECKS = 1;

-- nhan_vien
CREATE TABLE `nhan_vien` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_nv` VARCHAR(20) NOT NULL UNIQUE,
  `ho_ten` VARCHAR(100) NOT NULL,
  `so_dien_thoai` VARCHAR(20) NOT NULL,
  `vai_tro` ENUM('quan_ly', 'thu_ngan', 'pha_che') NOT NULL,
  `ten_dang_nhap` VARCHAR(50) NOT NULL UNIQUE,
  `mat_khau` VARCHAR(255) NOT NULL,
  `trang_thai` TINYINT(1) NOT NULL DEFAULT 1,
  `ngay_tao` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- danh_muc
CREATE TABLE `danh_muc` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_dm` VARCHAR(20) NOT NULL UNIQUE,
  `ten_dm` VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- mon_an (ma duy nhat, thuoc 1 danh muc, co trang thai dang_ban/het/ngung_ban)
CREATE TABLE `mon_an` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_mon` VARCHAR(20) NOT NULL UNIQUE,
  `ten_mon` VARCHAR(100) NOT NULL UNIQUE,
  `id_danh_muc` INT NOT NULL,
  `gia_ban` DECIMAL(12, 0) NOT NULL,
  `trang_thai` ENUM('dang_ban', 'het', 'ngung_ban') NOT NULL DEFAULT 'dang_ban',
  `ngay_tao` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `chk_mon_gia` CHECK (`gia_ban` > 0),
  CONSTRAINT `fk_mon_dm` FOREIGN KEY (`id_danh_muc`) REFERENCES `danh_muc`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- thiet bi nhan mon (the rung / chuong bao)
CREATE TABLE `thiet_bi_nhan_mon` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_thiet_bi` VARCHAR(20) NOT NULL UNIQUE,
  `trang_thai` ENUM('san_sang', 'dang_dung', 'loi') NOT NULL DEFAULT 'san_sang'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- lich su thay doi thuc don (id_mon cho phep null de giu log khi mon bi xoa)
CREATE TABLE `lich_su_thuc_don` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_mon` INT NULL,
  `id_nhan_vien` INT NOT NULL,
  `noi_dung` VARCHAR(255) NOT NULL,
  `thoi_gian` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_lstd_mon` FOREIGN KEY (`id_mon`) REFERENCES `mon_an`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_lstd_nv` FOREIGN KEY (`id_nhan_vien`) REFERENCES `nhan_vien`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- don_hang
CREATE TABLE `don_hang` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_don` VARCHAR(20) NOT NULL UNIQUE,
  `id_nhan_vien` INT NOT NULL,
  `thiet_bi_nhan_mon` VARCHAR(20) NOT NULL,
  `tong_tien` DECIMAL(12, 0) NOT NULL DEFAULT 0,
  `trang_thai_don` ENUM('cho_xu_ly', 'dang_pha_che', 'hoan_thanh', 'da_huy') NOT NULL DEFAULT 'cho_xu_ly',
  `trang_thai_thanh_toan` ENUM('chua_thanh_toan', 'da_thanh_toan') NOT NULL DEFAULT 'chua_thanh_toan',
  `thoi_gian_tao` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `thoi_gian_cap_nhat` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `chk_don_tong` CHECK (`tong_tien` >= 0),
  CONSTRAINT `fk_don_nv` FOREIGN KEY (`id_nhan_vien`) REFERENCES `nhan_vien`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- chi_tiet_don_hang (bang trung gian don_hang - mon_an)
CREATE TABLE `chi_tiet_don_hang` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_don_hang` INT NOT NULL,
  `id_mon` INT NOT NULL,
  `so_luong` INT NOT NULL DEFAULT 1,
  `don_gia` DECIMAL(12, 0) NOT NULL,
  `thanh_tien` DECIMAL(12, 0) NOT NULL,
  `ghi_chu` VARCHAR(255) NOT NULL DEFAULT '',
  CONSTRAINT `chk_ct_sl` CHECK (`so_luong` > 0),
  CONSTRAINT `chk_ct_gia` CHECK (`don_gia` > 0),
  CONSTRAINT `fk_ct_don` FOREIGN KEY (`id_don_hang`) REFERENCES `don_hang`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ct_mon` FOREIGN KEY (`id_mon`) REFERENCES `mon_an`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- hoa_don (quan he 1-1 voi don_hang => unique id_don_hang)
CREATE TABLE `hoa_don` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ma_hoa_don` VARCHAR(20) NOT NULL UNIQUE,
  `id_don_hang` INT NOT NULL UNIQUE,
  `id_nhan_vien` INT NOT NULL,
  `phuong_thuc` ENUM('tien_mat', 'chuyen_khoan') NOT NULL DEFAULT 'tien_mat',
  `tong_tien` DECIMAL(12, 0) NOT NULL,
  `tien_khach_dua` DECIMAL(12, 0) NOT NULL DEFAULT 0,
  `tien_thua` DECIMAL(12, 0) NOT NULL DEFAULT 0,
  `trang_thai` ENUM('da_thanh_toan') NOT NULL DEFAULT 'da_thanh_toan',
  `thoi_gian_thanh_toan` DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `chk_hd_tong` CHECK (`tong_tien` > 0),
  CONSTRAINT `fk_hd_don` FOREIGN KEY (`id_don_hang`) REFERENCES `don_hang`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_hd_nv` FOREIGN KEY (`id_nhan_vien`) REFERENCES `nhan_vien`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- nhat ky hoat dong: dang nhap/dang xuat/doi mat khau/thao tac quan tri (NFR bao mat, UC009-012)
CREATE TABLE `lich_su_hoat_dong` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_nhan_vien` INT NULL,
  `ten_dang_nhap` VARCHAR(50) NOT NULL DEFAULT '',
  `hanh_dong` VARCHAR(40) NOT NULL,
  `noi_dung` VARCHAR(255) NOT NULL DEFAULT '',
  `dia_chi_ip` VARCHAR(45) NOT NULL DEFAULT '',
  `thoi_gian` DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_lshd_tg` (`thoi_gian`),
  KEY `idx_lshd_hd` (`hanh_dong`, `ten_dang_nhap`, `thoi_gian`),
  CONSTRAINT `fk_lshd_nv` FOREIGN KEY (`id_nhan_vien`) REFERENCES `nhan_vien`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ma xac nhan quen mat khau (otp luu dang hash, het han sau 5 phut)
CREATE TABLE `ma_xac_nhan` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `id_nhan_vien` INT NOT NULL,
  `ten_dang_nhap` VARCHAR(50) NOT NULL,
  `so_dien_thoai` VARCHAR(20) NOT NULL,
  `otp` VARCHAR(64) NOT NULL,
  `het_han` DATETIME NOT NULL,
  `so_lan_sai` TINYINT NOT NULL DEFAULT 0,
  `da_dung` TINYINT(1) NOT NULL DEFAULT 0,
  `ngay_tao` DATETIME DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_mxn_tao` (`ten_dang_nhap`, `ngay_tao`),
  CONSTRAINT `fk_mxn_nv` FOREIGN KEY (`id_nhan_vien`) REFERENCES `nhan_vien`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- cac ban sao luu do timer / quan ly tao (file nam trong thu muc backups/)
CREATE TABLE `sao_luu` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ten_file` VARCHAR(255) NOT NULL,
  `dung_luong` VARCHAR(50) NOT NULL,
  `loai` ENUM('tu_dong', 'thu_cong') NOT NULL DEFAULT 'tu_dong',
  `thoi_gian` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- du lieu mau. mat khau cua ca 5 tai khoan la 123456 (bcrypt), doi sau khi nop bai
INSERT INTO `nhan_vien` (`id`, `ma_nv`, `ho_ten`, `so_dien_thoai`, `vai_tro`, `ten_dang_nhap`, `mat_khau`) VALUES
(1, 'NV01', 'Tô Tấn Thịnh', '0901234023', 'quan_ly', 'quanly01', '$2y$10$g5K2RKztL5U/JlPd6f0KAuJYzqnGmQzBJa196AK9zHyIFvL6LsjUW'),
(2, 'NV02', 'Phạm Khắc Đạt', '0901234025', 'thu_ngan', 'thungan01', '$2y$10$g5K2RKztL5U/JlPd6f0KAuJYzqnGmQzBJa196AK9zHyIFvL6LsjUW'),
(3, 'NV03', 'Nguyễn Thị Mai', '0901234003', 'thu_ngan', 'thungan02', '$2y$10$g5K2RKztL5U/JlPd6f0KAuJYzqnGmQzBJa196AK9zHyIFvL6LsjUW'),
(4, 'NV04', 'La Thanh Sơn', '0901234015', 'pha_che', 'phache01', '$2y$10$g5K2RKztL5U/JlPd6f0KAuJYzqnGmQzBJa196AK9zHyIFvL6LsjUW'),
(5, 'NV05', 'Hoàng Văn Em', '0901234005', 'pha_che', 'phache02', '$2y$10$g5K2RKztL5U/JlPd6f0KAuJYzqnGmQzBJa196AK9zHyIFvL6LsjUW');

INSERT INTO `danh_muc` (`id`, `ma_dm`, `ten_dm`) VALUES
(1, 'DM01', 'Cà phê'),
(2, 'DM02', 'Trà'),
(3, 'DM03', 'Nước ép');

INSERT INTO `mon_an` (`id`, `ma_mon`, `ten_mon`, `id_danh_muc`, `gia_ban`, `trang_thai`) VALUES
(1, 'SP01', 'Cà phê đen', 1, 25000, 'dang_ban'),
(2, 'SP02', 'Cà phê sữa', 1, 29000, 'dang_ban'),
(3, 'SP03', 'Bạc xỉu', 1, 32000, 'dang_ban'),
(4, 'SP04', 'Trà đào', 2, 35000, 'dang_ban'),
(5, 'SP05', 'Trà vải', 2, 35000, 'dang_ban'),
(6, 'SP06', 'Trà tắc', 2, 25000, 'dang_ban'),
(7, 'SP07', 'Nước ép cam', 3, 40000, 'dang_ban'),
(8, 'SP08', 'Nước ép dưa hấu', 3, 38000, 'het'),
(9, 'SP09', 'Nước ép ổi', 3, 38000, 'ngung_ban');

-- 12 thiet bi: 03, 07, 09 dang gan cho don chua xong; 11 bi loi (de thu ngoai le E1 uc001)
INSERT INTO `thiet_bi_nhan_mon` (`ma_thiet_bi`, `trang_thai`) VALUES
('01', 'san_sang'),
('02', 'san_sang'),
('03', 'dang_dung'),
('04', 'san_sang'),
('05', 'san_sang'),
('06', 'san_sang'),
('07', 'dang_dung'),
('08', 'san_sang'),
('09', 'dang_dung'),
('10', 'san_sang'),
('11', 'loi'),
('12', 'san_sang');

INSERT INTO `lich_su_thuc_don` (`id_mon`, `id_nhan_vien`, `noi_dung`, `thoi_gian`) VALUES
(4, 1, 'Đổi giá Trà đào: 32.000đ → 35.000đ', '2026-11-01 13:20:00'),
(9, 1, 'Ngừng kinh doanh Nước ép ổi', '2026-10-31 09:05:00'),
(9, 1, 'Thêm món Nước ép ổi', '2026-10-30 16:40:00');

-- don 1 huy; don 2,3,4 hoan thanh + da thanh toan; don 5 dang pha; don 6,7 cho xu ly
INSERT INTO `don_hang` (`id`, `ma_don`, `id_nhan_vien`, `thiet_bi_nhan_mon`, `tong_tien`, `trang_thai_don`, `trang_thai_thanh_toan`, `thoi_gian_tao`) VALUES
(1, '#0121', 2, '01', 32000, 'da_huy', 'chua_thanh_toan', '2026-11-01 13:30:00'),
(2, '#0122', 2, '04', 79000, 'hoan_thanh', 'da_thanh_toan', '2026-11-01 13:41:00'),
(3, '#0123', 3, '02', 29000, 'hoan_thanh', 'da_thanh_toan', '2026-11-01 13:58:00'),
(4, '#0124', 3, '05', 35000, 'hoan_thanh', 'da_thanh_toan', '2026-11-01 14:03:00'),
(5, '#0125', 2, '07', 415000, 'dang_pha_che', 'chua_thanh_toan', '2026-11-01 14:05:00'),
(6, '#0126', 2, '03', 75000, 'cho_xu_ly', 'chua_thanh_toan', '2026-11-01 14:10:00'),
(7, '#0127', 2, '09', 40000, 'cho_xu_ly', 'chua_thanh_toan', '2026-11-01 14:12:00');

INSERT INTO `chi_tiet_don_hang` (`id_don_hang`, `id_mon`, `so_luong`, `don_gia`, `thanh_tien`, `ghi_chu`) VALUES
(1, 3, 1, 32000, 32000, ''),
(2, 1, 1, 25000, 25000, ''),
(2, 6, 1, 25000, 25000, ''),
(2, 2, 1, 29000, 29000, ''),
(3, 2, 1, 29000, 29000, ''),
(4, 5, 1, 35000, 35000, ''),
(5, 2, 12, 29000, 348000, 'ít đường'),
(5, 4, 1, 35000, 35000, 'không đá'),
(5, 3, 1, 32000, 32000, ''),
(6, 6, 2, 25000, 50000, 'ít đá'),
(6, 1, 1, 25000, 25000, ''),
(7, 7, 1, 40000, 40000, '');

-- tong tien hoa don khop voi tong tien don (79.000 / 29.000 / 35.000)
INSERT INTO `hoa_don` (`id`, `ma_hoa_don`, `id_don_hang`, `id_nhan_vien`, `phuong_thuc`, `tong_tien`, `tien_khach_dua`, `tien_thua`, `thoi_gian_thanh_toan`) VALUES
(1, 'HD0040', 2, 2, 'tien_mat', 79000, 100000, 21000, '2026-11-01 15:55:00'),
(2, 'HD0041', 3, 3, 'chuyen_khoan', 29000, 29000, 0, '2026-11-01 16:08:00'),
(3, 'HD0042', 4, 3, 'tien_mat', 35000, 50000, 15000, '2026-11-01 16:21:00');
