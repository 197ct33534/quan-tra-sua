import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { amountOff, amountShort, codeFrom, endAfter, readTime, readValue, schedule, suggestCodes } from '../../resources/js/coupon-preview.js';

const now = readTime('2026-12-25T14:48');

test('phiếu xem trước tính tiền giống máy chủ', () => {
    // CouponAdminTest đọc cùng tệp này.
    for (const row of JSON.parse(readFileSync(new URL('../fixtures/coupon-amounts.json', import.meta.url)))) {
        assert.equal(amountOff(row.type, row.value, row.subtotal), row.off, JSON.stringify(row));
        assert.equal(amountShort(row.type, row.value), row.short);
    }
});

test('mức giảm máy chủ sẽ từ chối thì coi như chưa nhập', () => {
    assert.deepEqual(['', '0', '-5', '101', '12.5', 'abc'].map((text) => readValue('percent', text)), [0, 0, 0, 0, 0, 0]);
    assert.equal(readValue('percent', '100'), 100);
    assert.equal(readValue('fixed', '101'), 101);
    assert.equal(readValue('fixed', '10000000000'), 0);
});

test('mã gõ có dấu, có khoảng trắng được đưa về dạng máy chủ nhận', () => {
    assert.equal(codeFrom('giảm 20'), 'GIAM20');
    assert.equal(codeFrom(' Đồng-giá_19K! '), 'DONG-GIA_19K');
    assert.equal(codeFrom('a'.repeat(60)).length, 50);
});

test('gợi ý mã theo mức giảm và tránh mã đang có', () => {
    assert.equal(suggestCodes('percent', 20, [])[0], 'GIAM20');
    assert.equal(suggestCodes('fixed', 20000, [])[0], 'GIAM20K');
    assert.equal(suggestCodes('fixed', 15500, [])[0], 'GIAM15500');
    assert.equal(suggestCodes('percent', 0, [])[0], 'GIAM');
    assert.equal(suggestCodes('percent', 20, ['GIAM20', 'GIAM20-2'])[0], 'GIAM20-3');
});

test('chọn nhanh thời gian luôn hết vào cuối ngày, qua được tháng và năm', () => {
    assert.equal(endAfter(now, 0), '2026-12-25T23:59');
    assert.equal(endAfter(now, 7), '2027-01-01T23:59');
    assert.equal(endAfter(readTime('2028-02-28T00:00'), 1), '2028-02-29T23:59');
});

test('câu thời gian và trạng thái đi cùng nhau', () => {
    const read = (start, end) => schedule(readTime(start), readTime(end), now);
    assert.deepEqual(read('', ''), { state: 'running', text: 'Chạy ngay khi lưu, không hết hạn' });
    assert.deepEqual(read('', '2027-01-01T23:59'), { state: 'running', text: 'Chạy ngay khi lưu, đến 23:59 01/01/2027 (7 ngày)' });
    assert.deepEqual(read('2026-12-01T08:00', '2026-12-25T17:00'), { state: 'running', text: 'Từ 08:00 01/12/2026, đến 17:00 25/12/2026 (2 giờ)' });
    assert.deepEqual(read('2026-12-26T08:00', '2026-12-26T08:30'), { state: 'upcoming', text: 'Từ 08:00 26/12/2026, đến 08:30 26/12/2026 (30 phút)' });
    assert.deepEqual(read('', '2026-12-25T14:48'), { state: 'expired', text: 'Đã kết thúc lúc 14:48 25/12/2026' });
    assert.equal(read('2026-12-30T10:00', '2026-12-30T10:00').state, 'wrong');
});
