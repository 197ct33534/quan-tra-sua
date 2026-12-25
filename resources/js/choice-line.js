/**
 * Dòng lựa chọn cho khách, phải khớp từng chữ với OrderItem::customerLine(). Hai bên cùng thử với tests/fixtures/choice-lines.json.
 * @param {{ name: string, multiple: boolean, names: string[] }[]} groups Theo thứ tự trên trang, `names` là tên các lựa chọn đang chọn.
 */
export function customerLine(groups) {
    const parts = [];
    let last = null;
    for (const { name, multiple, names } of groups) {
        if (!names.length) continue;
        const text = names.join(', ');
        // Hai nhóm chọn nhiều cùng tên đứng liền nhau thì đọc như một nhóm.
        if (multiple && last === name) parts[parts.length - 1] += `, ${text}`;
        else if (!multiple && text.toLowerCase().includes(name.toLowerCase())) parts.push(text);
        else parts.push(`${name}: ${text}`);
        last = multiple ? name : null;
    }
    return parts.join(' | ');
}
