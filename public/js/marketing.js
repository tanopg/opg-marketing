/*
 * module Marketing (admin + seller) — Alpine `mkt(cfg)` bọc cả trang: gọi API (đọc `x/{what}`, ghi `do/{action}`),
 * toast, hộp xác nhận, ngăn kéo soạn / sửa bài, bộ chọn media (thư viện marketing, tải lên, ảnh SP, kho hệ thống), ngăn kéo chiến dịch,
 * thống kê link, hộp thư. Nạp trước Alpine (không defer). Không hiện tên nhà cung cấp dịch vụ.
 */
(() => {
    const csrf = () => document.querySelector('meta[name=csrf-token]').content;
    const pad = (n) => String(n).padStart(2, '0');
    const vnDate = (iso) => { if (!iso) return ''; const d = new Date(iso); return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear(); };
    const vnTime = (iso) => { if (!iso) return ''; const d = new Date(iso); return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ' ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1); };
    const ymd = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

    window.mkt = (cfg) => ({
        cfg, L: cfg.labels,
        busy: false,
        confirmBox: null,
        // ngăn kéo bài
        ed: null, edTab: 'content', golden: [], assignees: null, schedule: null, msg: '',
        // bộ chọn media
        picker: null,
        // chiến dịch, link, hộp thư
        camp: null, campForm: null, linkView: null, linkForm: null, inboxView: null, reply: '',
        selected: [],
        // hộp hướng dẫn khi token chưa được cấp thao tác; việc đang chạy (nút hiện "Đang…")
        grantBox: null, doing: null,

        init() {
            try { const t = sessionStorage.getItem('mkt-toast'); if (t) { sessionStorage.removeItem('mkt-toast'); setTimeout(() => this.toast(JSON.parse(t)), 50); } } catch (e) {}
            const open = new URLSearchParams(location.search).get('open');
            if (open) this.openItem(Number(open));
            // tab nối kênh báo về (trang quay về của hệ thống) → tải lại danh sách kênh kèm thông báo
            const done = (n) => { if (!n || !n.m) return; try { sessionStorage.setItem('mkt-toast', JSON.stringify(n)); } catch (e) {} location.reload(); };
            try { new BroadcastChannel('mkt-connect').onmessage = (e) => done(e.data); } catch (e) {}
            window.addEventListener('message', (e) => { if (e.origin === location.origin && e.data && e.data.mktConnect) done(e.data.mktConnect); });
        },

        /* ---------- tiện ích ---------- */
        toast(x) { window.dispatchEvent(new CustomEvent('toast', { detail: typeof x === 'string' ? { m: x, t: 'ok' } : x })); },
        plat(k) { return this.L.platforms[k] || { label: k ? k : 'Chưa chọn kênh', short: '?', color: '#94A3B8', limit: 0 }; },
        tag(map, k) { const v = this.L[map][k]; return Array.isArray(v) ? v : [v || k || '—', 'p-tag-gray']; },
        vnDate, vnTime,
        async get(what, params = {}) {
            const u = new URL(this.cfg.x.replace('__', what), location.origin);
            Object.entries(params).forEach(([k, v]) => v !== null && v !== undefined && v !== '' && u.searchParams.set(k, v));
            const r = await fetch(u, { headers: { Accept: 'application/json' } });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error((j.message || 'Không tải được dữ liệu (' + r.status + ')'));
            return j.data;
        },
        /** Ghi: trả {message, data}; lỗi → toast đỏ + ném lỗi. opts.reload: tải lại trang (giữ toast) */
        async act(action, data = {}, opts = {}) {
            if (this.busy && !opts.parallel) return null;
            this.busy = true;
            try {
                const isForm = data instanceof FormData;
                const r = await fetch(this.cfg.do.replace('__', action), { method: 'POST', headers: Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, isForm ? {} : { 'Content-Type': 'application/json' }), body: isForm ? data : JSON.stringify(data) });
                const j = await r.json().catch(() => ({ message: 'Lỗi máy chủ (' + r.status + ')' }));
                if (!r.ok) {
                    const m = (j.message || 'Không thực hiện được');
                    if (j.grant) this.grantBox = Object.assign({ message: m, open: j.open }, j.grant);
                    else if (j.open) this.toast({ m: m + ' Bấm "Mở trang dịch vụ" để làm.', t: 'warn' }); else this.toast({ m, t: 'error' });
                    throw new Error(m);
                }
                if (opts.reload) { try { sessionStorage.setItem('mkt-toast', JSON.stringify({ m: j.message, t: j.warn ? 'warn' : 'ok' })); } catch (e) {} location.reload(); }
                else if (!opts.silent) this.toast({ m: j.message, t: j.warn ? 'warn' : 'ok' });
                return j;
            } finally { this.busy = false; }
        },
        ask(text, o = {}) {
            return new Promise((res) => { this.confirmBox = Object.assign({ text, ok: 'Đồng ý', danger: false, input: null, value: '', res }, o); });
        },
        answer(ok) { const b = this.confirmBox; this.confirmBox = null; b.res(ok ? (b.input ? (b.value.trim() || (b.optional ? '' : false)) : true) : false); },
        copy(t) { window.copyText ? window.copyText(t, 'Đã sao chép link') : navigator.clipboard?.writeText(t); },

        /* ---------- ngăn kéo bài ---------- */
        blank(preset = {}) {
            return Object.assign({ id: null, updated_at: null, type: 'post', title: '', platforms: [], platform: null, text: '', hashtags: '', cta: '', media: [], notes: '',
                due_date: '', due_time: '09:00', project_id: (this.cfg.projects[0] || {}).id || '', plan_id: '', lifecycle: null, status: 'todo', approval: null,
                assignee: null, messages: [], publications: [], loading: false, product: '' }, preset);
        },
        openNew(preset = {}) { this.ed = this.blank(preset); this.edTab = 'content'; this.assignees = null; this.schedule = null; this.golden = []; this.loadGolden(); },
        async openItem(id) {
            this.ed = this.blank({ id, loading: true }); this.edTab = 'content'; this.assignees = null; this.schedule = null;
            try {
                const d = await this.get('item', { id });
                const it = d.item, b = it.body || {}, due = it.due_at ? new Date(it.due_at) : null;
                this.ed = this.blank({ id: it.id, updated_at: it.updated_at, type: it.type, title: it.title, platform: b.platform || null, platforms: b.platform ? [b.platform] : [],
                    text: b.text || '', hashtags: (b.hashtags || []).map((t) => '#' + t).join(' '), cta: b.cta || '', notes: b.notes || '',
                    media: (d.media || []).map((m) => ({ id: m.id, url: m.url, kind: m.kind, name: m.original_name })),
                    due_date: due ? ymd(due) : '', due_time: due ? pad(due.getHours()) + ':' + pad(due.getMinutes()) : '09:00',
                    project_id: it.project_id, plan_id: it.plan_id || '', lifecycle: it.lifecycle, status: it.status, approval: it.approval, assignee: it.assignee,
                    archived: !!it.archived_at, posted: it.posted_manually_at, requested: it.approval_requested_by, requested_at: it.approval_requested_at,
                    messages: d.messages || [], publications: d.publications || [], summary: it.publish_summary, evidence: it.evidence || [] });
                this.loadGolden();
            } catch (e) { this.toast({ m: e.message, t: 'error' }); this.ed = null; }
        },
        limit() { const ps = this.ed.id ? [this.ed.platform] : (this.ed.platforms.length ? this.ed.platforms : [this.ed.platform]); const ls = ps.filter(Boolean).map((p) => this.plat(p).limit).filter((x) => x > 0); return ls.length ? Math.min(...ls) : 0; },
        togglePlatform(p) { const i = this.ed.platforms.indexOf(p); i < 0 ? this.ed.platforms.push(p) : this.ed.platforms.splice(i, 1); this.loadGolden(); },
        async loadGolden() {
            const p = this.ed?.platform || this.ed?.platforms?.[0];
            if (!p || !this.ed.due_date) { this.golden = []; return; }
            try { const days = await this.get('golden', { platform: p, from: this.ed.due_date }); this.golden = (days[0] || {}).times || []; } catch (e) { this.golden = []; }
        },
        async fromProduct() {
            if (!this.ed.product) return;
            try { const d = await this.get('product_text', { id: this.ed.product }); Object.assign(this.ed, { title: this.ed.title || d.title, text: d.text, hashtags: d.hashtags.split(' ').filter(Boolean).map((t) => '#' + t).join(' '), cta: d.cta }); this.toast({ m: 'Đã điền nội dung từ sản phẩm — sửa thêm cho hợp kênh', t: 'info' }); }
            catch (e) { this.toast({ m: e.message, t: 'error' }); }
        },
        async save(after = null) {
            const e = this.ed;
            if (!e.title.trim()) return this.toast({ m: 'Nhập tiêu đề', t: 'warn' });
            if (!e.id && e.type === 'post' && !e.platforms.length) return this.toast({ m: 'Chọn ít nhất 1 kênh', t: 'warn' });
            const j = await this.act('item_save', { id: e.id, updated_at: e.updated_at, type: e.type, title: e.title, platforms: e.platforms, platform: e.platform, text: e.text,
                hashtags: e.hashtags, cta: e.cta, notes: e.notes, media_ids: e.media.map((m) => m.id), due_date: e.due_date || null, due_time: e.due_time || null,
                project_id: e.project_id || null, plan_id: e.plan_id || null }, { reload: !after }).catch(() => null);
            if (j && after) await after(j);
        },
        async itemDo(action, extra = {}, reload = true) {
            if (!this.ed?.id) return;
            return this.act(action, Object.assign({ id: this.ed.id, title: this.ed.title }, extra), { reload }).catch(() => null);
        },
        async deleteItem(id, title) {
            if (!(await this.ask('Xoá bài "' + title + '"? Chỉ xoá được bài chưa từng lên lịch / đăng (bài đã đăng thì lưu trữ).', { ok: 'Xoá', danger: true }))) return;
            this.act('item_delete', { id, title }, { reload: true }).catch(() => null);
        },
        async returnItem(id, title) {
            const reason = await this.ask('Trả lại "' + title + '" để sửa — người làm sẽ thấy lý do trong phần trao đổi của bài.', { ok: 'Trả lại', input: 'textarea', placeholder: 'Lý do / cần sửa gì…' });
            if (reason) this.act('item_return', { id, reason }, { reload: true }).catch(() => null);
        },
        async sendMessage() {
            if (!this.msg.trim()) return;
            const j = await this.act('item_message', { id: this.ed.id, body: this.msg }).catch(() => null);
            if (j) { this.ed.messages.push(j.data); this.msg = ''; }
        },
        async loadAssignees() {
            if (this.assignees || !this.ed?.id) return;
            try { this.assignees = await this.get('assignees', { id: this.ed.id }); } catch (e) { this.assignees = { members: [], teammate: null, error: e.message }; }
        },
        async assign(v) { const j = await this.itemDo('item_assign', { assignee: v || null }, false); if (j) this.ed.assignee = j.data.assignee; },
        /** mode: schedule (đã duyệt → lên lịch) · approve (duyệt & lên lịch / đăng ngay) · now (đăng ngay) */
        openSchedule(mode = 'schedule') {
            const today = new Date(); today.setDate(today.getDate() + 1);
            const due = this.ed.due_date && new Date(this.ed.due_date + 'T' + (this.ed.due_time || '09:00')) > new Date();
            this.schedule = { mode, now: mode === 'now', accounts: this.cfg.accounts.filter((a) => a.platform === this.ed.platform).map((a) => a.id),
                date: due ? this.ed.due_date : ymd(today), time: due ? (this.ed.due_time || '09:00') : '09:00' };
        },
        async doSchedule() {
            const s = this.schedule;
            if (!s.accounts.length) return this.toast({ m: 'Chọn kênh đã nối để đăng', t: 'warn' });
            if (s.now && !(await this.ask('Đăng ngay bài này lên ' + s.accounts.length + ' kênh? Bài lên thật ngay trên trang của nền tảng.', { ok: 'Đăng ngay' }))) return;
            if (s.mode === 'approve') return this.itemDo('item_approve_schedule', { updated_at: this.ed.updated_at, account_ids: s.accounts, now: s.now, date: s.date, time: s.time });
            if (s.now) return this.itemDo('item_publish_now', { account_ids: s.accounts });
            this.itemDo('item_schedule', { account_ids: s.accounts, date: s.date, time: s.time });
        },

        /* ---------- duyệt thật (token có quyền duyệt; chưa có → hộp hướng dẫn) ---------- */
        async approveItem(id, updatedAt, title) {
            this.doing = 'a' + id;
            await this.act('item_approve', { id, updated_at: updatedAt || null, title }, { reload: true }).catch(() => null);
            this.doing = null;
        },
        async rejectItem(id, updatedAt, title) {
            const reason = await this.ask('Từ chối "' + title + '" — người làm sẽ thấy lý do và sửa rồi gửi duyệt lại.', { ok: 'Từ chối', danger: true, input: 'textarea', placeholder: 'Lý do từ chối / cần sửa gì…' });
            if (!reason) return;
            this.doing = 'r' + id;
            await this.act('item_reject', { id, updated_at: updatedAt || null, reason, title }, { reload: true }).catch(() => null);
            this.doing = null;
        },
        async approveAndSchedule(id) { await this.openItem(id); if (this.ed) { this.edTab = 'content'; this.openSchedule('approve'); } },
        async approveSelected() {
            const items = this.selected.map((id) => ({ id, updated_at: (this.cfg.stamps || {})[id] || null }));
            if (!items.length || !(await this.ask('Duyệt ' + items.length + ' bài đã chọn? Bài duyệt xong sẵn sàng lên lịch đăng.', { ok: 'Duyệt ' + items.length + ' bài' }))) return;
            this.doing = 'bulk';
            await this.act('items_approve', { items }, { reload: true }).catch(() => null);
            this.doing = null;
        },
        async resendPublication(p) {
            const unknown = p.status === 'unknown';
            if (!(await this.ask(unknown ? 'Chưa rõ bài đã lên nền tảng chưa. Chỉ gửi lại khi đã kiểm tra trên trang của kênh là CHƯA có bài (tránh đăng trùng).' : 'Gửi lại bài lỗi lên ' + ((p.social_account && p.social_account.name) || this.plat(p.platform).label) + '?' + (p.error_message ? ' Lỗi lần trước: ' + (p.error_message) : ''), { ok: unknown ? 'Chưa có — gửi lại' : 'Gửi lại' }))) return;
            this.act('publication_resend', { id: p.id, attempt: p.attempt || 1, confirm_not_live: unknown }, { reload: true }).catch(() => null);
        },
        async markSentPublication(p) {
            const url = await this.ask('Bài đã lên trên nền tảng? Dán link bài (không bắt buộc) rồi xác nhận.', { ok: 'Đã lên', input: 'text', optional: true, placeholder: 'https://…' });
            if (url === false) return;
            this.act('publication_mark_sent', { id: p.id, attempt: p.attempt || 1, platform_url: url || null }, { reload: true }).catch(() => null);
        },
        async cancelPublication(p) {
            if (!(await this.ask('Huỷ lịch đăng lên ' + ((p.social_account && p.social_account.name) || this.plat(p.platform).label) + '?', { ok: 'Huỷ lịch', danger: true }))) return;
            this.act('publication_cancel', { id: p.id, attempt: p.attempt || 1 }, { reload: true }).catch(() => null);
        },

        /* ---------- media ---------- */
        openPicker() { this.picker = { tab: 'lib', q: '', items: [], loading: false, path: '', dirs: [], error: '' }; this.loadPicker(); },
        async loadPicker() {
            const p = this.picker; p.loading = true; p.error = '';
            try {
                if (p.tab === 'lib') { const d = await this.get('media', { q: p.q }); p.items = (d.data || []).map((m) => ({ id: m.id, url: m.url, kind: m.kind, name: m.original_name })); }
                else if (p.tab === 'products') { p.items = await this.get('products', { q: p.q }); }
                else if (p.tab === 'opg') { const d = await this.get('opgmedia', { q: p.q, path: p.path }); p.items = d.files; p.dirs = d.dirs; }
                else p.items = [];
            } catch (e) { p.error = e.message; p.items = []; }
            p.loading = false;
        },
        pickerTab(t) { this.picker.tab = t; this.picker.items = []; this.picker.path = ''; this.loadPicker(); },
        has(id) { return this.ed.media.some((m) => m.id === id); },
        addMedia(m) { if (this.has(m.id)) return; if (this.ed.media.length >= 20) return this.toast({ m: 'Tối đa 20 file / bài', t: 'warn' }); this.ed.media.push(m); },
        async importMedia(x) {
            const body = this.picker.tab === 'products' ? { source: 'product', product_id: x.product_id, idx: x.idx } : { source: 'opg', path: x.path };
            x.busy = true;
            const j = await this.act('media_import', body, { parallel: true }).catch(() => null);
            x.busy = false;
            if (j) this.addMedia({ id: j.data.id, url: j.data.url, kind: j.data.kind, name: j.data.original_name });
        },
        async upload(files) {
            for (const f of files) {
                const fd = new FormData(); fd.append('file', f);
                const j = await this.act('media_upload', fd, { parallel: true }).catch(() => null);
                if (j && this.ed) this.addMedia({ id: j.data.id, url: j.data.url, kind: j.data.kind, name: j.data.original_name });
            }
            if (this.picker) this.picker = null;
        },
        viewMedia(list, i) { window.MediaViewer?.open(list.map((m) => ({ src: m.url, type: m.kind === 'video' ? 'video' : 'image', name: m.name })), i); },

        /* ---------- hàng loạt ---------- */
        toggleSel(ids) { const all = ids.every((i) => this.selected.includes(i)); ids.forEach((i) => { const k = this.selected.indexOf(i); if (all && k >= 0) this.selected.splice(k, 1); else if (!all && k < 0) this.selected.push(i); }); },
        async bulk(kind) {
            const label = { request_approval: 'Gửi duyệt', archive: 'Lưu trữ', unarchive: 'Bỏ lưu trữ', delete: 'Xoá' }[kind];
            if (!(await this.ask(label + ' ' + this.selected.length + ' bài đã chọn?' + (kind === 'delete' ? ' Bài đã lên lịch / đăng sẽ được giữ lại.' : ''), { ok: label, danger: kind === 'delete' }))) return;
            this.act('items_bulk', { bulk: kind, ids: this.selected }, { reload: true }).catch(() => null);
        },

        /* ---------- lịch: kéo thả ---------- */
        drag: null,
        async drop(date) {
            const d = this.drag; this.drag = null;
            if (!d || d.date === date) return;
            this.act('item_redate', { id: d.id, date }, { reload: true }).catch(() => null);
        },

        /* ---------- chiến dịch ---------- */
        async openCampaign(id) {
            this.camp = { id, loading: true };
            try { const d = await this.get('campaign', { id }); this.camp = Object.assign(d, { id, loading: false, edit: false, name: d.campaign.title || d.campaign.name, notes: d.campaign.notes || '' }); }
            catch (e) { this.toast({ m: e.message, t: 'error' }); this.camp = null; }
        },
        newCampaign(pre = {}) {
            const o = this.cfg.campaignDefaults || {}; const t = new Date(); const e = new Date(); e.setDate(e.getDate() + 13);
            this.campForm = Object.assign({ project_id: (this.cfg.projects[0] || {}).id || '', name: '', brief: '', platforms: [], post_count: 6, starts_on: ymd(t), ends_on: ymd(e),
                industry: o.industry || '', contact: '', audience_text: '', style: o.style || 'friendly', length: o.length || 'medium', formula: o.formula || 'auto', language: o.language || 'vi' }, pre);
        },
        async duplicateCampaign(id) {
            try {
                const d = await this.get('campaign_dup', { id }); const f = d.form || {}; const t = new Date(); const e = new Date(); e.setDate(e.getDate() + 13);
                this.newCampaign({ project_id: f.project_id || (this.cfg.projects[0] || {}).id, name: (f.name || '') + ' (bản sao)', brief: f.brief || '', platforms: f.platforms || [], post_count: f.post_count || 6,
                    industry: f.industry || '', contact: f.contact || '', audience_text: f.audience_text || '', style: f.style || 'friendly', length: f.length || 'medium', formula: f.formula || 'auto', language: f.language || 'vi', starts_on: ymd(t), ends_on: ymd(e) });
            } catch (e) { this.toast({ m: e.message, t: 'error' }); }
        },
        async createCampaign() {
            const f = this.campForm;
            if (!f.platforms.length) return this.toast({ m: 'Chọn ít nhất 1 kênh', t: 'warn' });
            this.act('campaign_create', f, { reload: true }).catch(() => null);
        },
        async saveCampaign() { this.act('campaign_update', { id: this.camp.id, name: this.camp.name, notes: this.camp.notes, updated_at: this.camp.campaign.updated_at }, { reload: true }).catch(() => null); },
        async campaignDo(action, c) {
            if (action === 'campaign_delete' && !(await this.ask('Xoá chiến dịch "' + c.title + '" và các bài của nó? Chỉ xoá được khi chưa có bài nào lên lịch / đăng.', { ok: 'Xoá', danger: true }))) return;
            this.act(action, { id: c.id, title: c.title }, { reload: true }).catch(() => null);
        },

        /* ---------- link theo dõi ---------- */
        newLink(pre = {}) { this.linkForm = Object.assign({ project_id: (this.cfg.projects[0] || {}).id || '', mode: 'product', product_id: '', destination: '', label: '', utm_source: 'facebook', utm_medium: 'social', utm_campaign: '', plan_id: '' }, pre); },
        async createLink() {
            const f = this.linkForm;
            this.act('link_create', { project_id: f.project_id, product_id: f.mode === 'product' ? f.product_id : null, destination: f.mode === 'url' ? f.destination : null, label: f.label,
                utm_source: f.utm_source, utm_medium: f.utm_medium, utm_campaign: f.utm_campaign, plan_id: f.plan_id || null }, { reload: true }).catch(() => null);
        },
        async toggleLink(l) {
            if (l.enabled && !(await this.ask('Tắt link ' + l.short_url + '? Người bấm link sẽ không được chuyển tới trang đích nữa.', { ok: 'Tắt link', danger: true }))) return;
            this.act('link_toggle', { id: l.id, enabled: !l.enabled }, { reload: true }).catch(() => null);
        },
        chart: null,
        async openLink(id, days = 30) {
            this.linkView = Object.assign(this.linkView && this.linkView.id === id ? this.linkView : {}, { id, days, loading: true });
            try {
                const d = await this.get('link', { id, days });
                this.linkView = Object.assign({ id, days, loading: false }, d);
                this.$nextTick(() => this.drawLink());
            } catch (e) { this.toast({ m: e.message, t: 'error' }); this.linkView = null; }
        },
        drawLink() {
            const el = document.getElementById('mkt-link-chart'); if (!el || !window.Chart) return;
            if (this.chart) this.chart.destroy();
            const s = this.linkView.stats.by_day || [];
            this.chart = new window.Chart(el, { type: 'bar', data: { labels: s.map((x) => x.day.slice(8, 10) + '/' + x.day.slice(5, 7)),
                datasets: [{ label: 'Lượt bấm', data: s.map((x) => x.clicks), backgroundColor: '#3b9be6', borderRadius: 4 }, { label: 'Người bấm', data: s.map((x) => x.unique_clicks), backgroundColor: '#a78bfa', borderRadius: 4 }] },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10 } } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } } });
        },

        /* ---------- hộp thư ---------- */
        async openInbox(id) {
            this.inboxView = { id, loading: true }; this.reply = '';
            try { const d = await this.get('inbox', { id }); this.inboxView = Object.assign(d, { id, loading: false }); }
            catch (e) { this.toast({ m: e.message, t: 'error' }); this.inboxView = null; }
        },
        async inboxStatus(status) { const it = this.inboxView.item; this.act('inbox_update', { id: it.id, updated_at: it.updated_at, status }, { reload: true }).catch(() => null); },
        async sendReply() {
            if (!this.reply.trim()) return;
            const j = await this.act('inbox_reply', { id: this.inboxView.id, body: this.reply }).catch(() => null);
            if (j) { this.reply = ''; this.openInbox(this.inboxView.id); }
        },
        async replyDo(r, op) {
            const q = { approve: ['Duyệt và gửi câu trả lời này lên kênh?', 'Duyệt & gửi'], cancel: ['Huỷ câu trả lời này?', 'Huỷ trả lời', true], undo: ['Gỡ câu trả lời đã gửi khỏi kênh?', 'Gỡ', true],
                resend: ['Gửi lại câu trả lời?' + (r.status === 'unknown' ? ' Chỉ gửi khi đã kiểm tra trên kênh là CHƯA có (tránh trùng).' : ''), 'Gửi lại'],
                mark_sent: ['Câu trả lời đã hiện trên kênh? Đánh dấu là đã gửi.', 'Đã gửi'], discard: ['Bỏ câu trả lời lỗi này (không gửi nữa)?', 'Bỏ', true] }[op];
            let note = null;
            if (op === 'reject') { note = await this.ask('Từ chối câu trả lời — ghi lý do để người soạn sửa.', { ok: 'Từ chối', danger: true, input: 'textarea', placeholder: 'Lý do…' }); if (!note) return; }
            else if (!(await this.ask(q[0], { ok: q[1], danger: !!q[2] }))) return;
            this.doing = 'p' + r.id;
            const j = await this.act('reply_do', { id: r.id, op, attempt: r.attempt || 1, note, confirm_not_live: r.status === 'unknown' }).catch(() => null);
            this.doing = null;
            if (j && this.inboxView) this.openInbox(this.inboxView.id);
        },
        async aiDraft() { await this.act('inbox_ai_draft', { id: this.inboxView.id }).catch(() => null); setTimeout(() => this.inboxView && this.openInbox(this.inboxView.id), 6000); },

        /* ---------- cài đặt ---------- */
        rule: null,
        editRule(r = null) {
            const c = (r && r.conditions) || {}, a = (r && r.actions) || {};
            this.rule = { id: r ? r.id : null, name: r ? r.name : '', enabled: r ? r.enabled !== false : true, keywords: (c.keywords || []).join(', '), categories: c.categories || [], sentiments: c.sentiments || [],
                kinds: c.kinds || [], label: a.label || '', priority: a.priority || '', stop: !!a.stop };
        },
        async saveRule() { this.act('rule_save', this.rule, { reload: true }).catch(() => null); },
        async deleteRule(r) { if (await this.ask('Xoá luật "' + r.name + '"?', { ok: 'Xoá', danger: true })) this.act('rule_delete', { id: r.id }, { reload: true }).catch(() => null); },
        /* ---------- kênh — nối (phiên 1 lần của dịch vụ, mở tab mới ngay), kiểm tra, làm mới, gỡ ---------- */
        async connect(platform, label) {
            const w = window.open('', '_blank'); // mở ngay trong cú bấm (tránh chặn popup), điền link sau
            if (w) { try { w.document.title = 'Đang mở trang nối kênh…'; w.document.body.innerHTML = '<p style="font:15px system-ui;padding:24px">Đang mở trang nối ' + label + '…</p>'; } catch (e) {} }
            this.doing = 'c' + platform;
            const j = await this.act('account_connect', { platform }, { silent: true }).catch(() => null);
            this.doing = null;
            if (!j || !j.data || !j.data.url) { if (w) w.close(); return; }
            // link chỉ mở 1 lần (trình duyệt mở đầu tiên giữ link, lần mở sau bị báo hết hạn): không xem trước, không mở lại
            if (w && !w.closed) { w.location.replace(j.data.url); this.toast({ m: 'Làm theo trang vừa mở (đồng ý trên ' + label + '). Xong, danh sách kênh tự tải lại.', t: 'info' }); }
            else if (w) this.toast({ m: 'Tab nối kênh đã bị đóng — bấm Nối lại.', t: 'warn' });
            else location.assign(j.data.url); // trình duyệt chặn tab mới → mở ngay ở tab này (vẫn chỉ 1 lần)
        },
        async accountDo(action, a) {
            if (action === 'account_disconnect' && !(await this.ask('Gỡ kênh "' + a.name + '"? Bài đã lên lịch trên kênh này sẽ bị huỷ; hộp thư và số liệu của kênh dừng cập nhật. Muốn dùng lại phải nối lại.', { ok: 'Gỡ kênh', danger: true }))) return;
            this.doing = action + a.id;
            await this.act(action, { id: a.id, name: a.name }, { reload: true }).catch(() => null);
            this.doing = null;
        },
        async setSwitch(key, value, label) {
            if (key === 'publishing_paused' && value && !(await this.ask('Tạm dừng đăng bài? Mọi bài đã lên lịch sẽ được giữ lại, không đăng cho tới khi bật lại.', { ok: 'Tạm dừng', danger: true }))) return false;
            this.doing = 's' + key;
            const j = await this.act('settings_save', { key, value, label }, { reload: true }).catch(() => null);
            this.doing = null;
            return !!j;
        },
        async saveAutoRule(accountId, rule, patch) {
            this.doing = 'ar' + accountId + rule.category;
            const r = Object.assign({ category: rule.category, enabled: rule.enabled, mode: rule.mode || 'template', template: rule.template || null, daily_cap: rule.daily_cap ?? null, updated_at: rule.updated_at || null }, patch);
            if (r.enabled && r.mode === 'template' && !String(r.template || '').trim()) { this.doing = null; return this.toast({ m: 'Nhập mẫu câu trả lời trước khi bật', t: 'warn' }); }
            await this.act('auto_reply_save', { account_id: accountId, rules: [r] }, { reload: true }).catch(() => null);
            this.doing = null;
        },
        dateForm: null,
        async saveDate() { this.act('date_save', this.dateForm, { reload: true }).catch(() => null); },
        async deleteDate(d) { if (await this.ask('Xoá ngày "' + d.name + '"?', { ok: 'Xoá', danger: true })) this.act('date_delete', { id: d.id }, { reload: true }).catch(() => null); },
    });

    /** Form hồ sơ thương hiệu (dữ kiện thêm / bớt dòng) */
    window.mktBrand = (b, project) => ({
        f: { project, tone: b.tone || '', signature: b.signature || '', language: b.language || 'vi', words_preferred: (b.words_preferred || []).join(', '), words_avoided: (b.words_avoided || []).join(', '),
            facts: (b.facts || []).map((x) => ({ id: x.id, label: x.label, value: x.value, auto_reply: !!x.auto_reply })) },
        addFact() { this.f.facts.push({ id: null, label: '', value: '', auto_reply: false }); },
    });
})();
