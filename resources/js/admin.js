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
        ok = response.ok;
    } catch {
        // Mất mạng, xử lý như lỗi máy chủ.
    }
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
        audio ??= new AudioContext();
        audio.resume();
        bell.className = 'btn btn-ink';
        bell.querySelector('span').textContent = 'Chuông đang bật';
        beep();
    });

    const board = document.getElementById('orders-board');
    const age = () => board.querySelectorAll('[data-since]').forEach((time) => {
        const minutes = Math.max(0, Math.floor(Date.now() / 60000 - Number(time.dataset.since) / 60));
        if (minutes < 180) time.textContent = minutes < 1 ? 'vừa đặt' : `${minutes} phút trước`;
    });
    const refresh = async () => {
        const url = new URL(location.href);
        url.searchParams.set('partial', '1');
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        if (!response.ok || response.redirected) return false;
        const html = await response.text();
        // Đang thao tác trên bàn thì chờ lượt sau, tránh nhảy nút dưới tay.
        if (board.contains(document.activeElement) || window.getSelection()?.toString()) return false;
        board.innerHTML = html;
        return true;
    };
    const poll = async () => {
        try {
            const response = await fetch(`${desk.dataset.checkUrl}?after_id=${latestId}`, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                const data = await response.json();
                if (data.latest_id > latestId) beep();
                latestId = data.latest_id;
                if (data.version !== desk.dataset.version && await refresh()) desk.dataset.version = data.version;
            }
        } catch {
            // Mất mạng thì thử lại ở lượt sau.
        }
        age();
        setTimeout(poll, 20000);
    };
    age();
    setTimeout(poll, 20000);
}
