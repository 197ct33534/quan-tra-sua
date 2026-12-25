import assert from 'node:assert/strict';
import { test } from 'node:test';
import { askLatest } from '../../resources/js/menu-template.js';

/** Máy chủ giả: mỗi lần hỏi để lại một chỗ chờ, test tự quyết định câu nào về trước. */
const server = (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const waiting = [];
    const shown = [];
    const edited = askLatest(() => new Promise((resolve, reject) => waiting.push({ resolve, reject })), (answer) => shown.push(answer), (error) => shown.push(error.message));

    return { waiting, shown, edited, tick: (ms) => t.mock.timers.tick(ms), settle: () => new Promise((resolve) => setImmediate(resolve)) };
};

test('gõ liền tay chỉ hỏi một lần, sau khi ngừng 300 ms', (t) => {
    const { waiting, edited, tick } = server(t);
    edited();
    tick(200);
    edited();
    tick(299);
    assert.equal(waiting.length, 0);
    tick(1);
    assert.equal(waiting.length, 1);
});

test('câu trả lời cũ về muộn thì bỏ', async (t) => {
    const { waiting, shown, edited, tick, settle } = server(t);
    edited();
    tick(300);
    edited();
    tick(300);
    waiting[1].resolve('mới');
    await settle();
    waiting[0].resolve('cũ');
    await settle();
    assert.deepEqual(shown, ['mới']);
});

test('đang gõ tiếp thì câu trả lời cho dữ liệu trước đó không còn đúng', async (t) => {
    const { waiting, shown, edited, tick, settle } = server(t);
    edited();
    tick(300);
    edited();
    waiting[0].resolve('cũ');
    await settle();
    assert.deepEqual(shown, []);
});

test('hỏng thì báo, lần sửa sau vẫn hỏi lại', async (t) => {
    const { waiting, shown, edited, tick, settle } = server(t);
    edited();
    tick(300);
    waiting[0].reject(new Error('mất mạng'));
    await settle();
    assert.deepEqual(shown, ['mất mạng']);
    edited();
    tick(300);
    waiting[1].resolve('mới');
    await settle();
    assert.deepEqual(shown, ['mất mạng', 'mới']);
});

test('lần hỏi cũ hỏng muộn thì không báo đè lên kết quả mới', async (t) => {
    const { waiting, shown, edited, tick, settle } = server(t);
    edited();
    tick(300);
    edited();
    tick(300);
    waiting[1].resolve('mới');
    await settle();
    waiting[0].reject(new Error('hết giờ'));
    await settle();
    assert.deepEqual(shown, ['mới']);
});
