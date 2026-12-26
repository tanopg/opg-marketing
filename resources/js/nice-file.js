/**
 * Ô chọn file dễ thấy: mọi <input type="file"> đang hiện (không ẩn / sr-only / data-native) được bọc thành khung kéo thả —
 * viền đứt, biểu tượng, "Kéo thả hoặc chọn file", loại file nhận; chọn xong hiện tên + dung lượng, nút bỏ chọn. Input thật phủ trong suốt
 * lên khung nên bấm / thả file vẫn là hành vi gốc của trình duyệt; form gửi như cũ. CSS: resources/css/nice-select.css (phần .nf-*).
 */
const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 16V4m0 0-4 4m4-4 4 4"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>';
const FILE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg>';
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const size = (b) => b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(0) + ' KB' : (b / 1048576).toFixed(1) + ' MB';

function hint(accept) {
    if (!accept) return '';
    const parts = accept.split(',').map((x) => x.trim()).filter(Boolean)
        .map((x) => x === 'image/*' ? 'Ảnh' : x.startsWith('image/') ? x.slice(6).toUpperCase() : x.replace(/^\./, '').toUpperCase());
    return [...new Set(parts)].join(', ');
}

function enhance(input) {
    if (input.dataset.nf || input.hasAttribute('data-native')) return;
    const cls = input.className || '';
    if (/(^|\s)(hidden|sr-only)(\s|$)/.test(cls) || input.closest('.sr-only, [hidden]') || getComputedStyle(input).display === 'none') return;
    input.dataset.nf = '1';
    const box = document.createElement('div');
    box.className = 'nf-drop' + (/(^|\s)text-(xs|sm|\[1[23]px\])/.test(cls) ? ' nf-sm' : '');
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    input.className = 'nf-input';
    const body = document.createElement('div');
    body.className = 'nf-body';
    box.appendChild(body);
    const types = hint(input.accept);
    const render = () => {
        const files = [...(input.files || [])];
        box.classList.toggle('nf-has', files.length > 0);
        if (!files.length) {
            body.innerHTML = `<span class="nf-ic">${ICON}</span><span class="nf-txt"><b>Chọn file</b> hoặc kéo thả vào đây${types ? `<small>${esc(types)}${input.multiple ? ' · chọn được nhiều file' : ''}</small>` : ''}</span>`;
            return;
        }
        const list = files.slice(0, 4).map((f) => `<span class="nf-file">${FILE}<span>${esc(f.name)}</span><em>${size(f.size)}</em></span>`).join('');
        body.innerHTML = `<span class="nf-files">${list}${files.length > 4 ? `<span class="nf-more">+${files.length - 4} file khác</span>` : ''}</span><span class="nf-actions"><span class="nf-change">Đổi file</span><button type="button" class="nf-clear" aria-label="Bỏ chọn">✕</button></span>`;
        body.querySelector('.nf-clear').addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); });
    };
    input.addEventListener('change', render);
    ['dragenter', 'dragover'].forEach((t) => box.addEventListener(t, () => box.classList.add('nf-over')));
    ['dragleave', 'drop'].forEach((t) => box.addEventListener(t, () => box.classList.remove('nf-over')));
    input.form?.addEventListener('reset', () => setTimeout(render));
    render();
}

const scan = (root = document) => root.querySelectorAll?.('input[type=file]').forEach(enhance);
const start = () => {
    scan();
    new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) { n.matches?.('input[type=file]') ? enhance(n) : scan(n); } })))
        .observe(document.body, { childList: true, subtree: true });
};
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
