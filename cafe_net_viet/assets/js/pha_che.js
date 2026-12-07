// js mh pc (kds) + bảng tt món
var kdsData = null;       // du lieu moi nhat tu server
var donDangChoThietBi = 0; // don dang cho chon thiet bi khac (e2)

// ---------- lấy đơn tự động, khỏi f5 ----------
function loadKdsOrders() {
    if (!document.getElementById('kds_col_cho_xu_ly')) return; // thu ngan ko co kds
    callApi('api/api_pha_che.php?action=get_orders').then(function (res) {
        var loi = document.getElementById('kds_loi');
        if (res.status !== 'success') {
            if (loi) loi.style.display = 'inline';
            return;
        }
        if (loi) loi.style.display = 'none';
        kdsData = res.data;
        veLaiKds();
    });
}

function sapXep(ds) {
    var kieu = document.getElementById('kds_sap_xep').value;
    var out = ds.slice();
    out.sort(function (a, b) { return kieu === 'cu' ? a.id - b.id : b.id - a.id; });
    return out;
}

function veLaiKds() {
    if (!kdsData) return;
    var loc = document.getElementById('kds_loc').value;

    document.getElementById('count_cho_xu_ly').innerText = kdsData.cho_xu_ly.length;
    document.getElementById('count_dang_pha_che').innerText = kdsData.dang_pha_che.length;
    document.getElementById('count_hoan_thanh').innerText = kdsData.hoan_thanh.length;

    // lọc: chưa làm / đang làm / tất cả
    document.getElementById('kds_wrap_cho_xu_ly').style.display = (loc === 'dang_lam') ? 'none' : '';
    document.getElementById('kds_wrap_dang_pha_che').style.display = (loc === 'chua_lam') ? 'none' : '';
    document.getElementById('kds_wrap_hoan_thanh').style.display = (loc === 'all') ? '' : 'none';

    veCot('kds_col_cho_xu_ly', sapXep(kdsData.cho_xu_ly), 'cho', 'Không có món cần chuẩn bị');
    veCot('kds_col_dang_pha_che', sapXep(kdsData.dang_pha_che), 'dang', 'Không có món cần chuẩn bị');
    veCot('kds_col_hoan_thanh', kdsData.hoan_thanh, 'xong', 'Chưa có đơn hoàn thành');
}

function veCot(idCot, ds, loai, rong) {
    var col = document.getElementById(idCot);
    if (ds.length === 0) {
        col.innerHTML = '<div style="text-align:center; color:#9ca3af; margin-top:30px; font-size:13px;">' + esc(rong) + '</div>';
        return;
    }
    var html = '';
    ds.forEach(function (o) {
        var vien = (loai === 'dang') ? ' style="border-left: 4px solid #f59e0b;"' : (loai === 'xong' ? ' style="border-left: 4px solid #10b981; opacity: 0.9;"' : '');
        html += '<div class="kds-card"' + vien + '>' +
            '<div class="kds-card-header"><span style="color:#15382b;">' + esc(o.ma_don) + '</span>' +
            '<span style="color:#6b7280; font-weight:normal; font-size:12px;">' + esc(o.time_ago) + '</span></div>' +
            '<div style="font-size:12px; color:#4b5563; margin-bottom:8px;">Thiết bị nhận món: <strong>' + esc(o.thiet_bi_nhan_mon) + '</strong></div>' +
            '<div class="kds-items-list">' + veMon(o, loai === 'dang') + '</div>';

        if (loai === 'cho') {
            html += '<div class="kds-actions"><button type="button" class="btn btn-primary btn-sm" onclick="doiTrangThaiDon(' + o.id + ', \'dang_pha_che\')">Bắt đầu pha</button></div>';
        } else if (loai === 'dang') {
            html += '<div class="kds-actions"><button type="button" class="btn btn-primary btn-sm" onclick="doiTrangThaiDon(' + o.id + ', \'hoan_thanh\')">Hoàn thành & gọi khách</button></div>';
        } else {
            html += '<div style="font-size:11px; color:#065f46; background:#d1fae5; padding:6px; border-radius:6px; text-align:center; margin-top:6px;">Đã gọi thiết bị ' + esc(o.thiet_bi_nhan_mon) + ' · khách nhận món</div>';
        }
        html += '</div>';
    });
    col.innerHTML = html;
}

