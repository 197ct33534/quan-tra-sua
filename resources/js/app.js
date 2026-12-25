const vnd = (amount) => new Intl.NumberFormat('vi-VN').format(amount) + 'đ';

// Chỉ tự tải lại trang chủ và thực đơn, tránh làm mất lựa chọn món hoặc thông tin thanh toán.
const theme = document.querySelector('meta[name="shop-theme"]');
if (theme) {
    let checking = false;
    const busy = () => document.hidden || document.querySelector(
        'input:focus, textarea:focus, [data-quick-add] button:disabled, [data-menu][open]'
    ) || [...document.querySelectorAll('input[type="search"]')].some(input => input.value !== input.defaultValue);

    async function checkTheme() {
        if (checking || busy()) return;
        checking = true;
        try {
            const response = await fetch(theme.dataset.url, { cache: 'no-store' });
            if (!response.ok) return;
            const { revision } = await response.json();
            if (revision && revision !== theme.content && !busy()) location.reload();
        } catch {
            // Thử lại ở lần kiểm tra kế tiếp khi có mạng.
        } finally {
            checking = false;
        }
    }

    if ('BroadcastChannel' in window) {
        const channel = new BroadcastChannel('shop-theme');
        channel.onmessage = checkTheme;
    }
    setInterval(checkTheme, 20000);
    document.addEventListener('visibilitychange', checkTheme);
    window.addEventListener('pageshow', event => { if (event.persisted) checkTheme(); });
}

// Đóng menu khi bấm ra ngoài hoặc nhấn Esc.
document.addEventListener('click', (event) => {
    document.querySelectorAll('[data-menu][open]').forEach((menu) => { if (!menu.contains(event.target)) menu.open = false; });
});
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-menu][open]').forEach((menu) => {
        menu.open = false;
        menu.querySelector('summary').focus();
    });
});

const toast = document.getElementById('toast');
let toastTimer;
/** @param {{ href: string, text: string }} [link] */
function notify(message, ok, link) {
    toast.replaceChildren();
    const box = document.createElement('p');
    box.className = `notice border-[1.5px] border-ink ${ok ? 'notice-ok' : 'notice-bad'}`;
    const text = document.createElement('span');
    text.className = 'grow';
    text.textContent = message;
    box.append(text);
    if (link) {
        const anchor = document.createElement('a');
        anchor.href = link.href;
        anchor.className = 'link shrink-0';
        anchor.textContent = link.text;
        box.append(anchor);
    }
    toast.append(box);
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 4000);
}

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
    }
    if (!('quickAdd' in form.dataset)) return;
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    try {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
        if (response.status === 419) {
            location.reload();
            return;
        }
        const data = await response.json();
        // Giá hay lựa chọn vừa đổi thì server trả về địa chỉ trang món để khách xem lại.
        const link = response.ok ? { href: document.querySelector('a[href$="/gio-hang"]').href, text: 'Xem giỏ' } : data.url && { href: data.url, text: 'Xem món' };
        notify(response.status === 404 ? 'Món này quán vừa ngừng bán.' : data.message, response.ok, link);
        if (response.ok) {
            const strip = document.querySelector('.basket-strip');
            if (strip) {
                strip.hidden = false;
                strip.querySelector('[data-subtotal]').textContent = vnd(data.subtotal);
            }
            document.querySelectorAll('[data-cart-count]').forEach((el) => {
                el.hidden = false;
                el.textContent = data.count;
            });
        }
    } catch {
        notify('Mạng đang chập chờn, món chưa được thêm. Bạn thử lại nhé.', false);
    } finally {
        button.disabled = false;
    }
});

// Thực đơn trên điện thoại: cuộn ngang tới nhóm đang chọn.
const tab = document.querySelector('[data-tabs] [aria-current]');
if (tab) document.fonts.ready.then(() => { tab.parentElement.scrollLeft = tab.offsetLeft - 16; });

document.addEventListener('change', (event) => {
    if ('autosubmit' in event.target.dataset) event.target.form.requestSubmit();
});

