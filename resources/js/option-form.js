// Phần tính toán của form nhóm lựa chọn và form món. Không đụng DOM ngoài thuộc tính `checked`.

const before = new WeakMap();

/**
 * Chọn hoặc bỏ cả danh mục. Bỏ ngay sau khi chọn là hoàn tác, nên trả lại đúng những ô đã chọn từ trước;
 * bỏ hết sẽ gỡ nhầm nhóm khỏi các món đang dùng.
 *
 * @param {{checked: boolean}[]} boxes
 * @param {boolean} checked
 */
export function tickCategory(boxes, checked) {
    boxes.forEach((box) => {
        if (checked) before.set(box, box.checked);
        box.checked = checked || (before.get(box) ?? false);
        if (!checked) before.delete(box);
    });
}

/**
 * Câu hỏi lại trước khi lưu, trống nếu không mất gì.
 *
 * @param {string[]} removed tên lựa chọn và nhóm riêng đã bỏ
 * @param {string[]} detached tên món sẽ bị gỡ khỏi nhóm
 */
export function saveWarning(removed, detached) {
    const lines = [];
    if (removed.length) lines.push(`Bạn vừa bỏ: ${removed.join(', ')}. Lưu xong khách sẽ không chọn được nữa.`);
    if (detached.length) {
        const names = detached.slice(0, 8).join(', ') + (detached.length > 8 ? '…' : '');
        lines.push(`${detached.length} món sẽ không còn hỏi khách nhóm này: ${names}.`);
    }

    return lines.length ? `${lines.join('\n\n')}\n\nLưu chứ?` : '';
}
