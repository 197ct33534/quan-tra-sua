if (document.querySelector('[data-theme-published]') && 'BroadcastChannel' in window) {
    const channel = new BroadcastChannel('shop-theme');
    channel.postMessage('published');
    channel.close();
}

document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});

// Bật/tắt món còn bán ngay trong danh sách. Lỗi thì trả công tắc về chỗ cũ và báo.
document.addEventListener('change', async (event) => {
    const input = event.target.closest('.availability-toggle');
    if (!input) return;
    const label = input.parentElement.querySelector('.availability-label');
    input.disabled = true;
    label.textContent = 'Đang lưu…';
    let ok = false;
    try {
        const response = await fetch(input.dataset.url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ [input.dataset.field]: input.checked }),
        });
        if (response.ok && !response.redirected) {
            const saved = await response.json();
            ok = saved['is_' + input.dataset.field] === input.checked;
        }
    } catch {
        // Mất mạng, xử lý như lỗi máy chủ.
    }
    input.disabled = false;
    if (!ok) {
        input.checked = !input.checked;
        window.alert('Chưa lưu được. Bạn kiểm tra mạng rồi thử lại.');
    }
    label.textContent = input.checked ? input.dataset.on : input.dataset.off;
});

const sidebar = document.getElementById('admin-sidebar');
const backdrop = document.getElementById('sidebar-backdrop');
const opener = document.getElementById('sidebar-toggle');
const closer = document.getElementById('sidebar-close');
const desktop = window.matchMedia('(min-width: 64rem)');
function setSidebar(open) {
    sidebar.classList.toggle('is-open', open);
    backdrop.hidden = !open;
    document.querySelector('.admin-shortcuts').inert = open;
    opener.setAttribute('aria-expanded', String(open));
    document.getElementById('admin-content').inert = open;
    document.querySelector('a[href="#noi-dung"]').inert = open;
    document.documentElement.classList.toggle('overflow-hidden', open);
    const returnFocus = desktop.matches ? sidebar.querySelector('[aria-current]') : opener;
    (open ? closer : returnFocus)?.focus({ preventScroll: true });
}
opener?.addEventListener('click', () => setSidebar(!sidebar.classList.contains('is-open')));
closer?.addEventListener('click', () => setSidebar(false));
desktop.addEventListener('change', () => {
    if (sidebar?.classList.contains('is-open')) setSidebar(false);
});
backdrop?.addEventListener('click', () => setSidebar(false));
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar?.classList.contains('is-open')) setSidebar(false);
});

const image = document.getElementById('product-image');
image?.addEventListener('change', () => {
    if (image.files[0]) document.getElementById('product-image-preview').src = URL.createObjectURL(image.files[0]);
});

const sizes = document.getElementById('sizes');
if (sizes) {
    const options = document.getElementById('has_options');
    const sync = () => { sizes.disabled = sizes.hidden = !options.checked; };
    options.addEventListener('change', sync);
    sync();
    let next = Date.now();
    sizes.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-size]')) event.target.closest('[data-size]').remove();
        const add = event.target.closest('#add-size');
        if (add) {
            add.insertAdjacentHTML('beforebegin', sizes.querySelector('template').innerHTML.replaceAll('INDEX', String(next++)));
            add.previousElementSibling.querySelector('input').focus();
        }
    });
}

