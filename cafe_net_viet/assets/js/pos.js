// js xử lý giỏ hàng pos cho tn
var cart = [];
var activeKeypadIndex = -1;
var keypadValue = '';
var SL_TOI_DA = 99;

// thêm món vào giỏ, trùng thì tăng sl (br-04: món hết / ngưng bán k đc thêm)
function addToCart(id, maMon, tenMon, giaBan, trangThai) {
    if (trangThai !== 'dang_ban') {
        toast('Món "' + tenMon + '" đang hết hoặc ngừng bán!', 'error');
        return;
    }

    var existingIndex = cart.findIndex(function (item) { return item.id === id; });
    if (existingIndex > -1) {
        if (cart[existingIndex].soLuong >= SL_TOI_DA) {
            toast('Số lượng tối đa mỗi món là ' + SL_TOI_DA, 'error');
            return;
        }
        cart[existingIndex].soLuong += 1;
    } else {
        cart.push({ id: id, maMon: maMon, tenMon: tenMon, giaBan: parseFloat(giaBan), soLuong: 1, ghiChu: '' });
    }
    renderCart();
}

// nút cộng trừ sl
function updateQty(index, delta) {
    var moi = cart[index].soLuong + delta;
    if (moi > SL_TOI_DA) {
        toast('Số lượng tối đa mỗi món là ' + SL_TOI_DA, 'error');
        return;
    }
    cart[index].soLuong = moi;
    if (cart[index].soLuong <= 0) {
        cart.splice(index, 1);
    }
    renderCart();
}

function removeItem(index) {
    cart.splice(index, 1);
    renderCart();
}

// gc: cập nhật ngay vào giỏ + đồng bộ input ẩn để submit k bị mất gc
function updateNote(index, note) {
    if (!cart[index]) return;
    cart[index].ghiChu = note;
    syncCartInput();
}

function syncCartInput() {
    var input = document.getElementById('input_cart_data');
    if (input) input.value = JSON.stringify(cart);
}

// mở keypad nhập sl lớn
function openKeypad(index) {
    activeKeypadIndex = index;
    keypadValue = cart[index].soLuong.toString();
    document.getElementById('keypad_display').innerText = keypadValue;
    document.getElementById('keypad_item_name').innerText = cart[index].tenMon;
    document.getElementById('keypad_modal').classList.add('show');
}

function keypadPress(val) {
    if (val === 'C') {
        keypadValue = '0';
    } else if (val === 'B') {
        keypadValue = keypadValue.length > 1 ? keypadValue.slice(0, -1) : '0';
    } else {
        var moi = (keypadValue === '0') ? val.toString() : keypadValue + val.toString();
        if (parseInt(moi, 10) > SL_TOI_DA) {
            toast('Số lượng tối đa mỗi món là ' + SL_TOI_DA, 'error');
            return;
        }
        keypadValue = moi;
    }
    document.getElementById('keypad_display').innerText = keypadValue;
}

function closeKeypad() {
    var qty = parseInt(keypadValue, 10) || 1;
    if (qty <= 0) qty = 1;
    if (activeKeypadIndex > -1 && cart[activeKeypadIndex]) {
        cart[activeKeypadIndex].soLuong = qty;
        renderCart();
    }
    document.getElementById('keypad_modal').classList.remove('show');
}

function clearCart() {
    if (cart.length === 0) return;
    if (confirm('Bạn có chắc chắn muốn hủy đơn hàng này không?')) {
        cart = [];
        renderCart();
    }
}

function submitOrder() {
    if (cart.length === 0) {
        toast('Vui lòng chọn món trước!', 'error');
        return;
    }
    syncCartInput();
    var btn = document.getElementById('btn_gui_phache');
    if (btn) btn.disabled = true; // chong bam 2 lan
    document.getElementById('form_order').submit();
}