// Ghi chú món tự lưu khi rời ô. Lưu xong mới cho bấm tiếp, để ghi chú không bị bỏ lại khi sang trang đặt hàng.
let savingNote = null;
function saveNote(form) {
    const input = form.elements.note;
    const text = input.value.trim();
    savingNote = fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })
        .then(async (response) => {
            notify(response.status === 419 ? 'Trang mở đã lâu, bạn tải lại rồi ghi chú lại nhé.' : (await response.json()).message, response.ok);
            if (!response.ok) return;
            input.defaultValue = text;
            const shown = form.closest('.cart-row').querySelector('[data-note-text]');
            shown.textContent = text;
            shown.parentElement.hidden = !text;
        })
        .catch(() => notify('Mạng đang chập chờn, ghi chú chưa được lưu.', false))
        .finally(() => { savingNote = null; });
    return savingNote;
}
document.addEventListener('change', (event) => {
    const form = event.target.closest('form[data-note]');
    if (form) saveNote(form);
});
// Bấm "Lưu" thì đóng ô lại. Lần lưu trước bị lỗi thì lưu lại, vẫn chưa được thì để ô mở cho khách thấy.
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!('note' in form.dataset)) return;
    event.preventDefault();
    const { note } = form.elements;
    const unsaved = () => note.value.trim() !== note.defaultValue;
    await (savingNote ?? (unsaved() && saveNote(form)));
    if (unsaved()) return;
    const toggle = form.previousElementSibling;
    toggle.open = false;
    toggle.firstElementChild.focus();
});
document.addEventListener('toggle', (event) => {
    if ('noteToggle' in event.target.dataset && event.target.open) event.target.nextElementSibling.elements.note.focus();
}, true);
document.addEventListener('click', (event) => {
    const target = event.target.closest('a[href], button');
    if (!savingNote || !target) return;
    event.preventDefault();
    event.stopPropagation();
    savingNote.then(() => target.click());
}, true);

// Giỏ hàng: đổi số lượng, xóa món hay dùng mã là trang tải lại. Giữ nguyên chỗ khách đang xem, lời báo hiện ở đáy màn hình.
const cart = document.querySelector('[data-cart]');
if (cart) {
    const key = 'cart-spot';
    let spot = null;
    try {
        spot = JSON.parse(sessionStorage.getItem(key));
        sessionStorage.removeItem(key);
    } catch {
        // Trình duyệt chặn bộ nhớ thì trang mở từ đầu như thường.
    }
    const flash = document.querySelector('main > [role="status"]');
    // Báo lỗi hay báo đổi giá thì để khách đọc ở đầu trang.
    if (spot && Date.now() - spot.at < 15000 && !flash?.querySelector('.notice-bad')) {
        if (flash) {
            notify(flash.textContent.trim(), true);
            flash.remove();
        }
        const row = document.getElementById(spot.id);
        window.scrollTo({ top: row ? window.scrollY + row.getBoundingClientRect().top - spot.top : spot.y, behavior: 'instant' });
    }
    cart.addEventListener('submit', (event) => {
        const row = event.target.closest('[id]');
        if ('note' in event.target.dataset || !row) return;
        try {
            sessionStorage.setItem(key, JSON.stringify({ id: row.id, top: row.getBoundingClientRect().top, y: window.scrollY, at: Date.now() }));
        } catch {
            // Như trên.
        }
    });
}

