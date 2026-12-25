/**
 * Hỏi lại máy chủ sau khi ngừng sửa. Sửa tiếp trong lúc chờ thì câu trả lời đó đã cũ nên bỏ. Hỏng thì không làm gì.
 *
 * @template T
 * @param {() => Promise<T>} ask
 * @param {(answer: T) => void} show
 * @returns {() => void} gọi mỗi khi có gì vừa sửa
 */
export function askLatest(ask, show, wait = 300) {
    let turn = 0;
    let timer;

    return () => {
        const mine = ++turn;
        clearTimeout(timer);
        timer = setTimeout(async () => {
            let answer;
            try {
                answer = await ask();
            } catch {
                return;
            }
            if (mine === turn) show(answer);
        }, wait);
    };
}
