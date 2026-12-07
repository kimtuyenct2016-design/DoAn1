# Hệ thống quản lý bán hàng Cà phê Nét Việt

Đồ án 1 - CTUT. PHP 8 + MySQL/MariaDB (XAMPP), JS/CSS thuần. Mã nguồn bám theo file đặc tả `HỆ THỐNG QUẢN LÝ BÁN HÀNG CÀ PHÊ NÉT VIỆT - PHẠM KHẮC ĐẠT.docx`.

## Cài đặt (XAMPP)

1. Chép thư mục `cafe_net_viet` vào `C:\xampp\htdocs\`.
2. Bật Apache + MySQL, mở phpMyAdmin → Import file `database.sql` (tự tạo CSDL `cafe_net_viet` và dữ liệu mẫu).
3. Nếu MySQL có mật khẩu root, sửa `config/db.php`.
4. Mở `http://localhost/cafe_net_viet/`.

## Tài khoản mẫu (mật khẩu: `123456`)

| Vai trò | Tên đăng nhập |
|---|---|
| Quản lý | `quanly01` |
| Thu ngân | `thungan01`, `thungan02` |
| Pha chế | `phache01`, `phache02` |

Đổi mật khẩu trước khi sử dụng thật. Mã OTP quên mật khẩu đang ở chế độ demo (hiện trên màn hình): đặt `OTP_DEMO_MODE` = `false` trong `config/db.php` khi có kênh gửi SMS thật.

## Cấu trúc

```
config/db.php            kết nối PDO, hằng số cấu hình
includes/auth.php        session, CSRF, phân quyền, nhật ký hoạt động
includes/timer.php       tác nhân Timer sao lưu
includes/header|sidebar|footer.php
dang_nhap / dang_xuat / quen_mat_khau / tai_khoan .php   đăng nhập, đăng xuất, quên mật khẩu, tài khoản
nhan_vien.php            quản lý nhân viên + phân quyền
thuc_don.php             quản lý thực đơn
tao_don.php              tạo đơn
thanh_toan.php, hoa_don.php   thanh toán, tách hóa đơn, in hóa đơn
pha_che.php + api/       màn hình pha chế, tình trạng món
lich_su_don.php          lịch sử đơn
bao_cao.php              báo cáo doanh thu
sao_luu.php, timer_sao_luu.php   sao lưu
backups/                 file sao lưu (tự tạo, bị chặn truy cập trực tiếp)
```

## Luồng nghiệp vụ chính

Thu ngân tạo đơn → pha chế nhận, pha, bấm hoàn thành (thiết bị nhận món rung/gọi khách) → thu ngân mở **Thanh toán** để thanh toán đơn đã hoàn thành → hệ thống xuất hóa đơn. Đơn chưa hoàn thành pha chế không thanh toán được.

## Timer sao lưu 00:00

Mặc định hệ thống tự tạo một bản sao lưu mỗi ngày ở lần truy cập đầu tiên. Để chạy đúng 00:00, tạo tác vụ trong Windows Task Scheduler:

```
Chương trình: C:\xampp\php\php.exe
Đối số:       C:\xampp\htdocs\cafe_net_viet\timer_sao_luu.php
Kích hoạt:    hằng ngày, 00:00
```

## Bảo mật

Mật khẩu mã hóa bcrypt, form có token CSRF, truy vấn dùng prepared statements, dữ liệu xuất ra được escape, ghi nhật ký hoạt động.
