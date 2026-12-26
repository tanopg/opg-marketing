/**
 * Công cụ bảng tự gắn cho mọi bảng danh sách của portal: bấm tiêu đề để sắp xếp, phễu lọc theo giá trị cột,
 * kéo mép tiêu đề để giãn cột (nhớ theo màn), nhấp đúp để trả độ rộng mặc định.
 * Bảng đã có tableTools (sắp xếp / lọc phía server) thì bỏ qua. Tắt cho 1 bảng: <table data-tools="off">.
 * Bảng nhập liệu (ô input / select trong thân bảng) cũng bỏ qua. Sắp xếp / lọc ở đây áp trên các dòng đang hiện của trang.
 */
(() => {
    const store = (k, v) => { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || '{}'); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return {}; } };
    const text = (td) => (td ? td.innerText.replace(/\s+/g, ' ').trim() : '');

    /** "1.234.567 ₫", "$1.25", "12,5%", "14:54 14/12/2026", "14/12" → số để so sánh; không phải số → null */
    const parse = (s) => {
        if (!s || s === '—' || s === '-') return null;
        let m = s.match(/^(?:(\d{1,2}):(\d{2})\s+)?(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?(?:\s+(\d{1,2}):(\d{2}))?$/);
        if (m) { const y = m[5] ? (m[5].length === 2 ? 2000 + +m[5] : +m[5]) : new Date().getFullYear(); const h = m[1] ?? m[6] ?? 0, mi = m[2] ?? m[7] ?? 0;
            return new Date(y, +m[4] - 1, +m[3], +h, +mi).getTime(); }
        m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
        if (m) return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0)).getTime();
        const n = s.replace(/[₫đ$%x×\s]|VND|USD/gi, '');
        if (!/^[-+]?[\d.,]+$/.test(n) || !/\d/.test(n)) return null;
        let v = n;
        const dots = (v.match(/\./g) || []).length, commas = (v.match(/,/g) || []).length;
        if (dots && commas) v = v.lastIndexOf(',') > v.lastIndexOf('.') ? v.replace(/\./g, '').replace(',', '.') : v.replace(/,/g, '');
        else if (dots) v = dots > 1 || /\.\d{3}$/.test(v) && !s.includes('$') ? v.replace(/\./g, '') : v;
        else if (commas) v = commas > 1 || /,\d{3}$/.test(v) ? v.replace(/,/g, '') : v.replace(',', '.');
        const f = parseFloat(v);
        return Number.isFinite(f) ? f : null;
    };

    let pop = null;
    const closePop = () => { pop?.remove(); pop = null; };
    document.addEventListener('click', (e) => { if (pop && !pop.contains(e.target) && !e.target.closest('[data-at-filter]')) closePop(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePop(); });

    const enhance = (table, ti) => {
        if (table.dataset.tools === 'off' || table.dataset.atDone || table.closest('[x-data*="tableTools"]')) return;
        const head = table.tHead?.rows[table.tHead.rows.length - 1], body = table.tBodies[0];
        if (!head || !body || table.tHead.rows.length > 1) return;
        if (body.querySelector('input:not([type=checkbox]):not([type=hidden]), select, textarea, template')) return; // bảng nhập liệu / bảng Alpine x-for
        const allRows = [...body.rows].filter((r) => !(r.cells.length === 1 && r.cells[0].colSpan > 1));
        if (allRows.length < 2) return;
        table.dataset.atDone = '1';

        const key = 'opg-auto-table:' + location.pathname + '#' + ti;
        const state = Object.assign({ widths: {} }, store(key));
        const filters = {}; // cột → Set giá trị được giữ
        let sort = null; // { i, dir }
        const original = [...allRows];

        const bar = document.createElement('div');
        bar.className = 'hidden px-3 py-1.5 text-xs text-muted bg-amber-50 border-b border-amber-100 flex items-center gap-2';
        (table.closest('.overflow-x-auto') || table).before(bar);

        const refresh = () => {
            let shown = 0;
            original.forEach((r) => {
                const ok = Object.entries(filters).every(([i, set]) => set.has(text(r.cells[i])));
                r.style.display = ok ? '' : 'none'; if (ok) shown++;
            });
            const active = Object.keys(filters).length;
            bar.classList.toggle('hidden', !active);
            bar.innerHTML = active ? `<span>Đang lọc trên trang này: <b class="text-ink">${shown}</b> / ${original.length} dòng</span><button type="button" class="text-brand hover:underline">Bỏ lọc</button>` : '';
            bar.querySelector('button')?.addEventListener('click', () => { Object.keys(filters).forEach((k) => delete filters[k]); paint(); refresh(); });
        };

        const ths = [...head.cells];
        const paint = () => ths.forEach((th, i) => {
            const ar = th.querySelector('[data-at-arrow]'); if (ar) ar.innerHTML = arrow(sort?.i === i ? sort.dir : null);
            th.querySelector('[data-at-filter]')?.classList.toggle('at-on', !!filters[i]);
        });
        const arrow = (dir) => `<svg class="w-3 h-3 ${dir ? '' : 'opacity-40'}" viewBox="0 0 12 12" fill="currentColor"><path d="M6 1.5 9 5H3z" opacity="${dir === 'asc' ? 1 : .35}"/><path d="M6 10.5 3 7h6z" opacity="${dir === 'desc' ? 1 : .35}"/></svg>`;

        const doSort = (i) => {
            sort = !sort || sort.i !== i ? { i, dir: 'asc' } : sort.dir === 'asc' ? { i, dir: 'desc' } : null;
            const rows = sort ? [...original].sort((a, b) => {
                const ta = text(a.cells[i]), tb = text(b.cells[i]), na = parse(ta), nb = parse(tb);
                const c = na !== null && nb !== null ? na - nb : na !== null ? -1 : nb !== null ? 1 : ta.localeCompare(tb, 'vi', { numeric: true, sensitivity: 'base' });
                return sort.dir === 'asc' ? c : -c;
            }) : original;
            rows.forEach((r) => body.appendChild(r));
            [...body.rows].filter((r) => !original.includes(r)).forEach((r) => body.appendChild(r));
            paint();
        };

        const openFilter = (i, btn) => {
            closePop();
            const counts = new Map();
            original.forEach((r) => { const t = text(r.cells[i]); counts.set(t, (counts.get(t) || 0) + 1); });
            const vals = [...counts.entries()].sort((a, b) => { const na = parse(a[0]), nb = parse(b[0]); return na !== null && nb !== null ? na - nb : a[0].localeCompare(b[0], 'vi', { numeric: true }); });
            const sel = new Set(filters[i] || vals.map((v) => v[0]));
            pop = document.createElement('div');
            const r = btn.getBoundingClientRect();
            pop.className = 'fixed z-50 w-72 bg-white rounded-lg shadow-flyout border border-line p-2.5 text-[13px] font-normal text-left normal-case';
            pop.style.top = Math.min(r.bottom + 6, innerHeight - 380) + 'px'; pop.style.left = Math.max(8, Math.min(r.left - 8, innerWidth - 300)) + 'px';
            pop.innerHTML = `<input placeholder="Tìm giá trị…" class="p-input h-8 text-[13px]"><div class="flex items-center justify-between mt-2 mb-1"><button type="button" data-all class="text-brand hover:underline">Chọn / bỏ chọn tất cả</button><span class="text-muted">trang này</span></div><div data-list class="max-h-64 overflow-y-auto -mx-1"></div><div class="flex items-center gap-2 mt-2 pt-2 border-t border-line"><button type="button" data-ok class="p-btn-primary p-btn-sm">Lọc</button><button type="button" data-x class="p-btn-default p-btn-sm">Huỷ</button><button type="button" data-clear class="ml-auto text-muted hover:text-danger">Bỏ lọc cột</button></div>`;
            const list = pop.querySelector('[data-list]'), term = pop.querySelector('input');
            const draw = () => {
                const q = term.value.toLowerCase();
                list.innerHTML = '';
                vals.filter(([v]) => !q || v.toLowerCase().includes(q)).forEach(([v, n]) => {
                    const l = document.createElement('label');
                    l.className = 'flex items-center gap-2 px-1 h-7 rounded hover:bg-[#F4F4F5] cursor-pointer';
                    l.innerHTML = `<input type="checkbox" class="accent-[#2563EB]"><span class="flex-1 truncate"></span><span class="text-muted tabular-nums">${n}</span>`;
                    const cb = l.querySelector('input'); cb.checked = sel.has(v); cb.onchange = () => (cb.checked ? sel.add(v) : sel.delete(v));
                    l.querySelector('span').textContent = v || '(trống)'; l.querySelector('span').title = v;
                    list.appendChild(l);
                });
            };
            term.oninput = draw; draw();
            pop.querySelector('[data-all]').onclick = () => { const q = term.value.toLowerCase(); const vis = vals.map((v) => v[0]).filter((v) => !q || v.toLowerCase().includes(q)); const all = vis.every((v) => sel.has(v)); vis.forEach((v) => (all ? sel.delete(v) : sel.add(v))); draw(); };
            pop.querySelector('[data-ok]').onclick = () => { if (sel.size === vals.length) delete filters[i]; else filters[i] = new Set(sel); closePop(); paint(); refresh(); };
            pop.querySelector('[data-x]').onclick = closePop;
            pop.querySelector('[data-clear]').onclick = () => { delete filters[i]; closePop(); paint(); refresh(); };
            document.body.appendChild(pop); term.focus();
        };

        ths.forEach((th, i) => {
            if (th.colSpan > 1) return;
            th.style.position = 'relative';
            const label = text(th);
            const w = state.widths[i]; if (w) { th.style.width = w + 'px'; th.style.minWidth = w + 'px'; }
            const interactive = th.querySelector('a, button, input, select');
            const serverBar = !!document.querySelector('[data-sb]'); // trang có thanh tìm kiếm kiểu Odoo (lọc toàn bộ dữ liệu) → bỏ phễu lọc "trang này", chỉ giữ sắp xếp + giãn cột
            if (label && !interactive) {
                const wrap = document.createElement('span');
                wrap.className = 'inline-flex items-center gap-1 group/at';
                const sortBtn = document.createElement('button');
                sortBtn.type = 'button'; sortBtn.className = 'inline-flex items-center gap-1 hover:text-ink'; sortBtn.title = 'Sắp xếp (các dòng trang này)';
                while (th.firstChild) sortBtn.appendChild(th.firstChild);
                sortBtn.insertAdjacentHTML('beforeend', '<span data-at-arrow></span>');
                sortBtn.onclick = () => doSort(i);
                const fb = document.createElement('button');
                fb.type = 'button'; fb.dataset.atFilter = ''; fb.title = 'Lọc theo cột (trang này)';
                fb.className = 'w-5 h-5 grid place-items-center rounded hover:bg-black/5 opacity-40 hover:opacity-90';
                fb.innerHTML = '<svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z" stroke-linejoin="round"/></svg>';
                fb.onclick = (e) => { e.stopPropagation(); openFilter(i, fb); };
                wrap.append(sortBtn); if (!serverBar) wrap.append(fb); th.appendChild(wrap);
            }
            const h = document.createElement('span');
            h.className = 'p-col-resize'; h.title = 'Kéo để giãn cột, nhấp đúp để trả mặc định';
            h.addEventListener('mousedown', (e) => {
                e.preventDefault(); e.stopPropagation();
                const x0 = e.clientX, w0 = th.offsetWidth; h.classList.add('is-active'); document.body.classList.add('is-col-resizing');
                const mv = (ev) => { const nw = Math.max(50, Math.round(w0 + ev.clientX - x0)); th.style.width = th.style.minWidth = nw + 'px'; state.widths[i] = nw; };
                const up = () => { h.classList.remove('is-active'); document.body.classList.remove('is-col-resizing'); document.removeEventListener('mousemove', mv); document.removeEventListener('mouseup', up); store(key, state); };
                document.addEventListener('mousemove', mv); document.addEventListener('mouseup', up);
            });
            h.addEventListener('dblclick', (e) => { e.stopPropagation(); delete state.widths[i]; th.style.width = th.style.minWidth = ''; store(key, state); });
            th.appendChild(h);
        });
        paint();
        document.getElementById('at-style') || document.head.appendChild(Object.assign(document.createElement('style'), { id: 'at-style', textContent: '[data-at-filter].at-on{opacity:1!important;color:#2563EB;background:rgba(37,99,235,.1)}' }));
    };

    const run = () => document.querySelectorAll('main table, .p-card table, table.p-table').forEach((t) => enhance(t, [...document.querySelectorAll('table')].indexOf(t)));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(run, 0)); else setTimeout(run, 0);
    window.tableAuto = run; // bảng vẽ thêm bằng JS gọi lại được

    // ô lọc dạng <form method=get> của trang danh sách (cùng đường dẫn) giữ số dòng mỗi trang đang chọn
    document.addEventListener('submit', (e) => {
        const f = e.target, per = new URLSearchParams(location.search).get('per_page');
        if (!per || !(f instanceof HTMLFormElement) || (f.getAttribute('method') || 'get').toLowerCase() !== 'get' || f.elements.namedItem('per_page')) return;
        if (new window.URL(f.action || location.href, location.href).pathname !== location.pathname) return;
        f.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'per_page', value: per }));
    }, true);
})();