// từng dòng món, đơn đang pha có nút báo thiếu từng món
function veMon(order, coNutBaoThieu) {
    var html = '';
    order.items.forEach(function (it) {
        var het = it.trang_thai_mon !== 'dang_ban';
        html += '<div style="border-bottom: 1px dashed #f3f4f6; padding-bottom: 4px;">' +
            '<div class="kds-item-row"><strong>' + it.so_luong + '× ' + esc(it.ten_mon) + '</strong>' +
            (het ? ' <span class="badge badge-danger">Hết</span>' : '') +
            (coNutBaoThieu && !het ? ' <button type="button" class="link-btn" style="color:#b45309;" onclick="baoThieu(' + order.id + ', ' + it.id + ', \'' + esc(it.ten_mon).replace(/&#39;/g, '') + '\')">Báo thiếu</button>' : '') +
            '</div>' +
            (it.ghi_chu ? '<div class="kds-item-note">Ghi chú: ' + esc(it.ghi_chu) + '</div>' : '') +
            '</div>';
    });
    return html;
}

// ---------- đổi tt đơn ----------
function doiTrangThaiDon(orderId, trangThai, extra) {
    var data = { order_id: orderId, new_status: trangThai };
    if (extra) Object.keys(extra).forEach(function (k) { data[k] = extra[k]; });

    callApi('api/api_pha_che.php?action=update_status', data).then(function (res) {
        if (res.status === 'success') {
            toast(res.message, 'ok');
            dongModalThietBi();
        } else if (res.code === 'thiet_bi_loi') {
            moModalThietBi(orderId, res.message, res.thiet_bi_ranh || []); // e2
        } else {
            toast(res.message || 'Không cập nhật được đơn hàng', 'error');
        }
        loadKdsOrders();
    });
}

// ---------- e2: tb bị lỗi ----------
function moModalThietBi(orderId, msg, dsRanh) {
    donDangChoThietBi = orderId;
    document.getElementById('device_modal_msg').innerText = msg + (dsRanh.length ? ' Chọn thiết bị khác để gọi khách:' : ' Hiện không còn thiết bị trống, hãy báo khách trực tiếp.');
    var html = '';
    dsRanh.forEach(function (ma) {
        html += '<button type="button" class="btn btn-primary btn-sm" onclick="doiThietBi(\'' + esc(ma) + '\')">Thiết bị ' + esc(ma) + '</button>';
    });
    document.getElementById('device_modal_list').innerHTML = html;
    document.getElementById('device_modal').classList.add('show');
}

function dongModalThietBi() {
    var m = document.getElementById('device_modal');
    if (m) m.classList.remove('show');
    donDangChoThietBi = 0;
}

function doiThietBi(ma) {
    if (donDangChoThietBi) doiTrangThaiDon(donDangChoThietBi, 'hoan_thanh', { thiet_bi_moi: ma });
}

function hoanThanhKhongThietBi() {
    if (donDangChoThietBi) doiTrangThaiDon(donDangChoThietBi, 'hoan_thanh', { bo_qua_thiet_bi: '1' });
}

// ---------- báo thiếu nl ----------
function baoThieu(orderId, itemId, tenMon) {
    if (!confirm('Báo thiếu nguyên liệu cho món này? Trạng thái món sẽ chuyển sang "Hết".')) return;
    callApi('api/api_pha_che.php?action=bao_thieu', { order_id: orderId, item_id: itemId }).then(function (res) {
        toast(res.message || 'Có lỗi xảy ra', res.status === 'success' ? 'ok' : 'error');
        if (res.status === 'success') {
            capNhatDongTinhTrang(null, 'het', tenMon);
            loadKdsOrders();
        }
    });
}

// ---------- bảng tt món (bulk) ----------
function dsMonDaChon() {
    return Array.prototype.map.call(document.querySelectorAll('.stock-check:checked'), function (c) { return c.value; });
}

function doiTinhTrangDaChon(trangThai) {
    var ids = dsMonDaChon();
    if (ids.length === 0) {
        toast('Vui lòng chọn ít nhất một món', 'error');
        return;
    }
    callApi('api/api_trang_thai_mon.php', { ids: ids, trang_thai: trangThai }).then(function (res) {
        toast(res.message || 'Có lỗi xảy ra', res.status === 'success' ? 'ok' : 'error');
        if (res.status === 'success') {
            ids.forEach(function (id) { capNhatDongTinhTrang(id, trangThai); });
            document.querySelectorAll('.stock-check').forEach(function (c) { c.checked = false; });
            var all = document.getElementById('stock_check_all');
            if (all) all.checked = false;
            loadKdsOrders();
        }
    });
}

// cập nhật 1 dòng trong bảng tt mà k cần reload
function capNhatDongTinhTrang(id, trangThai) {
    var row = id ? document.querySelector('.stock-toggle-item[data-id="' + id + '"]') : null;
    if (!row) return;
    var con = (trangThai === 'dang_ban');
    var ten = row.querySelector('.stock-name');
    ten.style.color = con ? '' : '#9ca3af';
    ten.style.textDecoration = con ? '' : 'line-through';
    var b = row.querySelector('.stock-badge');
    b.textContent = con ? 'Còn' : 'Hết';
    b.className = 'badge stock-badge ' + (con ? 'badge-success' : 'badge-danger');
}

// đồng bộ bảng tt theo sv (người khác vừa đổi)
function lamMoiBangTinhTrang() {
    if (!document.getElementById('stock_list')) return;
    callApi('api/api_trang_thai_mon.php?action=list').then(function (res) {
        if (res.status !== 'success') return;
        res.data.forEach(function (m) { capNhatDongTinhTrang(m.id, m.trang_thai); });
    });
}

document.addEventListener('DOMContentLoaded', function () {
    var all = document.getElementById('stock_check_all');
    if (all) {
        all.addEventListener('change', function () {
            document.querySelectorAll('.stock-check').forEach(function (c) { c.checked = all.checked; });
        });
    }
    loadKdsOrders();
    setInterval(loadKdsOrders, 3000);
    setInterval(lamMoiBangTinhTrang, 8000);
});
