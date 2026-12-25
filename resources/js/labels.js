// Đo chữ trên tem và chia thành nhiều tem khi 6pt vẫn không đủ chỗ.
import { chooseLayout, optionChunks, paginate, SIZES } from './label-pages.js';

function element(tag, text, className) {
    const node = document.createElement(tag);
    node.textContent = text;
    if (className) node.className = className;

    return node;
}

/** Vẽ một tem vào `label`. `count` là số tem của phần này. */
function draw(label, cup, page, index, count, size) {
    const textOf = (kind) => page.filter((chunk) => chunk.kind === kind).map((chunk) => chunk.text).join('');
    const header = cup.header.cloneNode(true);
    if (count > 1) header.querySelector('[data-position]').textContent += ` · tem ${index + 1}/${count}`;

    const nodes = [header];
    const name = textOf('name');
    // Tem tiếp theo nhắc lại tên món trên một dòng.
    if (index > 0) nodes.push(element('h1', cup.name, 'title'));
    if (name) nodes.push(element(index > 0 ? 'p' : 'h1', name));
    if (textOf('options')) nodes.push(element('p', textOf('options')));
    if (textOf('note')) {
        const note = element('p', '');
        note.append(element('b', textOf('note')));
        nodes.push(note);
    }
    nodes.push(cup.footer.cloneNode(true));

    label.style.fontSize = `${size}pt`;
    label.replaceChildren(...nodes);
}

function layoutCup(article, measured) {
    const textOf = (part) => article.querySelector(`[data-part="${part}"]`)?.textContent ?? '';
    const cup = {
        header: article.querySelector('header'),
        footer: article.querySelector('footer'),
        name: textOf('name'),
    };
    const chunks = [
        { kind: 'name', text: cup.name },
        ...optionChunks(textOf('options')).map((text) => ({ kind: 'options', text })),
        { kind: 'note', text: textOf('note') },
    ].filter((chunk) => chunk.text);
    // Tem đã chia không còn `data-part`: giữ nguyên để gọi lại không làm mất phần nào.
    if (!chunks.length) return Number(article.dataset.labels ?? 1);

    // Phần giống hệt nhau thì dùng lại kết quả đo.
    const key = JSON.stringify([chunks, cup.footer.textContent]);
    const probe = article.cloneNode(false);
    // Đo trong khung nhỏ hơn tem thật 0,5mm mỗi chiều, để bản in xuống dòng hơi khác màn hình
    // (làm tròn, phông máy in) vẫn không bị che; cùng lề dưới 1,5mm là còn dư chừng một dòng 6pt.
    probe.style.width = '49.5mm';
    probe.style.height = '29.5mm';
    article.before(probe);
    try {
        // Lúc đo chưa biết tổng số tem nên giữ sẵn chỗ cho số dài nhất.
        const split = (size) => paginate(chunks, (page, index) => {
            draw(probe, cup, page, index, 99, size);

            return probe.scrollHeight <= probe.clientHeight;
        });
        if (!measured.has(key)) measured.set(key, chooseLayout(SIZES, split));
        const { size, pages } = measured.get(key);

        const labels = pages.map((page, index) => {
            const label = article.cloneNode(false);
            if (index > 0) label.removeAttribute('data-cup');
            label.classList.toggle('multi', pages.length > 1);
            draw(label, cup, page, index, pages.length, size);

            return label;
        });
        labels[0].dataset.labels = labels.length;
        article.replaceWith(...labels);

        return labels.length;
    } finally {
        probe.remove();
    }
}

/** Xử lý mọi `article[data-cup]` trong `root`, trả về số phần cần hơn một tem. */
export function layoutLabels(root) {
    const measured = new Map();

    return [...root.querySelectorAll('article[data-cup]')]
        .filter((article) => layoutCup(article, measured) > 1).length;
}

async function preparePrintPage(warning) {
    const button = document.getElementById('print-labels');
    button.disabled = true;
    try {
        await document.fonts.ready;
        document.body.classList.add('ready');
        const extra = layoutLabels(document);
        warning.textContent = `${extra} phần cần in thêm tem.`;
        warning.hidden = extra === 0;
    } catch (error) {
        // Bỏ khung cố định để tem cao tự do, không mất chữ.
        document.body.classList.remove('ready');
        warning.textContent = 'Chưa tự chia được tem. Bạn hãy kiểm tra từng tem trước khi in.';
        warning.hidden = false;
        console.error(error);
    } finally {
        button.disabled = false;
    }
}

const warning = document.getElementById('label-warning');
if (warning) preparePrintPage(warning);
