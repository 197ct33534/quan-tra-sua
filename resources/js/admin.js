import { askLatest } from './menu-template.js';
import { saveWarning, tickCategory } from './option-form.js';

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

// Ô "Chọn cả danh mục" luôn khớp với các ô bên dưới nó.
function watchCategories(form, selector) {
    const boxesOf = (category) => [...category.querySelectorAll(selector)];
    const checkAll = (category) => {
        const boxes = boxesOf(category);
        const all = category.querySelector('[data-check-all]');
        const count = boxes.filter((box) => box.checked).length;
        all.checked = count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    };
    const checkCategories = () => form.querySelectorAll('[data-category]').forEach(checkAll);
    checkCategories();
    form.addEventListener('change', (event) => {
        const category = event.target.closest('[data-category]');
        if (!category) return;
        if ('checkAll' in event.target.dataset) tickCategory(boxesOf(category), event.target.checked);
        checkAll(category);
    });

    return checkCategories;
}

// Bấm hai lần thì lần sau bị báo là danh sách vừa đổi. Chờ trình duyệt lấy xong dữ liệu rồi mới khóa, vì nút mang theo giá trị của nó.
function lockAfterSubmit(form) {
    const buttons = form.querySelectorAll('button');
    form.addEventListener('submit', () => setTimeout(() => buttons.forEach((button) => { button.disabled = true; })));
    window.addEventListener('pageshow', () => buttons.forEach((button) => { button.disabled = false; }));
}
document.querySelectorAll('[data-lock]').forEach(lockAfterSubmit);

// Bật tắt lựa chọn riêng của nhiều món: số trên nút là số món đang chọn, một món có hai nhóm trùng tên chỉ tính một.
const switchForm = document.querySelector('[data-switch-many]');
if (switchForm) {
    const buttons = [...switchForm.querySelectorAll('[data-verb]')];
    const showCount = () => {
        const products = new Set([...switchForm.querySelectorAll('[name="ids[]"]:checked')].map((box) => box.dataset.product));
        buttons.forEach((button) => { button.textContent = `${button.dataset.verb} ở ${products.size} món`; });
    };
    watchCategories(switchForm, '[name="ids[]"]');
    switchForm.addEventListener('change', showCount);
    showCount();
}

// Mẫu theo ngành: sửa giá hay đổi nhóm thì máy chủ tính lại giá khách trả và tình trạng. Chỉ thay phần đó, không đụng ô đang gõ.
const templateForm = document.querySelector('[data-menu-template]');
if (templateForm) {
    const product = '[type="checkbox"][name^="products["]';
    const create = templateForm.querySelector('[data-create]');
    const stale = templateForm.querySelector('[data-stale]');
    const failed = templateForm.querySelector('[data-failed]');
    const showCount = () => { create.textContent = `Tạo ${templateForm.querySelectorAll(`${product}:checked`).length} món`; };
    const recalculate = askLatest(async () => {
        const response = await fetch(templateForm.dataset.menuTemplate, {
            method: 'POST',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(new FormData(templateForm)),
        });
        if (!response.ok || response.redirected) throw new Error('Không tính lại được giá và tình trạng');

        return new DOMParser().parseFromString(await response.text(), 'text/html');
    }, (page) => {
        failed.hidden = true;
        const { version, undecided } = page.querySelector('[data-version]').dataset;
        // Thực đơn vừa bị sửa ở nơi khác: giữ nguyên trang và mã cũ, để không ai bấm Tạo với danh sách chưa nhìn thấy.
        const changed = version !== templateForm.elements.version.value;
        stale.hidden = !changed;
        if (changed) return;
        page.querySelectorAll('[data-result]').forEach((result) => {
            templateForm.querySelector(`[data-result="${result.dataset.result}"]`)?.replaceWith(result);
        });
        templateForm.querySelector('[data-asks]').replaceWith(page.querySelector('[data-asks]'));
        const asking = undecided.split(' ');
        templateForm.querySelectorAll('[data-ask]').forEach((note) => { note.hidden = !asking.includes(note.dataset.ask); });
    }, () => { failed.hidden = false; });
    const checkCategories = watchCategories(templateForm, product);
    templateForm.addEventListener('change', showCount);
    templateForm.addEventListener('input', recalculate);
    // Tải lại hay bấm lùi thì trình duyệt có thể vừa trả lại những gì đã gõ, khác với những gì máy chủ đã tính.
    window.addEventListener('pageshow', () => {
        checkCategories();
        showCount();
        recalculate();
    });
}

