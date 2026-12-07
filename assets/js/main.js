// js dùng chung

// escape html trước khi nhét vào innerHTML (chống xss từ tên món / gc)
function esc(s) {
    return String(s == null ? '' : s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatVND(amount) {
    return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount);
}

function csrfToken() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
}

// gọi api: tự gắn csrf token, luôn trả {status, msg, ...} kể cả khi sv lỗi
function callApi(url, data) {
    var opts = { credentials: 'same-origin', headers: { 'X-CSRF-Token': csrfToken() } };
    if (data) {
        var fd = new FormData();
        Object.keys(data).forEach(function (k) {
            if (Array.isArray(data[k])) {
                data[k].forEach(function (v) { fd.append(k + '[]', v); });
            } else {
                fd.append(k, data[k]);
            }
        });
        opts.method = 'POST';
        opts.body = fd;
    }
    return fetch(url, opts).then(function (res) {
        return res.json().catch(function () {
            return { status: 'error', message: 'Máy chủ trả về dữ liệu không hợp lệ' };
        });
    }).catch(function () {
        return { status: 'error', message: 'Không thể kết nối hệ thống' };
    });
}

// tbao nhỏ góc phải mh
function toast(msg, type) {
    var box = document.getElementById('toast_box');
    if (!box) {
        box = document.createElement('div');
        box.id = 'toast_box';
        document.body.appendChild(box);
    }
    var t = document.createElement('div');
    t.className = 'toast ' + (type === 'error' ? 'toast-error' : 'toast-ok');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(function () { t.classList.add('hide'); }, 3200);
    setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 3700);
}