// Trang món: tem và giá đổi theo lựa chọn. Dòng chữ phải khớp OrderItem::variantLine().
const product = document.querySelector('[data-product]');
if (product) {
    const quantity = product.querySelector('#qty');
    const groups = [...product.querySelectorAll('[data-group]')].map((el) => ({
        name: el.dataset.group,
        multiple: 'multiple' in el.dataset,
        required: 'required' in el.dataset,
        max: Number(el.dataset.max) || Infinity,
        inputs: [...el.querySelectorAll('input')],
    }));
    const render = (lock = true) => {
        const count = Math.min(50, Math.max(1, parseInt(quantity.value, 10) || 1));
        const parts = [];
        let fees = 0;
        let from = '';
        let last = null;
        groups.forEach(({ name, multiple, required, max, inputs }) => {
            const picked = inputs.filter((el) => el.checked && el.value !== '');
            // Đủ số tối đa thì khóa các ô còn lại, bỏ bớt một ô là mở lại.
            if (multiple && lock) inputs.forEach((el) => { el.disabled = !el.checked && picked.length >= max; });
            if (!picked.length) {
                // Nhóm bắt buộc chưa chọn: tính mức thấp nhất và ghi "từ".
                if (required) {
                    from = 'từ ';
                    fees += Math.min(...inputs.map((el) => Number(el.dataset.fee)));
                }
                return;
            }
            fees += picked.reduce((sum, el) => sum + Number(el.dataset.fee), 0);
            const labels = picked.map((el) => el.dataset.label).join(', ');
            if (multiple && last === name) parts[parts.length - 1] += `, ${labels}`;
            else parts.push(multiple ? `${name} ${labels}` : labels);
            last = multiple ? name : null;
        });
        const line = parts.join(' | ');
        product.querySelectorAll('[data-tem-line]').forEach((el) => { el.textContent = line; });
        product.querySelectorAll('[data-tem-corner]').forEach((el) => { el.textContent = `× ${count}`; });
        const total = from + vnd((Number(product.dataset.price) + fees) * count);
        product.querySelectorAll('[data-tem-price], [data-total]').forEach((el) => { el.textContent = total; });
    };
    product.addEventListener('input', () => render());
    product.addEventListener('click', (event) => {
        const step = event.target.closest('[data-step]');
        if (!step) return;
        quantity.value = Math.min(50, Math.max(1, (parseInt(quantity.value, 10) || 1) + Number(step.dataset.step)));
        render();
    });
    // Bấm nút quay lại: trình duyệt điền lại các ô sau khi script đã chạy, ô bị khóa sớm sẽ mất lựa chọn. Đợi điền xong mới khóa.
    render(false);
    window.addEventListener('pageshow', () => render());
}

// Đặt hàng: đổi cách nhận thì cập nhật phí giao và ô địa chỉ.
const summary = document.getElementById('order-summary');
if (summary) {
    const { subtotal, discount, freeFrom, shipFee } = Object.fromEntries(Object.entries(summary.dataset).map(([key, value]) => [key, Number(value)]));
    const address = document.getElementById('address');
    const render = () => {
        const takeaway = document.querySelector('input[name="fulfillment"]:checked')?.value === 'takeaway';
        const shipping = takeaway || subtotal >= freeFrom ? 0 : shipFee;
        document.getElementById('sum-shipping').textContent = vnd(shipping);
        document.getElementById('sum-total').textContent = vnd(Math.max(0, subtotal - discount) + shipping);
        document.getElementById('address-field').hidden = takeaway;
        address.required = !takeaway;
    };
    document.querySelectorAll('input[name="fulfillment"]').forEach((el) => el.addEventListener('change', render));
    render();
    document.getElementById('both-totals').hidden = true;
    document.getElementById('checkout-form').addEventListener('submit', () => {
        summary.querySelector('button').disabled = true;
    });
    window.addEventListener('pageshow', () => { summary.querySelector('button').disabled = false; });
}

// Theo dõi đơn: hỏi lại mỗi 15 giây, có thay đổi thì tải lại trang.
const order = document.querySelector('[data-order]');
if (order) {
    const check = async () => {
        try {
            const response = await fetch(location.href, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if ([401, 403, 404].includes(response.status) || response.redirected) return;
            if (response.ok) {
                const data = await response.json();
                if (data.order_code !== order.dataset.order) return;
                if (data.status !== order.dataset.status || Number(data.paid) !== Number(order.dataset.paid)) {
                    location.reload();
                    return;
                }
            }
        } catch {
            // Mất mạng thì thử lại ở lượt sau.
        }
        setTimeout(check, 15000);
    };
    setTimeout(check, 15000);
}

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    const label = button.textContent;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        button.textContent = 'Đã chép';
    } catch {
        button.textContent = button.dataset.copy;
    }
    setTimeout(() => { button.textContent = label; }, 2000);
});

const phone = document.querySelector('[data-check-phone]');
if (phone) {
    const checkPhone = () => {
        const digits = phone.value.replace(/[\s.-]/g, '').replace(/^\+?84/, '0');
        phone.setCustomValidity(phone.value && !/^0[0-9]{9}$/.test(digits)
            ? 'Nhập số điện thoại 10 chữ số bắt đầu bằng 0 hoặc dùng đầu số +84.' : '');
    };
    phone.addEventListener('input', checkPhone);
    phone.addEventListener('change', checkPhone);
    checkPhone();
}
