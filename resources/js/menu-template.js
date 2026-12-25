/**
 * Hỏi lại máy chủ sau khi ngừng sửa. Sửa tiếp trong lúc chờ thì lần hỏi đó đã cũ nên bỏ, dù được hay hỏng.
 *
 * @template T
 * @param {() => Promise<T>} ask
 * @param {(answer: T) => void} show
 * @param {() => void} fail
 * @returns {() => void} gọi mỗi khi có gì vừa sửa
 */
export function askLatest(ask, show, fail, wait = 300) {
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
                if (mine === turn) fail();
                return;
            }
            if (mine === turn) show(answer);
        }, wait);
    };
}
