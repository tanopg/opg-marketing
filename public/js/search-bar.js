/**
 * Thanh tìm kiếm kiểu Odoo : ô dài có chip, gợi ý "Tìm <trường> cho: …", bảng Bộ lọc / Nhóm theo / Yêu thích,
 * hộp dựng bộ lọc tuỳ chỉnh (AND / OR + nhóm con), vẽ hàng nhóm trên bảng. Mọi trạng thái nằm trên URL (server lọc toàn bộ dữ liệu).
 * Cấu hình do server dựng (App\Portal\SearchTools::searchBar / SearchBar::simple). Dùng: x-data="searchBar(cfg)" (partial portal.partials.search-bar).
 * File tĩnh, nạp trước Alpine (không defer) để Alpine.data có sẵn hàm.
 */
(() => {
    let uid = 0;
    const norm = (k) => k.replace(/\[\d+\]/g, '[]');
    /** URL hiện tại với khoá mảng chuẩn hoá (s[x][0] → s[x][]) để thêm / bỏ giá trị */
    const curEntries = () => [...new URLSearchParams(location.search).entries()].map(([k, v]) => [norm(k), v]);
    const go = (entries) => {
        const sp = new URLSearchParams();
        entries.filter(([k]) => k !== 'page' && k !== 'nf').forEach(([k, v]) => sp.append(k, v));
        const q = sp.toString();
        location.href = location.pathname + (q ? '?' + q : '');
    };
    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const NOVAL = ['empty', 'not_empty', 'today', 'this_month'];

    window.searchBar = (cfg) => ({
        cfg, text: '', open: false, idx: 0, focus: false, panel: false,
        fav: { name: '', is_default: false, is_shared: false, saving: false, open: false, err: '' },
        favorites: cfg.favorites || [],
        dates: Object.fromEntries((cfg.filters || []).map((g, i) => [i, { from: g.from || '', to: g.to || '' }])),
        b: { open: false, edit: null, tree: null },
        moreGroup: '',

        init() {
            if (cfg.defaultQuery && !location.search) { location.replace(location.pathname + '?' + cfg.defaultQuery); return; }
            (cfg.filters || []).forEach((g, i) => { if (g.date) this.dates[i] = { from: g.from || '', to: g.to || '' }; });
            if (Array.isArray(cfg.groups)) this.$nextTick(() => this.renderGroups());
        },

        // ---------- gợi ý khi gõ ----------
        get searchFields() { return (cfg.fields || []).filter((f) => f.search); },
        get sugg() {
            const t = this.text.trim();
            if (!t) return [];
            const out = [];
            const low = t.toLowerCase();
            if (this.searchFields.length > 1) out.push({ label: 'Tất cả', t, act: () => this.addS('__all', t) });
            this.searchFields.forEach((f) => {
                if (f.type === 'select') {
                    const hits = Object.entries(f.options || {}).filter(([, l]) => String(l).toLowerCase().includes(low));
                    if (!hits.length) return;
                    out.push({ label: f.label, t, act: () => this.addS(f.key, t) });
                    hits.slice(0, 6).forEach(([v, l]) => out.push({ sub: true, label: l, act: () => this.toggleCf(f.key, v, true) }));
                } else {
                    out.push({ label: f.label, t, act: () => this.addS(f.key, t) });
                }
            });
            (cfg.params || []).filter((p) => p.type === 'text' && p.suggest).forEach((p) => out.push({ label: p.label, t, act: () => this.setParam(p.key, t) }));
            (cfg.params || []).filter((p) => p.type === 'select' && p.panel !== false).forEach((p) => {
                Object.entries(p.options || {}).filter(([, l]) => String(l).toLowerCase().includes(low)).slice(0, 4)
                    .forEach(([v, l]) => out.push({ label: p.label, val: l, act: () => this.setParam(p.key, v) }));
            });
            if (!out.length && (cfg.params || []).some((p) => p.type === 'text')) {
                const p = cfg.params.find((x) => x.type === 'text');
                out.push({ label: p.label, t, act: () => this.setParam(p.key, t) });
            }
            return out;
        },
        move(d) { const n = this.sugg.length; if (!n) return; this.open = true; this.idx = (this.idx + d + n) % n; },
        choose(i = null) {
            const s = this.sugg[i ?? this.idx];
            if (s) s.act();
        },
        backspace(e) {
            if (this.text !== '' || !cfg.chips.length) return;
            e.preventDefault();
            location.href = cfg.chips[cfg.chips.length - 1].remove;
        },

        // ---------- thay URL ----------
        addS(key, t) {
            const name = `s[${key}][]`, e = curEntries();
            if (!e.some(([k, v]) => k === name && v === t)) e.push([name, t]);
            go(e);
        },
        toggleCf(key, v, onlyAdd = false) {
            const name = `cf[${key}][]`, e = curEntries();
            const has = e.some(([k, x]) => k === name && x === String(v));
            if (has && onlyAdd) return go(e);
            go(has ? e.filter(([k, x]) => !(k === name && x === String(v))) : [...e, [name, String(v)]]);
        },
        toggleFl(key) {
            const e = curEntries();
            const has = e.some(([k, x]) => k === 'fl[]' && x === key);
            go(has ? e.filter(([k, x]) => !(k === 'fl[]' && x === key)) : [...e, ['fl[]', key]]);
        },
        setParam(key, v) {
            const e = curEntries().filter(([k]) => k !== key);
            if (v !== null && v !== '') e.push([key, v]);
            go(e);
        },
        toggleParam(key, v) { go(curEntries().some(([k, x]) => k === key && x === v) ? curEntries().filter(([k]) => k !== key) : [...curEntries().filter(([k]) => k !== key), [key, v]]); },
        pick(item) {
            if (item.kind === 'cf') this.toggleCf(item.key, item.v);
            else if (item.kind === 'fl') this.toggleFl(item.key);
            else if (item.kind === 'param') this.toggleParam(item.key, item.v);
        },
        datePreset(g, p) {
            if (g.kind === 'param') {
                const t = new Date(), ymd = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                const add = (n) => { const x = new Date(t); x.setDate(x.getDate() + n); return x; };
                const r = { today: [t, t], yesterday: [add(-1), add(-1)], '7d': [add(-6), t], '30d': [add(-29), t], week: [add(-((t.getDay() + 6) % 7)), t],
                    month: [new Date(t.getFullYear(), t.getMonth(), 1), t], lastmonth: [new Date(t.getFullYear(), t.getMonth() - 1, 1), new Date(t.getFullYear(), t.getMonth(), 0)],
                    year: [new Date(t.getFullYear(), 0, 1), t] }[p];
                return go([...curEntries().filter(([k]) => !g.keys.includes(k)), [g.keys[0], ymd(r[0])], [g.keys[1], ymd(r[1])]]);
            }
            const name = `cf[${g.key}][]`;
            const e = curEntries().filter(([k]) => k !== name);
            if (g.preset !== p) e.push([name, 'preset:' + p]);
            go(e);
        },
        dateRange(g, i) {
            const d = this.dates[i] || {};
            if (g.kind === 'param') return go([...curEntries().filter(([k]) => !g.keys.includes(k)), ...(d.from ? [[g.keys[0], d.from]] : []), ...(d.to ? [[g.keys[1], d.to]] : [])]);
            const name = `cf[${g.key}][]`;
            go([...curEntries().filter(([k]) => k !== name), ...(d.from ? [[name, 'from:' + d.from]] : []), ...(d.to ? [[name, 'to:' + d.to]] : [])]);
        },
        groupBy(key) {
            const e = curEntries().filter(([k]) => k !== 'gb');
            if (cfg.gb !== key && key) e.push(['gb', key]);
            go(e);
        },

        // ---------- yêu thích ----------
        get currentQuery() {
            const sp = new URLSearchParams();
            curEntries().filter(([k]) => k !== 'page' && k !== 'nf').forEach(([k, v]) => sp.append(k, v));
            return sp.toString();
        },
        isCurrentFav(f) { return f.query === this.currentQuery; },
        loadFav(f) { location.href = location.pathname + '?' + (f.query || 'nf=1'); },
        async saveFav() {
            if (!this.fav.name.trim()) { this.fav.err = 'Nhập tên'; return; }
            this.fav.saving = true; this.fav.err = '';
            try {
                const r = await fetch(cfg.favUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content },
                    body: JSON.stringify({ list_key: cfg.key, name: this.fav.name.trim(), query: this.currentQuery, is_default: this.fav.is_default, is_shared: this.fav.is_shared }) });
                if (!r.ok) throw new Error();
                this.favorites = await r.json();
                this.fav = { name: '', is_default: false, is_shared: false, saving: false, open: false, err: '' };
                window.dispatchEvent(new CustomEvent('toast', { detail: 'Đã lưu tìm kiếm' }));
            } catch (e) { this.fav.err = 'Không lưu được'; }
            this.fav.saving = false;
        },
        async delFav(f) {
            if (!confirm('Xoá tìm kiếm đã lưu "' + f.name + '"?')) return;
            const r = await fetch(cfg.favUrl + '/' + f.id, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } });
            if (r.ok) this.favorites = await r.json();
        },

        // ---------- hộp dựng bộ lọc tuỳ chỉnh ----------
        get advFields() { return cfg.fields || []; },
        field(k) { return this.advFields.find((f) => f.key === k) || this.advFields[0]; },
        opsOf(r) { return Object.entries((cfg.ops || {})[this.field(r.f)?.type] || {}); },
        newRule(f = null) {
            const fd = f ? this.field(f) : (this.advFields.find((x) => !x.optional) || this.advFields[0]);
            return { _id: ++uid, f: fd.key, o: Object.keys(cfg.ops[fd.type])[0], v: fd.type === 'select' ? [] : '', v2: '' };
        },
        newGroup() { return { _id: ++uid, op: 'or', rules: [this.newRule(), this.newRule()] }; },
        withIds(n) { return n.rules ? { _id: ++uid, op: n.op || 'and', rules: n.rules.map((x) => this.withIds(x)) } : { _id: ++uid, f: n.f, o: n.o, v: n.v ?? '', v2: n.v2 ?? '' }; },
        openBuilder(edit = null) {
            this.panel = false;
            const src = edit !== null ? (cfg.adv || [])[edit] : null;
            this.b = { open: true, edit, tree: src && src.rules ? this.withIds(src) : { _id: ++uid, op: 'and', rules: [this.newRule()] } };
        },
        changeField(r) {
            const fd = this.field(r.f);
            r.o = Object.keys(cfg.ops[fd.type])[0];
            r.v = fd.type === 'select' ? [] : (fd.type === 'bool' ? '1' : ''); r.v2 = '';
        },
        changeOp(r) {
            const fd = this.field(r.f);
            if (fd.type === 'select' || fd.type === 'bool') r.v = ['in', 'not_in'].includes(r.o) ? (Array.isArray(r.v) ? r.v : (r.v ? [r.v] : [])) : (Array.isArray(r.v) ? (r.v[0] ?? '') : r.v);
        },
        needs(r) { return !NOVAL.includes(r.o); },
        kindOf(r) {
            const t = this.field(r.f)?.type;
            if (!this.needs(r)) return 'none';
            if (t === 'select' || t === 'bool') return ['in', 'not_in'].includes(r.o) ? 'multi' : 'one';
            if (t === 'date' || t === 'datetime') return r.o === 'last_n' ? 'num' : (r.o === 'between' ? 'date2' : 'date');
            if (t === 'number' || t === 'money' || t === 'percent') return r.o === 'between' ? 'num2' : 'num';
            return 'text';
        },
        toggleIn(r, v) { const a = Array.isArray(r.v) ? r.v : []; r.v = a.includes(v) ? a.filter((x) => x !== v) : [...a, v]; },
        clean(n) {
            if (n.rules) { const rules = n.rules.map((x) => this.clean(x)).filter(Boolean); return rules.length ? { op: n.op, rules } : null; }
            const k = this.kindOf(n);
            if (k !== 'none' && (n.v === '' || n.v === null || (Array.isArray(n.v) && !n.v.length))) return null;
            if ((k === 'num2' || k === 'date2') && n.v2 === '') return null;
            const out = { f: n.f, o: n.o };
            if (k !== 'none') out.v = n.v;
            if (k === 'num2' || k === 'date2') out.v2 = n.v2;
            return out;
        },
        applyBuilder() {
            const tree = this.clean(this.b.tree);
            const e = curEntries();
            const advs = e.filter(([k]) => k === 'adv[]').map(([, v]) => v);
            if (this.b.edit !== null) { if (tree) advs[this.b.edit] = JSON.stringify(tree); else advs.splice(this.b.edit, 1); }
            else if (tree) advs.push(JSON.stringify(tree));
            else { this.b.open = false; return; }
            go([...e.filter(([k]) => k !== 'adv[]'), ...advs.filter(Boolean).map((v) => ['adv[]', v])]);
        },

        // ---------- Nhóm theo: vẽ hàng nhóm lên bảng ----------
        scope() { return this.$el.closest('[data-sb-scope], .p-card, .p-section') || this.$el.parentElement; },
        renderGroups() {
            const scope = this.scope();
            let table = scope.querySelector('table');
            const groups = cfg.groups;
            if (!table) {
                table = document.createElement('table');
                table.className = 'p-table';
                table.innerHTML = '<thead><tr><th data-col="__g">Nhóm</th></tr></thead><tbody></tbody>';
                this.$el.after(table);
            }
            const tbody = table.tBodies[0] || table.appendChild(document.createElement('tbody'));
            [...tbody.rows].forEach((tr) => { tr.style.display = 'none'; tr.dataset.sbOrig = '1'; });
            scope.querySelectorAll('[data-sb-pager]').forEach((el) => { el.style.display = 'none'; });
            const ths = [...table.tHead.rows[table.tHead.rows.length - 1].cells];
            const labelAt = Math.max(0, ths.findIndex((th) => !th.hasAttribute('data-fixed') || th.dataset.col));
            if (!groups.length) {
                const tr = document.createElement('tr');
                tr.innerHTML = `<td colspan="99" class="sb-empty" style="text-align:center;padding:24px">Không có dữ liệu để nhóm</td>`;
                tbody.appendChild(tr);
                return;
            }
            groups.forEach((g, gi) => {
                const tr = document.createElement('tr');
                tr.className = 'sb-grow';
                tr.dataset.sbG = gi;
                ths.forEach((th, i) => {
                    const td = document.createElement('td');
                    if (th.classList.contains('is-col-hidden')) td.classList.add('is-col-hidden');
                    if (i === labelAt) td.innerHTML = `<span class="sb-glab"><span class="sb-caret">▸</span><span>${esc(g.label)}</span><span class="sb-gn">(${g.n.toLocaleString('vi-VN')})</span></span>`;
                    else if (th.dataset.col && g.sums && g.sums[th.dataset.col] !== undefined) { td.textContent = g.sums[th.dataset.col]; td.style.textAlign = 'right'; }
                    tr.appendChild(td);
                });
                tr.addEventListener('click', () => this.toggleGroup(table, tr, g, gi));
                tbody.appendChild(tr);
            });
        },
        groupUrl(g, perPage) {
            const e = curEntries().filter(([k]) => k !== 'gb' && k !== 'per_page' && k !== `gx[${cfg.gb}]`);
            e.push([`gx[${cfg.gb}]`, g.v]);
            if (perPage) e.push(['per_page', String(perPage)]);
            const sp = new URLSearchParams(); e.forEach(([k, v]) => sp.append(k, v));
            return location.pathname + '?' + sp.toString();
        },
        async toggleGroup(table, tr, g, gi) {
            const rows = () => [...table.querySelectorAll(`tr[data-sb-in="${gi}"]`)];
            if (tr.classList.contains('is-open')) { tr.classList.remove('is-open'); rows().forEach((r) => { r.style.display = 'none'; }); return; }
            tr.classList.add('is-open');
            if (tr.dataset.loaded) { rows().forEach((r) => { r.style.display = ''; }); return; }
            tr.dataset.loaded = '1';
            const load = document.createElement('tr');
            load.className = 'sb-gload'; load.dataset.sbIn = gi;
            load.innerHTML = '<td colspan="99">Đang tải…</td>';
            tr.after(load);
            try {
                const html = await (await fetch(this.groupUrl(g, 80), { headers: { Accept: 'text/html' } })).text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const root = doc.querySelector(`[data-sb="${CSS.escape(cfg.key)}"]`);
                const sc = root && (root.closest('[data-sb-scope], .p-card, .p-section') || root.parentElement);
                const src = sc && sc.querySelector('table');
                const got = src ? [...(src.tBodies[0]?.rows || [])].filter((r) => !r.classList.contains('p-empty-row') && !(r.cells.length === 1 && r.cells[0].colSpan > 1)) : [];
                let after = load;
                got.forEach((r) => { const n = document.importNode(r, true); n.dataset.sbIn = gi; after.after(n); after = n; });
                if (g.n > got.length) {
                    const more = document.createElement('tr');
                    more.className = 'sb-gmore'; more.dataset.sbIn = gi;
                    more.innerHTML = `<td colspan="99"><a class="sb-link" href="${esc(this.groupUrl(g))}">Xem tất cả ${g.n.toLocaleString('vi-VN')} dòng của nhóm →</a></td>`;
                    after.after(more);
                }
                load.remove();
                Object.values(window.__tableState || {}).forEach((s) => { if (s.table === table) s.apply(); });
            } catch (e) { load.innerHTML = '<td colspan="99">Không tải được nhóm này</td>'; }
        },
        expandAll(open) {
            const table = this.scope().querySelector('table');
            if (!table) return;
            [...table.querySelectorAll('tr.sb-grow')].forEach((tr) => { if (tr.classList.contains('is-open') !== open) tr.click(); });
        },
    });
})();