// Form nhóm lựa chọn và form món. Không có script thì vẫn sửa và lưu được các dòng đang có.
const optionForm = document.querySelector('form:not([data-switch-many], [data-menu-template]) input[name="form_end"]')?.form;
if (optionForm) {
    let next = Date.now();
    const insert = (button, template, placeholder) => {
        button.insertAdjacentHTML('beforebegin', template.innerHTML.replaceAll(placeholder, String(next++)));
        const added = button.previousElementSibling;
        added.querySelector('input:not([type="hidden"])').focus();

        return added;
    };

    // Trang mở lại sau khi báo lỗi mang sẵn những gì đã bỏ ở lần gửi trước.
    const removed = JSON.parse(optionForm.dataset.removed ?? '[]');
    const remove = (node) => {
        if (node.dataset.saved) removed.push(node.dataset.saved);
        node.remove();
    };

    // Chạy trước phần hỏi `data-confirm` chung ở đầu tệp, vì sự kiện tới form rồi mới lên document.
    const saveButton = optionForm.querySelector('.save-actions button');
    optionForm.addEventListener('submit', () => {
        const detached = [...optionForm.querySelectorAll('[data-attached]:not(:checked)')].map((box) => box.parentElement.textContent.trim());
        optionForm.dataset.confirm = saveWarning('inUse' in optionForm.dataset ? removed : [], detached);
    });
    // Bấm Lưu hai lần thì lần sau bị báo là người khác vừa sửa.
    document.addEventListener('submit', (event) => {
        if (event.target === optionForm && !event.defaultPrevented) saveButton.disabled = true;
    });
    window.addEventListener('pageshow', () => { saveButton.disabled = false; });

    const price = document.getElementById('price');
    const money = new Intl.NumberFormat('vi-VN');
    const showTotals = () => optionForm.querySelectorAll('[data-total]').forEach((output) => {
        const extra = output.closest('[data-option]').querySelector('[data-extra]');
        const total = price.valueAsNumber + extra.valueAsNumber;
        output.textContent = Number.isFinite(total) && price.validity.valid && extra.validity.valid
            ? `Giá bán ${money.format(total)}đ` : '';
    });

    optionForm.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        if ('addOption' in button.dataset) {
            const list = button.closest('[data-options]');
            const last = Math.max(0, ...[...list.querySelectorAll('[data-order]')].map((input) => Number(input.value)));
            insert(button, list.querySelector('template'), 'OPTION_KEY').querySelector('[data-order]').value = last + 10;
        } else if ('addGroup' in button.dataset) {
            insert(button, button.parentElement.querySelector(':scope > template'), 'GROUP_KEY');
        } else if ('removeOption' in button.dataset) {
            const row = button.closest('[data-option]');
            // Bỏ dòng đang chọn sẵn thì để khách tự chọn, và cho thấy điều đó.
            if (row.querySelector('[data-default] input').checked) {
                row.closest('[data-options]').querySelector('[data-no-default]').checked = true;
            }
            remove(row);
        } else if ('removeGroup' in button.dataset) {
            remove(button.closest('[data-own-group]'));
        } else {
            return;
        }
        optionForm.dispatchEvent(new Event('input', { bubbles: true }));
    });

    watchCategories(optionForm, '[name="products[]"]');
    optionForm.addEventListener('change', (event) => {
        // Ô "Tối đa" bị ẩn khi chọn một, còn số cũ thì máy chủ từ chối.
        if ('single' in event.target.dataset) {
            event.target.closest('[data-editor]').querySelector('[name$="max_select]"], [name="max_select"]').value = '';
        }
    });
    optionForm.addEventListener('input', showTotals);
    showTotals();
}

// Tem mẫu: gửi form đang sửa, vẽ trang tem thật trong khung rồi đếm số tem. Hỏng thì ẩn mục này, không chặn việc lưu.
const labelPreview = document.querySelector('[data-label-preview]');
if (labelPreview && optionForm) {
    const box = labelPreview.querySelector('[data-label-frame]');
    const MM = 96 / 25.4;
    let turn = 0;
    let timer;

    // labels.js khóa nút In trong lúc chia tem, và chỉ giữ lớp `ready` khi chia xong.
    const settled = (frame) => new Promise((resolve, reject) => {
        const deadline = Date.now() + 5000;
        const check = () => {
            const page = frame.contentDocument;
            if (page.body.classList.contains('ready') && !page.getElementById('print-labels').disabled) resolve(page);
            else if (Date.now() > deadline) reject(new Error('Tem mẫu chưa chia xong'));
            else setTimeout(check, 50);
        };
        frame.addEventListener('load', check, { once: true });
    });

    const draw = async () => {
        const mine = ++turn;
        const data = new FormData(optionForm);
        ['_method', 'image', 'products[]'].forEach((name) => data.delete(name));
        const frame = document.createElement('iframe');
        try {
            const response = await fetch(labelPreview.dataset.labelPreview, {
                method: 'POST', headers: { Accept: 'text/html' }, body: new URLSearchParams(data),
            });
            if (!response.ok || response.redirected) throw new Error('Không tải được tem mẫu');
            const html = await response.text();
            if (mine !== turn) return;

            // Khung phải được bày ra thì mới đo được chữ, nên giấu bằng visibility chứ không dùng hidden.
            labelPreview.hidden = false;
            frame.title = 'Tem mẫu';
            frame.tabIndex = -1;
            frame.style.cssText = `position:absolute;top:0;left:0;visibility:hidden;border:0;transform-origin:0 0;pointer-events:none;width:50mm;height:30mm`;
            frame.srcdoc = html.replace('</head>', `<style>button,#label-warning{display:none!important}html{overflow:hidden}
                @media screen{article,article.multi{margin:0 0 2mm;outline:1px solid #000;outline-offset:-1px}}</style></head>`);
            const ready = settled(frame);
            box.append(frame);
            const count = (await ready).querySelectorAll('article').length;
            if (mine !== turn) return;

            const height = count * 32 - 2;
            const scale = Math.min(1.6, box.clientWidth / (50 * MM));
            box.style.height = `${height * MM * scale}px`;
            frame.style.height = `${height}mm`;
            frame.style.transform = `scale(${scale})`;
            frame.style.visibility = 'visible';
            box.replaceChildren(frame);
            labelPreview.querySelector('[data-label-result]').textContent = count === 1 ? 'Vừa 1 tem' : `Cần ${count} tem, nên đặt chữ in ngắn hơn`;
            labelPreview.querySelector('[data-label-note]').textContent = decodeURIComponent(response.headers.get('X-Label-Note') ?? '');
        } catch {
            if (mine === turn) labelPreview.hidden = true;
        } finally {
            if (frame.style.visibility !== 'visible') frame.remove();
        }
    };
    const later = () => {
        clearTimeout(timer);
        timer = setTimeout(draw, 500);
    };
    optionForm.addEventListener('input', later);
    optionForm.addEventListener('change', later);
    draw();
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
