import Alpine from 'alpinejs';

/* ⌘K tìm nhanh: hành động nhanh, bản ghi xem gần đây, màn hình (tìm không dấu, tô sáng chữ khớp, mục mở gần đây — localStorage, chỉ là tiện ích theo trình duyệt) */
const fold = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd');
const esc = (t) => t.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const RECORD_ICON = '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/></svg>';

Alpine.data('pCmd', (items = [], actions = [], portal = '') => ({
    q: '', i: 0, items, actions, recent: [], records: [],
    open() {
        this.q = ''; this.i = 0;
        try { this.recent = JSON.parse(localStorage.getItem('cmd-recent') || '[]'); } catch (e) { this.recent = []; }
        try { this.records = JSON.parse(localStorage.getItem('cmd-records:' + portal) || '[]').filter((x) => x && x.href && x.label).map((x) => ({ ...x, icon: RECORD_ICON })); } catch (e) { this.records = []; }
        this.$nextTick(() => this.$refs.cq.focus());
    },
    get list() {
        const s = fold(this.q.trim());
        const acts = this.actions.map((x) => ({ ...x, sec: 'Hành động nhanh' }));
        const recs = this.records.map((x) => ({ ...x, sec: 'Bản ghi xem gần đây' }));
        if (! s) {
            const recent = this.recent.map((h) => this.items.find((x) => x.href === h)).filter(Boolean).map((x) => ({ ...x, sec: 'Mở gần đây' }));
            return [...acts, ...recs, ...recent, ...this.items.filter((x) => ! this.recent.includes(x.href)).map((x) => ({ ...x, sec: 'Tất cả màn hình' }))];
        }
        const rank = (x) => { const at = fold(x.label).indexOf(s); return at < 0 ? 999 : at; };
        const hit = (x) => fold(x.label + ' ' + x.group).includes(s);
        return [...acts.filter(hit), ...recs.filter(hit),
            ...this.items.filter(hit).sort((a, b) => rank(a) - rank(b)).slice(0, 30).map((x) => ({ ...x, sec: 'Màn hình' }))];
    },
    mark(label) {
        const s = fold(this.q.trim()); if (! s) return esc(label);
        const chars = Array.from(label); const f = chars.map((c) => fold(c)).join(''); const at = f.indexOf(s);
        if (at < 0 || f.length !== chars.length) return esc(label);
        return esc(chars.slice(0, at).join('')) + '<mark class="bg-accent/30 text-inherit rounded-sm">' + esc(chars.slice(at, at + s.length).join('')) + '</mark>' + esc(chars.slice(at + s.length).join(''));
    },
    go(x) {
        if (! x) return;
        if (x.js === 'theme') { window.pTheme?.toggle(); this.cmd = false; return; }
        if (x.sec !== 'Hành động nhanh' && x.sec !== 'Bản ghi xem gần đây') {
            try { localStorage.setItem('cmd-recent', JSON.stringify([x.href, ...this.recent.filter((h) => h !== x.href)].slice(0, 5))); } catch (e) { /* bỏ qua khi trình duyệt chặn lưu */ }
        }
        location.href = x.href;
    },
    nav(d) {
        this.i = Math.min(Math.max(this.i + d, 0), this.list.length - 1);
        this.$nextTick(() => this.$refs.cl.querySelector(`[data-k="${this.i}"]`)?.scrollIntoView({ block: 'nearest' }));
    },
}));
