/**
 * Gợi ý còn nội dung cuộn ngang : mọi bảng / vùng cuộn ngang trong portal — còn phần bên phải (hoặc bên trái)
 * chưa thấy thì hiện dải gradient nhấp nháy ở mép đó; cuộn tới đầu / cuối hoặc vừa khung thì tự ẩn. Không đổi bố cục: chèn 1 phần tử
 * sticky cao 0 rộng 0 vào đầu vùng cuộn (trong flex / grid thì đặt absolute). Màu theo --mod của khu vực. Giảm chuyển động → không nhấp nháy.
 * Bỏ qua: data-scroll-hint="off".
 */
(() => {
    const W = 46;
    const css = `
.sh-box{position:sticky;left:0;top:0;width:0;height:0;z-index:15;pointer-events:none;display:block;margin:0!important;padding:0!important;flex:none!important}
.sh-g{position:absolute;top:0;width:${W}px;opacity:0;transition:opacity .25s;pointer-events:none}
.sh-g.on{opacity:1;animation:shPulse 1.6s ease-in-out infinite}
.sh-l{left:0;background:linear-gradient(to right,color-mix(in srgb,var(--mod,#1070B6) 70%,transparent),transparent)}
.sh-r{background:linear-gradient(to left,color-mix(in srgb,var(--mod,#1070B6) 70%,transparent),transparent)}
.sh-g::after{content:'';position:absolute;top:50%;width:7px;height:7px;margin-top:-4px;border:solid color-mix(in srgb,var(--mod,#1070B6) 80%,#000);border-width:0 2px 2px 0;opacity:.75}
.sh-l::after{left:9px;transform:rotate(135deg)}
.sh-r::after{right:9px;transform:rotate(-45deg)}
.sh-g.tall::after{top:min(50%,160px)}
@keyframes shPulse{0%,100%{opacity:.5}50%{opacity:1}}
@media (prefers-reduced-motion:reduce){.sh-g.on{animation:none;opacity:.8}}`;
    const st = document.createElement('style');
    st.textContent = css;
    document.head.appendChild(st);

    const seen = new WeakSet();
    const ro = 'ResizeObserver' in window ? new ResizeObserver((es) => es.forEach((e) => (e.target.__sh || e.target.parentElement?.__sh)?.())) : null;

    function attach(el) {
        if (seen.has(el) || el.dataset.scrollHint === 'off' || el.closest('[data-scroll-hint="off"]') || el.closest('.p-sidebar, aside')) return;
        seen.add(el);
        const box = document.createElement('span');
        box.className = 'sh-box';
        box.setAttribute('aria-hidden', 'true');
        const l = document.createElement('span'); l.className = 'sh-g sh-l';
        const r = document.createElement('span'); r.className = 'sh-g sh-r';
        box.append(l, r);
        const disp = getComputedStyle(el).display;
        if (/flex|grid/.test(disp)) { // trong flex / grid: không làm 1 ô / 1 khoảng gap thừa
            box.style.position = 'absolute';
            if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
        }
        el.prepend(box);
        let raf = 0;
        const update = () => {
            raf = 0;
            // đo bề rộng nội dung THẬT (con nằm trong luồng) — bỏ qua phần tử absolute / fixed (menu chọn cột, popover, chính dải gợi ý)
            // vì chúng làm scrollWidth phình ra dù không có gì để cuộn (thanh tab báo nhầm, mở "Cột hiển thị" thì bảng báo nhầm)
            const er = el.getBoundingClientRect();
            let right = 0;
            for (const c of el.children) {
                if (c === box || /absolute|fixed/.test(getComputedStyle(c).position)) continue;
                right = Math.max(right, c.getBoundingClientRect().right - er.left - el.clientLeft + el.scrollLeft);
            }
            const max = Math.min(el.scrollWidth, Math.ceil(right)) - el.clientWidth;
            const h = el.clientHeight;
            const abs = box.style.position === 'absolute';
            const x = abs ? el.scrollLeft : 0; // absolute trong vùng cuộn thì trôi theo nội dung → bù lại
            l.style.height = r.style.height = h + 'px';
            l.style.left = x + 'px';
            r.style.left = (x + el.clientWidth - W) + 'px';
            l.classList.toggle('tall', h > 320); r.classList.toggle('tall', h > 320);
            l.classList.toggle('on', max > 2 && el.scrollLeft > 2);
            r.classList.toggle('on', max > 2 && el.scrollLeft < max - 2);
        };
        el.__sh = () => { if (!raf) raf = requestAnimationFrame(update); };
        el.addEventListener('scroll', el.__sh, { passive: true });
        ro && ro.observe(el);
        if (ro && el.lastElementChild && el.lastElementChild !== box) ro.observe(el.lastElementChild); // nội dung đổi rộng (thêm cột) → tính lại
        update();
    }

    function scan(root = document) {
        const cands = new Set(root.querySelectorAll('.overflow-x-auto,.overflow-auto,.overflow-x-scroll,[data-scroll-hint]'));
        root.querySelectorAll('table').forEach((t) => {
            for (let p = t.parentElement, i = 0; p && i < 4; p = p.parentElement, i++) {
                const ox = getComputedStyle(p).overflowX;
                if (ox === 'auto' || ox === 'scroll') { cands.add(p); break; }
            }
        });
        cands.forEach((el) => {
            const ox = getComputedStyle(el).overflowX;
            if (ox === 'auto' || ox === 'scroll') attach(el);
        });
    }

    let t = 0;
    const later = () => { clearTimeout(t); t = setTimeout(() => scan(), 250); };
    const start = () => {
        scan();
        new MutationObserver(later).observe(document.body, { childList: true, subtree: true });
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
