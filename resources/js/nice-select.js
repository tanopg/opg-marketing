/**
 * Khung chọn đẹp thay cho <select> gốc: giữ <select> thật (ẩn) để form, onchange, x-model chạy như cũ; vẽ nút + danh sách
 * tự làm (dấu ✓, tô dòng đang chọn, cuộn, ô tìm khi > 10 lựa chọn, phím ↑↓ Enter Esc, gõ chữ để nhảy). Điện thoại (cảm ứng) giữ
 * khung chọn gốc của máy. Bỏ qua: <select multiple>, size > 1, data-native. CSS: resources/css/nice-select.css.
 */
const coarse = window.matchMedia('(pointer: coarse)').matches;
const desc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
const descIdx = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
let openState = null;

const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const CHECK = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m5 10.5 3.2 3L15 6.5"/></svg>';
const CHEV = '<svg class="ns-chev" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 8 4 4 4-4"/></svg>';

function close() {
    if (!openState) return;
    openState.pop.remove();
    openState.btn.setAttribute('aria-expanded', 'false');
    openState.btn.classList.remove('ns-open');
    window.removeEventListener('scroll', openState.reposition, true);
    window.removeEventListener('resize', openState.reposition);
    openState = null;
}

function enhance(sel) {
    if (sel.dataset.ns || sel.multiple || sel.size > 1 || sel.hasAttribute('data-native') || coarse) return;
    sel.dataset.ns = '1';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = sel.className + ' ns-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    if (sel.getAttribute('aria-label') || sel.title) btn.setAttribute('aria-label', sel.getAttribute('aria-label') || sel.title);
    if (sel.id) { const lab = document.querySelector(`label[for="${CSS.escape(sel.id)}"]`); lab?.addEventListener('click', (e) => { e.preventDefault(); btn.focus(); }); }
    const icon = sel.nextElementSibling; // mũi tên vẽ đè lên select gốc → ẩn, nút đã có mũi tên riêng
    if (icon && (icon.tagName === 'svg' || icon.tagName === 'SVG' || icon.tagName === 'I') && /pointer-events-none/.test(icon.getAttribute('class') || '')) icon.style.display = 'none';
    sel.insertAdjacentElement('afterend', btn);
    sel.classList.add('ns-hidden');
    sel.tabIndex = -1;

    const refresh = () => {
        const o = sel.options[sel.selectedIndex];
        btn.innerHTML = `<span class="ns-label${o && o.value === '' ? ' ns-placeholder' : ''}">${esc(o ? o.text : '')}</span>${CHEV}`;
        btn.disabled = sel.disabled;
        btn.style.display = sel.style.display === 'none' || sel.hidden ? 'none' : '';
    };
    // x-model / code gán value trực tiếp → cập nhật nhãn
    Object.defineProperty(sel, 'value', { get() { return desc.get.call(this); }, set(v) { desc.set.call(this, v); refresh(); }, configurable: true });
    Object.defineProperty(sel, 'selectedIndex', { get() { return descIdx.get.call(this); }, set(v) { descIdx.set.call(this, v); refresh(); }, configurable: true });
    sel.addEventListener('change', refresh);
    new MutationObserver(refresh).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'style', 'hidden', 'selected'] });
    sel.closest('form')?.addEventListener('reset', () => setTimeout(refresh));
    refresh();

    const choose = (opt) => {
        if (!opt || opt.disabled) return;
        const changed = sel.value !== opt.value;
        desc.set.call(sel, opt.value);
        refresh();
        close();
        btn.focus();
        if (changed) { sel.dispatchEvent(new Event('input', { bubbles: true })); sel.dispatchEvent(new Event('change', { bubbles: true })); }
    };

    const open = () => {
        if (openState?.sel === sel) { close(); return; }
        close();
        const pop = document.createElement('div');
        pop.className = 'ns-pop';
        pop.setAttribute('role', 'listbox');
        const opts = [...sel.options];
        const search = opts.length > 10;
        pop.innerHTML = (search ? '<div class="ns-search"><input type="text" placeholder="Tìm…" aria-label="Tìm"></div>' : '') + '<div class="ns-list"></div>';
        const list = pop.querySelector('.ns-list');
        let active = Math.max(0, sel.selectedIndex);
        const render = (q = '') => {
            const qq = q.trim().toLowerCase();
            let html = '', group = null;
            opts.forEach((o, i) => {
                if (qq && !o.text.toLowerCase().includes(qq)) return;
                const g = o.parentElement.tagName === 'OPTGROUP' ? o.parentElement.label : null;
                if (g && g !== group) { html += `<div class="ns-group">${esc(g)}</div>`; }
                group = g;
                html += `<div class="ns-opt${i === sel.selectedIndex ? ' ns-sel' : ''}${o.disabled ? ' ns-dis' : ''}${i === active ? ' ns-act' : ''}" role="option" data-i="${i}" aria-selected="${i === sel.selectedIndex}">${CHECK}<span>${esc(o.text)}</span></div>`;
            });
            list.innerHTML = html || '<div class="ns-empty">Không có lựa chọn phù hợp</div>';
        };
        render();
        document.body.appendChild(pop);
        const reposition = () => {
            const r = btn.getBoundingClientRect();
            const below = innerHeight - r.bottom, h = Math.min(pop.scrollHeight, 320);
            pop.style.minWidth = r.width + 'px';
            pop.style.left = Math.min(r.left, innerWidth - pop.offsetWidth - 8) + 'px';
            pop.style.top = (below < h + 12 && r.top > below ? r.top - h - 6 : r.bottom + 6) + 'px';
        };
        reposition();
        openState = { sel, btn, pop, reposition };
        btn.setAttribute('aria-expanded', 'true');
        btn.classList.add('ns-open');
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);
        list.querySelector('.ns-sel')?.scrollIntoView({ block: 'nearest' });
        pop.addEventListener('mousedown', (e) => e.preventDefault());
        pop.addEventListener('click', (e) => { const el = e.target.closest('.ns-opt'); if (el) choose(opts[+el.dataset.i]); });
        pop.addEventListener('mousemove', (e) => { const el = e.target.closest('.ns-opt'); if (el && +el.dataset.i !== active) { active = +el.dataset.i; list.querySelectorAll('.ns-act').forEach((x) => x.classList.remove('ns-act')); el.classList.add('ns-act'); } });
        const input = pop.querySelector('.ns-search input');
        if (input) {
            pop.querySelector('.ns-search').addEventListener('mousedown', (e) => e.stopPropagation(), true);
            input.addEventListener('input', () => { render(input.value); const f = list.querySelector('.ns-opt:not(.ns-dis)'); active = f ? +f.dataset.i : -1; f?.classList.add('ns-act'); });
            input.addEventListener('keydown', key);
            setTimeout(() => input.focus());
        }
        openState.move = (d) => {
            const els = [...list.querySelectorAll('.ns-opt:not(.ns-dis)')];
            if (!els.length) return;
            let k = els.findIndex((x) => +x.dataset.i === active);
            k = k < 0 ? 0 : Math.max(0, Math.min(els.length - 1, k + d));
            list.querySelectorAll('.ns-act').forEach((x) => x.classList.remove('ns-act'));
            els[k].classList.add('ns-act'); els[k].scrollIntoView({ block: 'nearest' }); active = +els[k].dataset.i;
        };
        openState.pick = () => choose(opts[active]);
    };

    let typed = '', typedAt = 0;
    function key(e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!openState || openState.sel !== sel) { open(); return; }
            openState.move(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'Enter' || (e.key === ' ' && e.target === btn)) {
            e.preventDefault();
            openState?.sel === sel ? openState.pick() : open();
        } else if (e.key === 'Escape' && openState) { e.preventDefault(); close(); btn.focus(); }
        else if (e.key === 'Tab') close();
        else if (e.target === btn && e.key.length === 1) { // gõ chữ để nhảy tới lựa chọn
            typed = (Date.now() - typedAt > 700 ? '' : typed) + e.key.toLowerCase(); typedAt = Date.now();
            const o = [...sel.options].find((x) => !x.disabled && x.text.toLowerCase().startsWith(typed));
            if (o) { if (openState?.sel === sel) { close(); } choose(o); }
        }
    }
    btn.addEventListener('click', open);
    btn.addEventListener('keydown', key);
}

function scan(root = document) {
    root.querySelectorAll?.('select').forEach(enhance);
}

document.addEventListener('mousedown', (e) => { if (openState && !openState.pop.contains(e.target) && !openState.btn.contains(e.target)) close(); });
const start = () => {
    scan();
    new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) { n.tagName === 'SELECT' ? enhance(n) : scan(n); } })))
        .observe(document.body, { childList: true, subtree: true });
};
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
