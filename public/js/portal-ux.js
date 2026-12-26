/**
 * Tiện ích trải nghiệm dùng chung cho mọi màn cổng quản trị .
 * File tĩnh (không cần build), CSS ở public/css/portal-ux.css. Gồm:
 *  1. Thanh tiến trình mảnh trên cùng khi chuyển trang / gửi form + chặn bấm "Lưu" 2 lần.
 *  2. Tiêu đề bảng dính dưới thanh trên khi cuộn trang (dịch thead, không đổi bố cục, vẫn cuộn ngang theo bảng).
 *  3. Nút sao chép cho mã (cột Mã đơn / Mã / SKU / Mã vận đơn…, chip "Mã …" ở đầu trang chi tiết).
 *  4. Quay lại đúng danh sách đang lọc: breadcrumb / "Về danh sách" ở trang chi tiết giữ bộ lọc, trang, sắp xếp lần trước.
 *  5. Phím tắt: / tìm trong danh sách, ? bảng phím tắt, g + chữ đi nhanh tới màn, j / k chọn dòng, Enter mở, x tick, [ ] đổi trang.
 *  6. Tải trước khi rê chuột (speculation rules, chỉ link GET an toàn: menu, tab, breadcrumb, dòng bảng, phân trang).
 * Tắt từng phần cho 1 vùng: data-ux="off" (bảng không dính / không nút sao chép), data-no-prefetch trên link.
 */
