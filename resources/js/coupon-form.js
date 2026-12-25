// Form mã giảm giá: phiếu xem trước vẽ lại theo lúc gõ, và các nút chọn nhanh.
import { amountOff, amountShort, codeFrom, count, endAfter, money, readTime, readValue, schedule, suggestCodes } from './coupon-preview.js';

const form = document.querySelector('[data-coupon-form]');
if (form) {
    const field = (name) => form.elements.namedItem(name);
    const type = () => field('type').value;
    const each = (selector, change) => form.querySelectorAll(selector).forEach(change);
    const write = (name, text, blank = false) => each(`[data-p-${name}]`, (node) => {
        node.textContent = text;
        node.classList.toggle('is-blank', blank);
    });
    const preview = form.querySelector('.coupon-preview');

    // Giờ của quán lúc mở trang, cộng thời gian đã trôi qua. Đồng hồ máy khách có thể lệch hoặc khác múi giờ.
    const opened = readTime(form.dataset.now);
    const now = () => opened + performance.now();

    const draw = () => {
        const kind = type();
        const value = readValue(kind, field('value').value);
        const minimum = Math.max(0, Math.floor(Number(field('min_order_value').value)) || 0);
        const limit = Math.floor(Number(field('usage_limit').value)) || 0;
        const uses = Number(form.dataset.uses);
        const percent = kind === 'percent';
        const label = percent ? `${value}%` : money(value);

        field('value').max = percent ? '100' : '9999999999';
        field('value').setCustomValidity(percent && field('value').valueAsNumber > 100 ? 'Mức giảm tối đa là 100%.' : '');

        // Mã và mức giảm chưa nhập thì phiếu hiện mờ đúng ví dụ đang gợi ý trong ô.
        const code = codeFrom(field('code').value);
        write('code', code || 'GIAM20', !code);
        const words = field('description').value.trim();
        write('words', words);
        write('need', minimum ? `Đơn từ ${money(minimum)}` : 'Dùng cho mọi đơn');
        form.querySelector('[data-p-words]').hidden = !words;
        form.querySelector('[data-p-need]').hidden = Boolean(words) && !minimum;
        const figure = amountShort(kind, value || (percent ? 20 : 20000));
        field('value').placeholder = percent ? '20' : '20000';
        write('number', figure.replace(/[%đ]$/, ''));
        write('unit', figure.endsWith('K') ? '' : figure.slice(-1));
        const stub = form.querySelector('[data-p-stub]');
        stub.style.setProperty('--len', figure.length);
        stub.classList.toggle('is-blank', !value);

        const sample = Math.max(100000, minimum);
        write('before', money(sample));
        write('after', money(sample - amountOff(kind, value, sample)));
        form.querySelector('[data-p-sum]').hidden = !value;
        form.querySelector('[data-p-hint]').hidden = Boolean(value);
        const smallest = Math.max(1, minimum, Number(form.dataset.cheapest));
        const free = form.querySelector('[data-p-free]');
        free.hidden = !value || amountOff(kind, value, smallest) < smallest;
        free.querySelector('span').textContent = percent ? 'Khách được miễn phí hết tiền món.' : `Đơn từ ${label} trở xuống được miễn phí hết tiền món.`;

        write('min', minimum ? `Đơn từ ${money(minimum)} tiền món` : 'Dùng được cho mọi đơn');
        write('limit', (limit ? `Tối đa ${count(limit)} lượt` : 'Không giới hạn lượt dùng') + (uses ? `, đã dùng ${count(uses)}` : ''));
        const start = readTime(field('starts_at').value);
        const end = readTime(field('expires_at').value);
        const time = schedule(start, end, now());
        write('when', time.text);
        const when = form.querySelector('.coupon-when');
        when.classList.toggle('is-wrong', ['wrong', 'expired'].includes(time.state));
        // Hai ô trống thì chữ trong ô đã nói đủ. Máy chủ đã báo ngày sai thì khỏi báo lần nữa.
        when.hidden = (!start && !end) || (time.state === 'wrong' && field('expires_at').matches('[aria-invalid]'));

        // Cùng thứ tự với Coupon::state().
        let state = time.state === 'wrong' ? 'expired' : time.state;
        if (state === 'running' && limit && uses >= limit) state = 'used_up';
        if (!form.querySelector('#is_active').checked) state = 'off';
        preview.dataset.state = state;
        each('[data-verdict]', (line) => { line.hidden = line.dataset.verdict !== state || time.state === 'wrong'; });

        each('.coupon-date', (box) => box.classList.toggle('is-blank', !box.querySelector('input').value && box.querySelector('input').validity.valid));
        each('[data-set]', (button) => button.setAttribute('aria-pressed', String(field(button.dataset.for).value === button.dataset.set)));
        each('[data-until]', (button) => button.setAttribute('aria-pressed', String(field('expires_at').value === ends(button.dataset.until))));
    };

    const ends = (days) => (days === '' ? '' : endAfter(Math.max(readTime(field('starts_at').value) ?? 0, now()), Number(days)));

    // 20 (%) và 20 (đ) không cùng nghĩa, nên mỗi kiểu nhớ mức giảm riêng.
    const amounts = {};
    let shown = type();
    each('[name="type"]', (radio) => radio.addEventListener('change', () => {
        const typed = field('value').value;
        if (readValue(shown, typed)) amounts[shown] = typed;
        shown = type();
        if (!(shown === 'fixed' && Number(typed) > 100)) field('value').value = amounts[shown] ?? '';
        draw();
    }));

    form.addEventListener('click', (event) => {
        const button = event.target.closest('button[type="button"]');
        if (!button) return;
        if ('set' in button.dataset) {
            field(button.dataset.for).value = button.dataset.set;
        } else if ('until' in button.dataset) {
            // "Hôm nay" của một mã hẹn ngày sau nghĩa là chạy luôn.
            if (button.dataset.until === '0' && readTime(field('starts_at').value) > now()) field('starts_at').value = '';
            field('expires_at').value = ends(button.dataset.until);
        } else if ('suggest' in button.dataset) {
            const codes = suggestCodes(type(), readValue(type(), field('value').value), JSON.parse(form.dataset.taken));
            field('code').value = codes[(codes.indexOf(field('code').value) + 1) % codes.length];
        } else {
            return;
        }
        draw();
    });

    // Sửa lại mã khi rời ô chứ không phải lúc đang gõ, vì bộ gõ tiếng Việt cần giữ nguyên chữ đang ghép.
    field('code').addEventListener('change', () => {
        field('code').value = codeFrom(field('code').value);
        draw();
    });
    form.addEventListener('input', draw);
    form.addEventListener('change', draw);
    window.addEventListener('pageshow', draw);
    draw();
}
