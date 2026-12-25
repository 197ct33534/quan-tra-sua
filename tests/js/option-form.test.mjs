import assert from 'node:assert/strict';
import { test } from 'node:test';
import { saveWarning, tickCategory } from '../../resources/js/option-form.js';

const ticks = (boxes) => boxes.map((box) => box.checked);
const boxes = (...checked) => checked.map((value) => ({ checked: value }));

test('bỏ chọn cả danh mục trả lại đúng những món đã chọn từ trước', () => {
    const list = boxes(true, false, true);
    tickCategory(list, true);
    assert.deepEqual(ticks(list), [true, true, true]);
    tickCategory(list, false);
    assert.deepEqual(ticks(list), [true, false, true]);
});

test('cả danh mục vốn đã chọn thì bấm là bỏ hết, bấm lại là chọn hết', () => {
    const list = boxes(true, true);
    tickCategory(list, false);
    assert.deepEqual(ticks(list), [false, false]);
    tickCategory(list, true);
    assert.deepEqual(ticks(list), [true, true]);
});

test('chỉ hoàn tác lần chọn gần nhất', () => {
    const list = boxes(true, false);
    tickCategory(list, true);
    tickCategory(list, false);
    list[0].checked = false;
    tickCategory(list, true);
    tickCategory(list, false);
    assert.deepEqual(ticks(list), [false, false]);
});

test('câu hỏi lại nêu lựa chọn bị bỏ và số món bị gỡ', () => {
    assert.equal(saveWarning([], []), '');
    assert.match(saveWarning(['Kem', 'Pudding'], []), /Bạn vừa bỏ: Kem, Pudding\./);
    const detached = saveWarning([], ['Trà đào', 'Trà vải']);
    assert.match(detached, /2 món/);
    assert.match(detached, /Trà đào, Trà vải/);
    assert.match(saveWarning(['Kem'], Array.from({ length: 12 }, (_, i) => `Món ${i}`)), /Kem[\s\S]*12 món[\s\S]*…/);
});
