<?php
// chạy bằng dòng lệnh (windows task scheduler lúc 00:00): php timer_sao_luu.php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Chỉ chạy bằng dòng lệnh.');
}
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/timer.php';

timer_sao_luu_tu_dong($conn);
echo "Timer sao luu da chay xong\n";