// Bàn đơn: hỏi máy chủ mỗi 20 giây, chỉ vẽ lại khi có thay đổi. Chuông chỉ kêu sau khi người dùng bật.
const desk = document.getElementById('order-desk');
if (desk) {
    const bell = document.getElementById('bell-toggle');
    let latestId = Number(desk.dataset.latestId);
    let audio = null;

    const beep = () => {
        if (!audio) return;
        [880, 1175].forEach((frequency, index) => {
            const start = audio.currentTime + index * 0.18;
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.12, start);
            gain.gain.exponentialRampToValueAtTime(0.001, start + 0.3);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.31);
        });
    };
    bell.addEventListener('click', () => {
        if (audio) {
            audio.close();
            audio = null;
            bell.className = 'btn btn-line';
            bell.querySelector('span').textContent = 'Bật chuông';
            bell.setAttribute('aria-pressed', 'false');
            return;
        }
        audio = new AudioContext();
        bell.setAttribute('aria-pressed', 'true');
        audio.resume();
        bell.className = 'btn btn-ink';
        bell.querySelector('span').textContent = 'Chuông đang bật';
        beep();
    });

    const board = document.getElementById('orders-board');
    const tools = desk.querySelector('.desk-tools');
    const normalize = value => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replaceAll('đ', 'd').replace(/[\s.-]/g, '');
    const applyFilters = () => {
        if (!tools) return;
        const query = normalize(tools.querySelector('[data-find-order]').value);
        const method = tools.querySelector('[data-method]').value;
        const stage = tools.querySelector('[data-stage]').value;
        const filtering = Boolean(query || method || stage);
        tools.querySelector('[data-reset-desk]').disabled = !filtering;
        let total = 0;
        board.querySelectorAll('[data-column]').forEach(column => {
            let count = 0;
            column.querySelectorAll('[data-order]').forEach(card => {
                card.hidden = (stage && stage !== column.dataset.column)
                    || (method && method !== card.dataset.methodValue)
                    || !normalize(card.dataset.order).includes(query);
                if (!card.hidden) count++;
            });
            column.hidden = filtering && !count;
            column.querySelector('h2 span').textContent = count;
            total += count;
        });
        const result = desk.querySelector('[data-results]');
        result.hidden = !filtering;
        result.textContent = total ? total + ' đơn khớp bộ lọc' : 'Không tìm thấy đơn đang xử lý. Xóa lọc hoặc mở Danh sách đơn để tìm đơn cũ.';
    };
    if (tools) {
        tools.hidden = false;
        tools.addEventListener('input', applyFilters);
        tools.querySelector('[data-reset-desk]').addEventListener('click', () => {
            tools.querySelectorAll('input, select').forEach(field => field.value = '');
            applyFilters();
            tools.querySelector('input').focus();
        });
        applyFilters();
    }
    const warning = document.getElementById('desk-warning');
    const age = () => board.querySelectorAll('[data-since]').forEach((time) => {
        const minutes = Math.max(0, Math.floor(Date.now() / 60000 - Number(time.dataset.since) / 60));
        if (minutes < 180) time.textContent = minutes < 1 ? 'vừa đặt' : `${minutes} phút trước`;
    });
    const refresh = async () => {
        const url = new URL(location.href);
        url.searchParams.set('partial', '1');
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        if (!response.ok || response.redirected) throw new Error('Không tải được bàn đơn');
        const html = await response.text();
        // Đang thao tác trên bàn thì chờ lượt sau, tránh nhảy nút dưới tay.
        if (board.contains(document.activeElement) || window.getSelection()?.toString()) return false;
        board.innerHTML = html;
        applyFilters();
        return true;
    };
    const poll = async () => {
        try {
            const response = await fetch(`${desk.dataset.checkUrl}?after_id=${latestId}`, { headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw new Error('Không kiểm tra được đơn mới');
            const data = await response.json();
            if (data.latest_id > latestId) beep();
            latestId = data.latest_id;
            if (data.version !== desk.dataset.version && await refresh()) desk.dataset.version = data.version;
            warning.hidden = true;
        } catch {
            warning.hidden = false;
        }
        age();
        setTimeout(poll, 20000);
    };
    window.addEventListener('offline', () => { warning.hidden = false; });
    age();
    setTimeout(poll, 20000);
}

const mode = document.getElementById('mode');
if (mode) {
    const explainMode = () => {
        document.getElementById('mode-help').textContent = {
            auto: 'Quán chỉ nhận đơn trong khung giờ bên dưới.',
            always: 'Khách có thể đặt cả ngoài giờ mở cửa. Giờ hiển thị trên trang bán hàng vẫn giữ nguyên.',
            paused: 'Khách vẫn xem được thực đơn nhưng không thể đặt đơn mới.',
        }[mode.value];
    };
    mode.addEventListener('change', explainMode);
    explainMode();
}

const discountType = document.querySelector('[data-coupon-type]');
if (discountType) {
    const amount = discountType.form.elements.namedItem('value');
    const syncDiscount = () => {
        const percent = discountType.value === 'percent';
        amount.max = percent ? '100' : '9999999999';
        amount.labels[0].textContent = percent ? 'Mức giảm (%)' : 'Mức giảm (đ)';
        amount.setCustomValidity(percent && amount.valueAsNumber > 100 ? 'Mức giảm tối đa là 100%.' : '');
    };
    discountType.addEventListener('change', syncDiscount);
    amount.addEventListener('input', syncDiscount);
    syncDiscount();
}

if (sizes) {
    const price = document.getElementById('price');
    const format = new Intl.NumberFormat('vi-VN');
    const updatePrices = () => {
        sizes.querySelectorAll('[data-size]').forEach(row => {
            const extra = row.querySelector('input[name$="[price]"]');
            const total = price.valueAsNumber + extra.valueAsNumber;
            row.querySelector('[data-size-total]').textContent = Number.isFinite(total) && price.validity.valid && extra.validity.valid
                ? 'Giá bán ' + format.format(total) + 'đ' : '';
        });
    };
    price.addEventListener('input', updatePrices);
    sizes.addEventListener('input', updatePrices);
    sizes.addEventListener('click', updatePrices);
    updatePrices();
}