(() => {
    const cfg = window.pUx || {};
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];
    const typing = (el) => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
    const icon = (p) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${p}</svg>`;
    const COPY = icon('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>');
    const CHECK = icon('<path d="m5 12 5 5L20 7"/>');
    const toast = (m, t) => window.dispatchEvent(new CustomEvent('toast', { detail: t ? { m, t } : m }));

    /* ---------- 1. Thanh tiến trình + chặn gửi 2 lần ---------- */
    const SKIP_NAV = /\/(export|exports|print|template|download|files?|errors|oauth|marketplace-labels)(\/|$|\?)|[?&](export|download)=|\.(csv|xlsx?|pdf|zip)(\?|$)/i;
    let bar, barT;
    const barStart = () => {
        bar ||= document.body.appendChild(Object.assign(document.createElement('div'), { className: 'ux-bar' }));
        clearTimeout(barT); bar.classList.add('on'); bar.style.width = '0';
        requestAnimationFrame(() => { bar.style.width = '35%'; barT = setTimeout(() => { bar.style.width = '75%'; barT = setTimeout(barDone, 9000); }, 400); });
    };
    const barDone = () => { if (!bar) return; clearTimeout(barT); bar.style.width = '100%'; barT = setTimeout(() => { bar.classList.remove('on'); bar.style.width = '0'; }, 250); };
    window.addEventListener('pageshow', () => { barDone(); $$('.ux-busy').forEach((b) => { b.classList.remove('ux-busy'); b.disabled = false; }); });

    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (a.target && a.target !== '_self' || a.hasAttribute('download') || a.closest('[x-data*="pCmd"]')) return;
        const u = new URL(a.href, location.href);
        if (u.origin !== location.origin || SKIP_NAV.test(u.pathname + u.search) || (u.pathname === location.pathname && u.search === location.search && u.hash)) return;
        if (a.getAttribute('href').startsWith('#') || a.href.startsWith('javascript:')) return;
        barStart();
    });
    document.addEventListener('submit', (e) => {
        const f = e.target;
        if (e.defaultPrevented || !(f instanceof HTMLFormElement) || (f.target && f.target !== '_self')) return;
        const action = new URL(f.action || location.href, location.href);
        const download = SKIP_NAV.test(action.pathname + action.search);
        if (!download) barStart();
        if ((f.getAttribute('method') || 'get').toLowerCase() === 'get') return;
        // POST: khoá nút gửi sau khi trình duyệt đã gom dữ liệu form (giữ name / value của nút được bấm)
        const btn = e.submitter && e.submitter.form === f ? e.submitter : f.querySelector('button[type=submit], button:not([type]), input[type=submit]');
        if (!btn) return;
        setTimeout(() => {
            btn.classList.add('ux-busy'); btn.disabled = true;
            setTimeout(() => { btn.classList.remove('ux-busy'); btn.disabled = false; barDone(); }, download ? 2500 : 15000); // tải file / lỗi mạng: trả nút lại
        }, 0);
    });

    /* ---------- 2. Tiêu đề bảng dính ---------- */
    const topbar = () => document.querySelector('.p-topbar');
    const scroller = (el) => { for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) { const s = getComputedStyle(p); if (/(auto|scroll)/.test(s.overflowY) && p.scrollHeight > p.clientHeight + 2) return p; } return null; };
    let sticky = [];
    const setupSticky = () => {
        sticky = $$('main table').filter((t) => {
            if (t.dataset.uxStuck || t.closest('[data-ux="off"]') || !t.tHead || !t.tBodies[0] || t.tBodies[0].rows.length < 8) return false;
            const th = t.tHead.rows[0]?.cells[0];
            if (!th || getComputedStyle(th).position === 'sticky' || scroller(t)) return false; // bảng tự cuộn trong khung riêng: đã có cách riêng
            t.dataset.uxStuck = '1'; t.classList.add('ux-stuck');
            const bg = getComputedStyle(th).backgroundColor;
            if (bg === 'rgba(0, 0, 0, 0)' || bg === 'transparent') t.classList.add('ux-solid');
            return true;
        }).concat(sticky.filter((t) => t.isConnected));
        onScroll();
    };
    let raf = 0;
    const onScroll = () => {
        if (raf) return;
        raf = requestAnimationFrame(() => {
            raf = 0;
            const top = topbar()?.getBoundingClientRect().bottom ?? 0;
            sticky.forEach((t) => {
                const r = t.getBoundingClientRect(), h = t.tHead.getBoundingClientRect().height;
                const off = Math.max(0, Math.min(top - r.top, r.height - h * 2));
                const was = t.classList.contains('ux-on');
                if (off > 0 || was) $$(':scope > thead > tr > th', t).forEach((th) => { th.style.transform = off > 0 ? `translateY(${off}px)` : ''; });
                t.classList.toggle('ux-on', off > 0);
            });
        });
    };
    addEventListener('scroll', onScroll, { passive: true });
    addEventListener('resize', onScroll, { passive: true });

    /* ---------- 3. Nút sao chép mã ---------- */
    const CODE_COL = /^(mã( |$)|mã đơn|mã sp|mã vận đơn|vận đơn|sku|đơn erp|mã sàn|tracking|mã gd|mã giao dịch|mã phiếu|mã sku)/i;
    const copyBtn = (val) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'ux-copy'; b.title = 'Sao chép: ' + val; b.setAttribute('aria-label', 'Sao chép ' + val); b.dataset.copy = val; b.innerHTML = COPY;
        return b;
    };
    const clean = (s) => s.replace(/\s+/g, ' ').trim();
    const setupCopy = () => {
        $$('main table').forEach((t) => {
            if (t.dataset.uxCopy || t.closest('[data-ux="off"]') || !t.tHead || !t.tBodies[0]) return;
            t.dataset.uxCopy = '1';
            const head = t.tHead.rows[t.tHead.rows.length - 1];
            const cols = [...head.cells].map((th, i) => (CODE_COL.test(clean(th.innerText)) ? i : -1)).filter((i) => i >= 0);
            if (!cols.length) return;
            [...t.tBodies[0].rows].forEach((tr) => cols.forEach((i) => {
                const td = tr.cells[i];
                if (!td || td.colSpan > 1 || td.querySelector('input, select, textarea, .ux-copy')) return;
                const v = clean(td.innerText);
                if (!v || v === '—' || v === '-' || v.length > 80 || /\s/.test(v) && !/^[#\w.-]+( [#\w.-]+)?$/.test(v)) return;
                const host = td.querySelector(':scope > .p-cell') || td;
                host.appendChild(copyBtn(v));
            }));
        });
        $$('.p-hero-chip').forEach((c) => {
            if (c.querySelector('.ux-copy')) return;
            const label = clean(c.querySelector('.text-muted')?.innerText || ''), v = clean(c.querySelector('b')?.innerText || '');
            if (v && v !== '—' && /^(mã|sku|đơn erp|mã vận đơn|vận đơn|đơn sàn|mã sàn)/i.test(label)) c.appendChild(copyBtn(v));
        });
    };
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-copy]');
        if (!b) return;
        e.preventDefault(); e.stopPropagation();
        const v = b.dataset.copy;
        (navigator.clipboard?.writeText(v) || Promise.reject()).then(() => {
            if (b.classList.contains('ux-copy')) { b.classList.add('ok'); b.innerHTML = CHECK; setTimeout(() => { b.classList.remove('ok'); b.innerHTML = COPY; }, 1200); }
            toast('Đã sao chép ' + v);
        }).catch(() => toast('Trình duyệt chặn sao chép — bôi đen và nhấn Ctrl/⌘ C', 'warn'));
    }, true);

    /* ---------- 4. Quay lại đúng danh sách đang lọc ---------- */
    const LIST_KEY = 'opg-list:';
    const isList = () => !!document.querySelector('[data-sb], [data-sb-pager]');
    const setupBack = () => {
        try {
            if (isList()) sessionStorage.setItem(LIST_KEY + location.pathname, location.search);
            $$('.p-crumb, a[data-list-back]').forEach((a) => {
                const u = new URL(a.href, location.href);
                if (u.origin !== location.origin || u.search || u.pathname === location.pathname || !location.pathname.startsWith(u.pathname.replace(/\/$/, '') + '/')) return;
                const s = sessionStorage.getItem(LIST_KEY + u.pathname);
                if (s) { a.href = u.pathname + s; a.title = a.title || 'Về danh sách (giữ bộ lọc, trang đang xem)'; }
            });
        } catch (e) { /* trình duyệt chặn sessionStorage: giữ link cũ */ }
    };

    /* ---------- 5. Phím tắt ---------- */
    const go = (href) => { barStart(); location.href = href; };
    const searchBox = () => document.querySelector('main [data-sb] .sb-input, main input[type=search], main input[name=q], main input[name=search], main input[name=term]');
    const rows = () => { const t = $$('main table').find((x) => x.tBodies[0]?.rows.length > 1 && x.offsetParent); return t ? [...t.tBodies[0].rows].filter((r) => r.offsetParent && !(r.cells.length === 1 && r.cells[0].colSpan > 1)) : []; };
    let kb = -1;
    const pick = (d) => {
        const rs = rows(); if (!rs.length) return;
        rs.forEach((r) => r.classList.remove('ux-kb'));
        kb = Math.min(Math.max((kb < 0 && d < 0 ? 0 : kb + d), 0), rs.length - 1);
        rs[kb].classList.add('ux-kb'); rs[kb].scrollIntoView({ block: 'nearest' });
        const top = topbar()?.getBoundingClientRect().bottom ?? 0, th = rs[kb].closest('table').tHead?.getBoundingClientRect().height ?? 0;
        if (rs[kb].getBoundingClientRect().top < top + th) scrollBy(0, rs[kb].getBoundingClientRect().top - top - th - 4);
    };
    const current = () => rows()[kb];
    const pager = (dir) => { const as = $$('[data-sb-pager] nav a'); const a = dir < 0 ? as[0] : as[as.length - 1]; if (a && !a.classList.contains('pointer-events-none') && a.getAttribute('href') !== '#') go(a.href); };

    const nav = (cfg.shortcuts || []).filter((s) => s.href);
    let help, chord = null, chordEl, chordT;
    const closeHelp = () => { help?.remove(); help = null; };
    const esc = (s) => String(s).replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`);
    // "g h" = gõ lần lượt (rồi), "⌘+K" = giữ cùng lúc
    const keys = (k) => `<span class="ux-keys">${k.split(' ').map((c) => c.split('+').map((x) => `<kbd>${esc(x)}</kbd>`).join('')).join('<span class="text-muted">rồi</span>')}</span>`;
    const openHelp = () => {
        closeHelp();
        const mac = /Mac|iPhone|iPad/.test(navigator.platform);
        const row = (k, l, href) => `<div class="ux-help-row">${href ? `<a href="${esc(href)}">${esc(l)}</a>` : `<span>${esc(l)}</span>`}${keys(k)}</div>`;
        help = document.createElement('div');
        help.className = 'ux-help'; help.setAttribute('role', 'dialog'); help.setAttribute('aria-modal', 'true'); help.setAttribute('aria-label', 'Phím tắt');
        help.innerHTML = `<div class="ux-help-card"><div class="ux-help-head"><span>Phím tắt</span><button type="button" class="p-btn-ghost p-btn-sm" data-x aria-label="Đóng">✕</button></div><div class="ux-help-body">
            <h4>Chung</h4>${row((mac ? '⌘' : 'Ctrl') + '+K', 'Tìm nhanh màn hình / lệnh')}${row('/', 'Tìm trong danh sách đang xem')}${row('?', 'Mở bảng phím tắt này')}${row('Esc', 'Đóng hộp / bỏ chọn')}
            ${row((mac ? '⌘' : 'Ctrl') + '+Enter', 'Lưu form đang sửa')}
            <h4>Danh sách</h4>${row('j', 'Dòng dưới')}${row('k', 'Dòng trên')}${row('Enter', 'Mở dòng đang chọn')}${row('x', 'Tick / bỏ tick dòng')}${row('[', 'Trang trước')}${row(']', 'Trang sau')}
            ${nav.length ? '<h4>Đi tới (gõ g rồi chữ)</h4>' + nav.map((s) => row('g ' + s.key, s.label, s.href)).join('') : ''}
        </div></div>`;
        help.addEventListener('click', (e) => { if (e.target === help || e.target.closest('[data-x]')) closeHelp(); });
        document.body.appendChild(help);
        help.querySelector('[data-x]').focus();
    };
    const endChord = () => { chord = null; clearTimeout(chordT); chordEl?.remove(); chordEl = null; };
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { if (help) { closeHelp(); return; } endChord(); if (typing(e.target) && e.target.matches('.sb-input, main input[type=search]') && !e.target.value) e.target.blur(); else if (kb >= 0) { rows().forEach((r) => r.classList.remove('ux-kb')); kb = -1; } return; }
        if (e.metaKey || e.ctrlKey || e.altKey || typing(e.target) || e.isComposing) return;
        if ($$('.mv:not([hidden]), .fixed.inset-0, .sb-modal').some((el) => el.getClientRects().length)) return; // ⌘K, bộ xem media, hộp thoại đang mở
        if (chord === 'g') {
            const s = nav.find((x) => x.key === e.key.toLowerCase());
            endChord();
            if (s) { e.preventDefault(); go(s.href); }
            return;
        }
        if (help && e.key !== '?') return;
        switch (e.key) {
            case '/': { const s = searchBox(); if (s) { e.preventDefault(); s.focus(); s.select?.(); } break; }
            case '?': e.preventDefault(); help ? closeHelp() : openHelp(); break;
            case 'g':
                if (!nav.length) break;
                chord = 'g'; chordT = setTimeout(endChord, 1500);
                chordEl = document.body.appendChild(Object.assign(document.createElement('div'), { className: 'ux-chord', innerHTML: '<kbd>g</kbd><span>rồi: ' + nav.map((s) => `<b>${esc(s.key)}</b> ${esc(s.label)}`).join(' · ') + '</span>' }));
                break;
            case 'j': pick(1); break;
            case 'k': pick(-1); break;
            case 'x': { const cb = current()?.querySelector('input[type=checkbox]'); if (cb) { cb.click(); } break; }
            case 'Enter': { const r = current(); const a = r && (r.querySelector('td a[href]:not([href^="#"]):not([target=_blank])') || r.querySelector('a[href]')); if (a) { e.preventDefault(); if (e.shiftKey) open(a.href); else go(a.href); } break; }
            case '[': pager(-1); break;
            case ']': pager(1); break;
        }
    });

    /* ---------- 6. Tải trước khi rê chuột ---------- */
    // Chỉ link GET không ghi gì: menu, thanh tab, breadcrumb, link trong bảng, phân trang. Loại mọi màn có tác dụng phụ khi mở
    // (đánh dấu đã đọc, đếm lượt xem brief, gọi API ngoài, tải file) — xem bài học tải trước storefront 15/12.
    if (HTMLScriptElement.supports?.('speculationrules') && !cfg.noPrefetch) {
        const not = ['*/chat*', '*/notifications*', '*/kol-tiktok*', '*/briefs*', '*/marketing/social*', '/seller/marketing', '/seller/marketing/x/*', '/seller/marketing/connected*',
            '*/connectors/oauth*', '*/marketplace-labels*', '*export*', '*/print*', '*template*', '*/errors*', '*/files/*', '*/media3d*', '*/command-center/data*', '*/logout*', '*demo-toggle*'];
        const rules = { prefetch: [{ where: { and: [
            { href_matches: { pathname: '/' + (cfg.portal || 'admin') + '/*' } },
            { selector_matches: '.p-side-sub, .p-side-item, .p-tab, .p-crumb, main table a, [data-sb-pager] a, [data-list-back]' },
            { not: { selector_matches: '[target], [download], [data-no-prefetch], [onclick]' } },
            ...not.map((p) => ({ not: { href_matches: { pathname: p } } })),
        ] }, eagerness: 'moderate' }] };
        document.head.appendChild(Object.assign(document.createElement('script'), { type: 'speculationrules', textContent: JSON.stringify(rules) }));
    }

    const run = () => { setupSticky(); setupCopy(); setupBack(); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(run, 30)); else setTimeout(run, 30);
    window.portalUx = { refresh: run };
})();
