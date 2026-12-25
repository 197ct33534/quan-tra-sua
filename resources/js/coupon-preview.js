// Phần tính toán của phiếu xem trước. Không đụng DOM để chạy được bằng node --test.

const MINUTE = 60000;
const DAY = 1440 * MINUTE;
const number = new Intl.NumberFormat('vi-VN');

export const count = (value) => number.format(value);
export const money = (value) => `${count(value)}đ`;

/** Khớp Coupon::amountShort(): "15%", "15K" hoặc "15.500đ". */
export function amountShort(type, value) {
    if (type === 'percent') return `${value}%`;

    return value % 1000 === 0 ? `${count(value / 1000)}K` : money(value);
}

/** Khớp Coupon::amountOff(): phần trăm làm tròn xuống, không bớt quá tiền món. */
export function amountOff(type, value, subtotal) {
    const amount = type === 'percent' ? Math.floor((subtotal * value) / 100) : value;

    return Math.min(Math.max(0, amount), subtotal);
}

/** Mức giảm đọc từ ô nhập, 0 khi chưa nhập hoặc máy chủ sẽ từ chối. */
export function readValue(type, text) {
    const value = Number(text);

    return Number.isInteger(value) && value >= 1 && value <= (type === 'percent' ? 100 : 9999999999) ? value : 0;
}

/** Đưa chữ gõ tự do về đúng dạng máy chủ nhận: "giảm 20" thành "GIAM20". */
export function codeFrom(text) {
    return text.normalize('NFD').replace(/\p{M}/gu, '').replace(/[đĐ]/g, 'D').toUpperCase().replace(/[^A-Z0-9_-]/g, '').slice(0, 50);
}

/** Các mã để gợi ý, theo mức giảm và chưa mã nào đang dùng. */
export function suggestCodes(type, value, taken) {
    let tail = '';
    if (value) tail = type === 'fixed' && value % 1000 === 0 ? `${value / 1000}K` : String(value);
    const free = (code) => {
        let unique = code;
        for (let next = 2; taken.includes(unique); next++) unique = `${code}-${next}`;

        return unique;
    };

    return ['GIAM', 'CHAOBAN', 'VUIVE', 'MOIBAN', 'HENGAP'].map((word) => free(word + tail));
}

// Ô ngày giờ ghi theo giờ của quán. Coi nó là UTC để cộng trừ mà không dính múi giờ của máy đang mở trang.
export const readTime = (text) => (text ? Date.parse(`${text}Z`) : null);

/** Hết ngày thứ `days` kể từ lúc mã bắt đầu, dạng ô datetime-local nhận. */
export const endAfter = (from, days) => `${new Date(from + days * DAY).toISOString().slice(0, 10)}T23:59`;

function clock(time) {
    const [date, hour] = new Date(time).toISOString().split('T');

    return `${hour.slice(0, 5)} ${date.split('-').reverse().join('/')}`;
}

function span(length) {
    if (length >= DAY) return `${Math.floor(length / DAY)} ngày`;
    if (length >= 60 * MINUTE) return `${Math.floor(length / 60 / MINUTE)} giờ`;

    return `${Math.max(1, Math.floor(length / MINUTE))} phút`;
}

/** Câu đọc được của hai ô ngày giờ, kèm trạng thái tương ứng của mã. */
export function schedule(start, end, now) {
    if (start && end && end <= start) return { state: 'wrong', text: 'Ngày kết thúc phải sau ngày bắt đầu.' };

    const from = start ? `Từ ${clock(start)}` : 'Chạy ngay khi lưu';
    if (end && end <= now) return { state: 'expired', text: `Đã kết thúc lúc ${clock(end)}` };
    const until = end ? `đến ${clock(end)} (${span(end - Math.max(start ?? now, now))})` : 'không hết hạn';

    return { state: start > now ? 'upcoming' : 'running', text: `${from}, ${until}` };
}
