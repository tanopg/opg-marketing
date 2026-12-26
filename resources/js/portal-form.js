import Alpine from 'alpinejs';

/* Form chung của cổng quản trị (portal/crud/form): theo dõi thay đổi, chặn rời trang, đếm ô bắt buộc, trạng thái đang lưu. */
Alpine.data('pForm', (hasErrors = false) => ({
    dirty: false, submitting: false, filled: 0, total: 0, snap: '',
    init() {
        this.$nextTick(() => setTimeout(() => {
            this.snap = this.serialize(); this.count();
            const first = hasErrors ? this.$root.querySelector('.p-input-err, [data-err] input:not([type=hidden])')
                : this.$root.querySelector('[data-main] :is(input:not([type=hidden]):not([type=checkbox]):not([type=file]), textarea, select):not([disabled]):not([readonly])');
            first?.focus({ preventScroll: ! hasErrors });
        }));
        window.addEventListener('beforeunload', (e) => { if (this.dirty && ! this.submitting) { e.preventDefault(); e.returnValue = ''; } });
    },
    serialize() {
        const fd = new FormData(this.$root); const out = [];
        fd.forEach((v, k) => { if (k !== '_token') out.push(k + '=' + (v instanceof File ? v.name + v.size : v)); });
        return out.join('&');
    },
    changed() { this.$nextTick(() => { this.dirty = this.serialize() !== this.snap; this.count(); }); },
    count() {
        const req = [...this.$root.querySelectorAll('[data-req]')];
        this.total = req.length;
        this.filled = req.filter((w) => [...w.querySelectorAll('[name]')].some((i) => i.type === 'checkbox' ? i.checked : i.type === 'file' ? i.files.length : String(i.value).trim() !== '' && ! i.name.endsWith('[]'))).length;
    },
    submit() { this.submitting = true; },
}));

/* Ô tiền: hiện dấu nghìn khi gõ, gửi số thô qua ô ẩn */
Alpine.data('pMoney', (raw = '') => ({
    raw: String(raw ?? ''),
    get shown() { return this.raw === '' ? '' : Number(this.raw).toLocaleString('vi-VN'); },
    set(e) {
        const digits = e.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
        this.raw = digits; e.target.value = this.shown;
    },
}));

/* Ô chip: gõ + Enter / dấu phẩy, xoá bằng × hoặc Backspace; gửi chuỗi cách dấu phẩy như cũ */
const splitList = (s) => String(s ?? '').split(/[,\n]/).map((x) => x.trim()).filter(Boolean);
Alpine.data('pTags', (initial = []) => ({
    items: Array.isArray(initial) ? initial.map(String).filter(Boolean) : splitList(initial), text: '',
    get joined() { return this.items.join(', '); },
    add(v = this.text) { splitList(v).forEach((x) => { if (! this.items.includes(x)) this.items.push(x); }); this.text = ''; },
    key(e) {
        if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); this.add(); }
        else if (e.key === 'Backspace' && this.text === '' && this.items.length) this.items.pop();
    },
    paste(e) { const t = e.clipboardData.getData('text'); if (/[,\n]/.test(t)) { e.preventDefault(); this.add(this.text + t); } },
    remove(i) { this.items.splice(i, 1); },
}));

/* Bộ ảnh (danh sách URL ảnh): thêm URL, xoá, kéo thả / mũi tên để sắp thứ tự */
Alpine.data('pGallery', (initial = []) => ({
    items: Array.isArray(initial) ? initial.map(String).filter(Boolean) : splitList(initial), text: '', drag: null,
    get joined() { return this.items.join(', '); },
    add() { splitList(this.text.replace(/\s+(?=https?:|\/)/g, ',')).forEach((x) => { if (! this.items.includes(x)) this.items.push(x); }); this.text = ''; },
    remove(i) { this.items.splice(i, 1); },
    move(i, d) { const j = i + d; if (j < 0 || j >= this.items.length) return; const [x] = this.items.splice(i, 1); this.items.splice(j, 0, x); },
    drop(i) { if (this.drag === null || this.drag === i) return; const [x] = this.items.splice(this.drag, 1); this.items.splice(i, 0, x); this.drag = null; },
}));

/* Ảnh đơn: kéo thả / chọn tệp (gửi {name}_file) hoặc dán URL */
Alpine.data('pImage', (url = '') => ({
    url: url ?? '', preview: '', fileName: '', over: false,
    get src() { return this.preview || this.url; },
    pick() { const f = this.$refs.file.files[0]; if (! f) return; this.preview = URL.createObjectURL(f); this.fileName = f.name; },
    drop(e) {
        this.over = false; const f = [...e.dataTransfer.files].find((x) => x.type.startsWith('image/')); if (! f) return;
        const dt = new DataTransfer(); dt.items.add(f); this.$refs.file.files = dt.files; this.pick();
        this.$refs.file.dispatchEvent(new Event('change', { bubbles: true }));
    },
    clear() { this.url = ''; this.preview = ''; this.fileName = ''; this.$refs.file.value = ''; this.$refs.file.dispatchEvent(new Event('change', { bubbles: true })); },
}));

/* Tệp đính kèm nhiều tệp: kéo thả, liệt kê tệp đã chọn */
Alpine.data('pFiles', () => ({
    names: [], over: false,
    sync() { this.names = [...this.$refs.file.files].map((f) => `${f.name} (${Math.max(1, Math.round(f.size / 1024))} KB)`); },
    drop(e) { this.over = false; const dt = new DataTransfer(); [...e.dataTransfer.files].forEach((f) => dt.items.add(f)); this.$refs.file.files = dt.files; this.sync(); this.$refs.file.dispatchEvent(new Event('change', { bubbles: true })); },
}));

/* Ô chọn có tìm kiếm (> 8 lựa chọn), giữ ô ẩn mang giá trị thật */
const fold = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd');
Alpine.data('pCombo', (value = '', options = [], required = false) => ({
    value: value === null ? '' : String(value), options, required, open: false, q: '', i: 0,
    get label() { const o = this.options.find((x) => String(x[0]) === this.value); return o ? o[1] : ''; },
    get list() { const s = fold(this.q); return this.options.filter((x) => ! s || fold(x[1]).includes(s)).slice(0, 200); },
    toggle() { this.open ? this.close() : this.show(); },
    show() { this.open = true; this.q = ''; this.i = Math.max(0, this.list.findIndex((x) => String(x[0]) === this.value)); this.$nextTick(() => { this.$refs.q.focus(); this.scroll(); }); },
    close() { this.open = false; },
    choose(o) { this.value = o ? String(o[0]) : ''; this.close(); this.$refs.btn.focus(); this.$refs.val.dispatchEvent(new Event('change', { bubbles: true })); },
    nav(d) { this.i = Math.min(Math.max(this.i + d, 0), this.list.length - 1); this.scroll(); },
    scroll() { this.$nextTick(() => this.$refs.list?.querySelector(`[data-i="${this.i}"]`)?.scrollIntoView({ block: 'nearest' })); },
}));
