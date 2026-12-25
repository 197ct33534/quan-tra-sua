import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { customerLine } from '../../resources/js/choice-line.js';

// Cùng dữ liệu với CustomerTextTest: chữ do script vẽ phải khớp từng chữ với chữ do server in.
const lines = JSON.parse(readFileSync(new URL('../fixtures/choice-lines.json', import.meta.url), 'utf8'));

/** Gom bản chụp thành các nhóm như trang món đọc được từ các ô đang chọn. */
function pickedGroups(options) {
    const groups = [];
    let last = null;
    for (const option of options) {
        if (last?.group !== option.group || last.group_id !== option.group_id) {
            groups.push({ name: option.group, multiple: option.multiple, names: [] });
        }
        const name = option.name || option.label;
        if (name) groups.at(-1).names.push(name);
        last = option;
    }
    return groups;
}

test('the script writes the same line as the server for every shared case', () => {
    assert.ok(lines.length > 0);
    for (const { options, customer } of lines) assert.equal(customerLine(pickedGroups(options)), customer);
});

test('groups without a choice leave no trace and do not split a repeated group', () => {
    const topping = (...names) => ({ name: 'Topping', multiple: true, names });
    assert.equal(customerLine([{ name: 'Size', multiple: false, names: [] }, topping()]), '');
    assert.equal(customerLine([topping('Kem'), { name: 'Hộp', multiple: false, names: [] }, topping('Thạch')]), 'Topping: Kem, Thạch');
});
