// Menggambar teks polos seperti x^2 atau 19/4 sebagai rumus. Nilai input tidak pernah diubah di sini.

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' };
const escapeHtml = (text) => text.replace(/[&<>"]/g, (c) => ESCAPES[c]);

const OPERAND = '\\d+(?:[.,]\\d+)?|\\([^()]*\\)|\\d*[a-z](?![a-z])';
const FRACTION = new RegExp(`^(${OPERAND})(\\s*/\\s*)(${OPERAND})?`, 'i');
const HOLE = '<span class="math-hole"></span>';

// caret dan anchor adalah posisi di teks polos; -1 berarti tanpa kursor. Kursor digambar tepat satu kali.
export function renderMath(text, caret = -1, anchor = caret) {
    const length = text.length;
    const from = Math.min(caret, anchor);
    const to = Math.max(caret, anchor);
    let caretDrawn = false;

    const mark = (i) => {
        if (i !== caret || caretDrawn) return '';
        caretDrawn = true;
        return '<span class="math-caret"></span>';
    };
    const marks = (start, end) => {
        let out = '';
        for (let i = start; i < end; i++) out += mark(i);
        return out;
    };
    const glyph = (i, html, className = '') => {
        const selected = i >= from && i < to ? ' is-selected' : '';
        return `${mark(i)}<span data-i="${i}" class="${className}${selected}">${html}</span>`;
    };
    const plain = (start, end) => {
        let out = '';
        for (let i = start; i < end; i++) {
            const char = text[i];
            if (/[a-z]/i.test(char)) out += glyph(i, `<i>${char}</i>`);
            else if (char === '-' && !/[a-z]{2}$/i.test(text.slice(0, i))) out += glyph(i, '−');
            else if (char === '*') out += glyph(i, '×', 'math-times');
            else out += glyph(i, escapeHtml(char));
        }
        return out;
    };
    const closing = (open) => {
        let depth = 0;
        for (let i = open; i < length; i++) {
            if (text[i] === '(') depth++;
            if (text[i] === ')' && --depth === 0) return i;
        }
        return -1;
    };

    const run = (start, end) => {
        let out = '';
        let i = start;
        while (i < end) {
            const rest = text.slice(i, end);
            const before = text[i - 1] || '';
            let match;

            if (/^sqrt\(/i.test(rest) && !/[a-z]/i.test(before)) {
                const found = closing(i + 4);
                const close = found < 0 || found >= end ? -1 : found;
                const stop = close < 0 ? end : close;
                out += `${mark(i)}<span class="math-root"><b data-i="${i}">√</b><span>`;
                out += marks(i + 1, i + 5) + run(i + 5, stop) + mark(stop);
                out += `${stop === i + 5 ? HOLE : ''}</span></span>`;
                i = close < 0 ? end : close + 1;
                continue;
            }

            match = !/[\d.,a-z^)]/i.test(before) || text[i] === '(' ? FRACTION.exec(rest) : null;
            if (match) {
                const top = i + match[1].length;
                const slash = top + match[2].indexOf('/');
                const bottom = top + match[2].length;
                const stop = bottom + (match[3] || '').length;
                out += `<span class="math-fraction"><span>${run(i, top)}${marks(top, slash + 1)}</span>`;
                out += `<span>${marks(slash + 1, bottom)}${run(bottom, stop)}${mark(stop)}${match[3] ? '' : HOLE}</span></span>`;
                i = stop;
                continue;
            }

            if (text[i] === '^') {
                const tail = text.slice(i + 1, end);
                let size = 0;
                if ((match = /^-?\(/.exec(tail))) {
                    const found = closing(i + match[0].length);
                    size = (found < 0 || found >= end ? end : found + 1) - i - 1;
                } else {
                    size = /^-?(\d+|[a-z](?![a-z]))?/i.exec(tail)[0].length;
                }
                const stop = i + 1 + size;
                out += `${mark(i)}<sup data-i="${i}">${plain(i + 1, stop)}${mark(stop)}${size ? '' : HOLE}</sup>`;
                i = stop;
                continue;
            }

            if ((match = /^[a-z]+/i.exec(rest))) {
                const word = match[0];
                const isTimes = word.toLowerCase() === 'x' && /\d\s+$/.test(text.slice(0, i)) && /^\s+\d/.test(text.slice(i + 1));
                if (isTimes) out += glyph(i, '×', 'math-times');
                else if (word.length === 1) out += plain(i, i + 1);
                else for (let k = 0; k < word.length; k++) out += glyph(i + k, word[k]);
                i += word.length;
                continue;
            }

            out += plain(i, i + 1);
            i++;
        }
        return out;
    };

    return run(0, length) + mark(length);
}

function paint(input) {
    const mirror = document.querySelector(`[data-math-mirror="${input.id}"]`);
    if (!mirror) return;
    const focused = document.activeElement === input;
    const backward = input.selectionDirection === 'backward';
    const caret = backward ? input.selectionStart : input.selectionEnd;
    const anchor = backward ? input.selectionEnd : input.selectionStart;
    let html = renderMath(input.value, focused ? caret : -1, focused ? anchor : -1);
    if (!input.value) {
        html += `<span class="math-placeholder">${escapeHtml(input.placeholder)}</span>`;
    }
    if (mirror.innerHTML !== html) mirror.innerHTML = html;
}

export function paintMathFields() {
    document.querySelectorAll('[data-math-field] [data-math-input]').forEach(paint);
    document.querySelectorAll('[data-math-text]').forEach((el) => {
        if (el.dataset.mathDrawn === el.dataset.mathText) return;
        el.innerHTML = renderMath(el.dataset.mathText);
        el.dataset.mathDrawn = el.dataset.mathText;
    });
}

// Huruf terdekat dengan titik yang ditekan menentukan posisi kursor di teks polos.
function positionAt(input, x, y) {
    let nearest = null;
    let shortest = Infinity;
    document.querySelectorAll(`[data-math-mirror="${input.id}"] [data-i]`).forEach((el) => {
        const box = el.getBoundingClientRect();
        const dx = Math.max(box.left - x, 0, x - box.right);
        const dy = Math.max(box.top - y, 0, y - box.bottom);
        const distance = dx + dy * 2;
        if (distance < shortest) {
            shortest = distance;
            nearest = Number(el.dataset.i) + (x > (box.left + box.right) / 2 ? 1 : 0);
        }
    });
    return nearest ?? 0;
}

function select(input, anchor, caret) {
    input.setSelectionRange(Math.min(anchor, caret), Math.max(anchor, caret), caret < anchor ? 'backward' : 'forward');
    paint(input);
}

const fieldInput = (event) => event.target.closest?.('[data-math-field]')?.querySelector('[data-math-input]');

export function initMathFields() {
    document.documentElement.dataset.mathLive = '';
    paintMathFields();

    let drag = null;
    document.addEventListener('mousedown', (event) => {
        const input = event.button === 0 ? fieldInput(event) : null;
        if (!input) return;
        event.preventDefault();
        input.focus();
        const at = positionAt(input, event.clientX, event.clientY);
        if (event.detail >= 3) {
            select(input, 0, input.value.length);
        } else if (event.detail === 2) {
            const start = at - /[a-z0-9.]*$/i.exec(input.value.slice(0, at))[0].length;
            select(input, start, at + /^[a-z0-9.]*/i.exec(input.value.slice(at))[0].length);
        } else {
            const anchor = !event.shiftKey ? at : input.selectionDirection === 'backward' ? input.selectionEnd : input.selectionStart;
            select(input, anchor, at);
            drag = { input, anchor };
        }
    });
    document.addEventListener('mousemove', (event) => {
        if (!drag) return;
        if (event.buttons === 0) drag = null;
        else select(drag.input, drag.anchor, positionAt(drag.input, event.clientX, event.clientY));
    });
    document.addEventListener('mouseup', () => (drag = null));

    for (const type of ['input', 'focusin', 'focusout', 'keyup']) {
        document.addEventListener(type, (event) => {
            const input = fieldInput(event);
            if (input) requestAnimationFrame(() => paint(input));
        });
    }
    document.addEventListener('selectionchange', () => {
        const input = document.activeElement;
        if (input?.matches?.('[data-math-field] [data-math-input]')) paint(input);
    });

    document.addEventListener('click', (event) => {
        const clear = event.target.closest?.('[data-math-clear]');
        const input = clear && document.getElementById(clear.dataset.mathClear);
        if (!input) return;
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
    });
}