function renderCart() {
    var container = document.getElementById('cart_items_container');
    var badgeSoMon = document.getElementById('cart_total_items');
    var lblTongTien = document.getElementById('cart_total_amount');
    var btnGui = document.getElementById('btn_gui_phache');
    if (!container) return;

    var khoaNut = btnGui && btnGui.getAttribute('data-khoa') === '1'; // het thiet bi trong

    if (cart.length === 0) {
        container.innerHTML = '<div style="text-align: center; color: #9ca3af; margin-top: 50px;">Chưa có món nào trong đơn</div>';
        badgeSoMon.innerText = '0';
        lblTongTien.innerText = '0đ';
        syncCartInput();
        if (btnGui) btnGui.disabled = true;
        return;
    }

    if (btnGui) btnGui.disabled = khoaNut;

    var totalQty = 0;
    var totalAmount = 0;
    var html = '';

    cart.forEach(function (item, index) {
        var subtotal = item.giaBan * item.soLuong;
        totalQty += item.soLuong;
        totalAmount += subtotal;

        html += '<div class="cart-item">' +
            '<div class="cart-item-info">' +
                '<span class="cart-item-title">' + esc(item.tenMon) + '</span>' +
                '<span class="cart-item-subtotal">' + subtotal.toLocaleString('vi-VN') + 'đ</span>' +
            '</div>' +
            '<div class="cart-item-controls">' +
                '<button type="button" class="qty-btn" onclick="updateQty(' + index + ', -1)">−</button>' +
                '<span class="qty-display" onclick="openKeypad(' + index + ')">' + item.soLuong + '</span>' +
                '<button type="button" class="qty-btn" onclick="updateQty(' + index + ', 1)">+</button>' +
                '<input type="text" class="cart-item-note" maxlength="255" placeholder="Ghi chú: ít đường, không đá..." value="' + esc(item.ghiChu) + '" oninput="updateNote(' + index + ', this.value)">' +
                '<button type="button" class="delete-btn" onclick="removeItem(' + index + ')" style="font-size: 12px; color: #dc2626; font-weight: 600;">Xóa</button>' +
            '</div>' +
        '</div>';
    });

    container.innerHTML = html;
    badgeSoMon.innerText = totalQty;
    lblTongTien.innerText = totalAmount.toLocaleString('vi-VN') + 'đ';
    syncCartInput();
}

function filterCategory(catId, btnElement) {
    document.querySelectorAll('.category-filter .cat-btn').forEach(function (btn) { btn.classList.remove('active'); });
    btnElement.classList.add('active');
    document.querySelectorAll('.menu-item-card').forEach(function (item) {
        item.style.display = (catId === 'all' || item.getAttribute('data-cat') === catId) ? 'flex' : 'none';
    });
}

function searchMenu(query) {
    var q = query.toLowerCase().trim();
    document.querySelectorAll('.menu-item-card').forEach(function (item) {
        item.style.display = item.getAttribute('data-name').toLowerCase().includes(q) ? 'flex' : 'none';
    });
}

// cập nhật tt còn/hết từ sv (pc báo hết thì tn thấy ngay)
function lamMoiTinhTrangMon() {
    callApi('api/api_trang_thai_mon.php?action=list').then(function (res) {
        if (res.status !== 'success') return;
        res.data.forEach(function (m) {
            var card = document.querySelector('.menu-item-card[data-id="' + m.id + '"]');
            if (!card || card.getAttribute('data-status') === m.trang_thai) return;

            card.setAttribute('data-status', m.trang_thai);
            card.classList.toggle('disabled', m.trang_thai !== 'dang_ban');
            var badge = card.querySelector('.js-badge');
            if (badge) {
                badge.style.display = (m.trang_thai === 'dang_ban') ? 'none' : '';
                badge.textContent = (m.trang_thai === 'het') ? 'Hết' : 'Ngừng bán';
                badge.className = 'badge js-badge ' + (m.trang_thai === 'het' ? 'badge-danger' : 'badge-gray');
            }

            // món đang nằm trong giỏ mà vừa hết => bỏ ra và báo tn
            if (m.trang_thai !== 'dang_ban') {
                var vt = cart.findIndex(function (it) { return it.id === parseInt(m.id, 10); });
                if (vt > -1) {
                    toast('Món "' + cart[vt].tenMon + '" vừa hết, đã bỏ khỏi đơn. Hãy báo khách.', 'error');
                    cart.splice(vt, 1);
                    renderCart();
                }
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', function () {
    var grid = document.getElementById('menu_grid');
    if (grid) {
        grid.addEventListener('click', function (e) {
            var card = e.target.closest('.menu-item-card');
            if (!card) return;
            addToCart(parseInt(card.getAttribute('data-id'), 10), card.getAttribute('data-ma'),
                      card.getAttribute('data-name'), card.getAttribute('data-price'), card.getAttribute('data-status'));
        });
    }
    setInterval(lamMoiTinhTrangMon, 8000);
});
