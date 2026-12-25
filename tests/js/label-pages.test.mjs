import assert from 'node:assert/strict';
import { test } from 'node:test';
import { optionChunks, paginate } from '../../resources/js/label-pages.js';

// Giả lập tem chứa được tối đa `max` ký tự.
const upTo = (max) => (page) => page.reduce((total, chunk) => total + chunk.text.length, 0) <= max;
const options = (text) => ({ kind: 'options', text });
const note = (text) => ({ kind: 'note', text });
const texts = (pages) => pages.map((page) => page.map((chunk) => chunk.text));

// Mọi trường hợp: nối chữ của các trang phải bằng đúng đầu vào.
function pagesOf(chunks, fits) {
    const pages = paginate(chunks, fits);
    assert.equal(
        pages.flat().map((chunk) => chunk.text).join(''),
        chunks.map((chunk) => chunk.text).join(''),
    );
    return pages;
}

test('options are split after the separators, which stay with the chunk before', () => {
    assert.deepEqual(optionChunks('Size M | 50% Đường | Topping A, B'), ['Size M | ', '50% Đường | ', 'Topping A, ', 'B']);
    assert.deepEqual(optionChunks(''), []);
});

test('everything that fits stays on one page', () => {
    assert.equal(pagesOf([{ kind: 'name', text: 'Trà sữa' }, options('Size M')], upTo(50)).length, 1);
});

test('breaks between options and never inside one that fits a page', () => {
    const pages = pagesOf(['aaaa bbbb | ', 'cccc dddd | ', 'eeee'].map(options), upTo(20));

    assert.deepEqual(texts(pages), [['aaaa bbbb | '], ['cccc dddd | ', 'eeee']]);
});

test('a chunk longer than a page breaks after a space', () => {
    const pages = pagesOf([{ kind: 'name', text: 'Trà' }, note('một hai ba bốn năm sáu bảy tám')], upTo(12));

    assert.ok(pages.length > 1);
    for (const page of pages.slice(0, -1)) assert.ok(page.at(-1).text.endsWith(' '), JSON.stringify(page));
    for (const page of pages) assert.ok(upTo(12)(page));
});

test('a run without spaces breaks between characters', () => {
    const pages = pagesOf([note('x'.repeat(300))], upTo(40));

    assert.equal(pages.length, 8);
});

test('a run without spaces fills the room left on the first page', () => {
    const pages = pagesOf([{ kind: 'name', text: 'Trà' }, note('x'.repeat(30))], upTo(20));

    assert.deepEqual(texts(pages), [['Trà', 'x'.repeat(17)], ['x'.repeat(13)]]);
});

test('emoji are never cut in half', () => {
    for (const emoji of ['🧋', '👨‍👩‍👧']) {
        const pages = pagesOf([note(emoji.repeat(100))], upTo(33));

        for (const chunk of pages.flat()) {
            assert.equal(chunk.text.replaceAll(emoji, ''), '');
        }
    }
});

test('ends even when nothing ever fits', () => {
    const pages = pagesOf([options('Size M | '), note('ghi chú 🧋')], () => false);

    assert.ok(pages.length > 1);
});

test('tells fits which page it is filling', () => {
    // Trang đầu chứa 10 ký tự, trang sau chỉ 5 vì có thêm dòng tên món.
    const fits = (page, index) => upTo(index === 0 ? 10 : 5)(page);
    const pages = pagesOf(['aaaa ', 'bbbb ', 'cccc ', 'dddd'].map(options), fits);

    assert.deepEqual(texts(pages), [['aaaa ', 'bbbb '], ['cccc '], ['dddd']]);
});
