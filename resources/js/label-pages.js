// Chia chữ của một phần thành nhiều tem. Không đụng DOM: nơi gọi đưa vào hàm `fits` để đo.

// 9pt xuống 6pt, bước 0,25pt.
export const SIZES = Array.from({ length: 13 }, (_, step) => 9 - step * 0.25);

/**
 * Chọn cỡ chữ và số tem: cỡ lớn nhất vừa một tem; nếu không có thì giữ số tem ít nhất
 * (ở cỡ nhỏ nhất) và lấy cỡ chữ lớn nhất cho số đó.
 *
 * @param {number[]} sizes từ lớn tới nhỏ
 * @param {(size: number) => object[][]} split chia chữ thành các trang ở một cỡ
 */
export function chooseLayout(sizes, split) {
    const tried = [];
    for (const size of sizes) {
        const pages = split(size);
        if (pages.length === 1) return { size, pages };
        tried.push({ size, pages });
    }
    const fewest = tried.at(-1).pages.length;

    return tried.find((layout) => layout.pages.length <= fewest);
}

/** Tách dòng tùy chọn sau " | " và ", ", dấu phân cách nằm ở cuối đoạn trước. */
export function optionChunks(line) {
    return line.split(/(?<= \| |, )/).filter(Boolean);
}

/** Cắt theo chữ người đọc thấy, để không vỡ emoji hay dấu tiếng Việt. */
function characters(text) {
    return Intl.Segmenter
        ? Array.from(new Intl.Segmenter('vi').segment(text), (part) => part.segment)
        : Array.from(text);
}

/** Số phần tử đầu nhiều nhất mà vẫn vừa. */
function longest(count, fitsFirst) {
    let low = 0;
    let high = count;
    while (low < high) {
        const middle = Math.ceil((low + high) / 2);
        if (fitsFirst(middle)) low = middle;
        else high = middle - 1;
    }

    return low;
}

/**
 * Xếp các đoạn vào trang theo thứ tự. Đoạn vừa một trang thì không bị cắt; dài hơn thì cắt sau
 * dấu cách, chữ dài hơn cả trang thì cắt giữa ký tự.
 *
 * @param {{kind: 'name'|'options'|'note', text: string}[]} chunks
 * @param {(page: {kind: string, text: string}[], index: number) => boolean} fits
 */
export function paginate(chunks, fits) {
    const pages = [];
    let page = [];
    const turnPage = () => {
        pages.push(page);
        page = [];
    };

    for (const { kind, text } of chunks) {
        let rest = text;
        const fitsHere = (part) => fits([...page, { kind, text: part }], pages.length);
        const fitsNext = (part) => fits([{ kind, text: part }], pages.length + 1);
        const take = (part) => {
            page.push({ kind, text: part });
            rest = rest.slice(part.length);
        };

        while (rest) {
            if (fitsHere(rest)) {
                take(rest);
                continue;
            }
            if (page.length && fitsNext(rest)) {
                turnPage();
                continue;
            }

            const words = rest.split(/(?<=\s)/);
            const whole = longest(words.length, (count) => fitsHere(words.slice(0, count).join('')));
            if (whole) {
                take(words.slice(0, whole).join(''));
                continue;
            }
            if (page.length && fitsNext(words[0])) {
                turnPage();
                continue;
            }

            const letters = characters(words[0]);
            const some = longest(letters.length, (count) => fitsHere(letters.slice(0, count).join('')));
            if (some) {
                take(letters.slice(0, some).join(''));
            } else if (page.length) {
                turnPage();
            } else {
                // Trang trống cũng không chứa nổi một ký tự: vẫn phải đặt vào để không lặp mãi.
                take(letters[0]);
                turnPage();
            }
        }
    }

    if (page.length) pages.push(page);

    return pages;
}
