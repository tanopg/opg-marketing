/**
 * Menu xổ (.p-menu, [data-popover]) trong bảng / vùng cuộn bị khung cắt : khi menu hiện ra mà có tổ tiên overflow
 * auto / hidden / scroll → chuyển menu sang position: fixed, đặt sát nút (giữ căn phải nếu menu vốn căn phải), thiếu chỗ phía dưới thì
 * mở lên trên, đi theo khi cuộn / đổi cỡ; menu ẩn lại thì trả style cũ. Không đổi DOM (Alpine vẫn điều khiển x-show / @click.outside).
 */
(() => {
    const SEL = '.p-menu, [data-popover]';
    const clipped = (el) => {
        for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
            const s = getComputedStyle(p);
            if (/(auto|hidden|scroll|clip)/.test(s.overflow + s.overflowX + s.overflowY)) return true;
        }
        return false;
    };
    const live = new Set();

    function place(m) {
        const anchor = m.__phAnchor || m.parentElement;
        if (!anchor) return;
        const a = anchor.getBoundingClientRect();
        const w = m.offsetWidth, h = m.offsetHeight, vw = window.innerWidth, vh = window.innerHeight, gap = 4;
        let left = m.__phRight ? a.right - w : a.left;
        left = Math.max(8, Math.min(left, vw - w - 8));
        let top = a.bottom + gap;
        if (top + h > vh - 8 && a.top - gap - h > 8) top = a.top - gap - h; // dưới thiếu chỗ → mở lên
        // tổ tiên có transform / filter / perspective / contain → position: fixed tính theo khối đó, không theo màn hình → trừ toạ độ khối
        let cbx = 0, cby = 0;
        for (let p = m.parentElement; p && p !== document.documentElement; p = p.parentElement) {
            const s = getComputedStyle(p);
            if (s.transform !== 'none' || s.filter !== 'none' || s.perspective !== 'none' || /paint|layout|strict|content/.test(s.contain) || /transform|filter/.test(s.willChange)) {
                const r = p.getBoundingClientRect(); cbx = r.left - p.scrollLeft * 0; cby = r.top; break;
            }
        }
        m.style.left = (left - cbx) + 'px';
        m.style.top = (Math.max(8, top) - cby) + 'px';
    }

    function open(m) {
        if (live.has(m) || !clipped(m)) return;
        // neo = nút bấm ngay trước menu (thường là vậy), không thì khối chứa gần nhất có position (không dùng offsetParent — có thể là cả bảng)
        const prev = m.previousElementSibling;
        m.__phAnchor = prev && /^(BUTTON|A)$/.test(prev.tagName) ? prev : m.parentElement;
        const cs = getComputedStyle(m);
        m.__phRight = cs.right !== 'auto' && (cs.left === 'auto' || parseFloat(cs.right) <= parseFloat(cs.left));
        m.__phOld = m.getAttribute('style') || '';
        m.style.position = 'fixed';
        m.style.right = 'auto';
        m.style.bottom = 'auto';
        m.style.marginTop = '0';
        m.style.zIndex = '70';
        if (!m.style.maxHeight) m.style.maxHeight = 'min(70vh, 520px)';
        if (!m.style.overflowY) m.style.overflowY = 'auto';
        live.add(m);
        place(m);
    }

    function close(m) {
        if (!live.has(m)) return;
        live.delete(m);
        const disp = m.style.display; // Alpine x-show vừa đặt display:none → giữ
        m.setAttribute('style', m.__phOld);
        if (disp === 'none') m.style.display = 'none';
    }

    const visible = (m) => m.isConnected && getComputedStyle(m).display !== 'none' && m.offsetParent !== null || (m.isConnected && getComputedStyle(m).position === 'fixed' && getComputedStyle(m).display !== 'none');
    const check = (m) => (visible(m) ? open(m) : close(m));

    const mo = new MutationObserver((recs) => {
        for (const r of recs) {
            const t = r.target;
            if (t.nodeType === 1 && t.matches && t.matches(SEL)) check(t);
            if (r.type === 'childList') r.addedNodes.forEach((n) => n.nodeType === 1 && (n.matches?.(SEL) ? [n] : n.querySelectorAll?.(SEL) || []).forEach?.(check));
        }
    });
    const start = () => {
        mo.observe(document.body, { subtree: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'], childList: true });
        document.querySelectorAll(SEL).forEach(check);
    };
    let raf = 0;
    const reflow = () => { if (!raf) raf = requestAnimationFrame(() => { raf = 0; live.forEach((m) => (m.isConnected ? place(m) : live.delete(m))); }); };
    window.addEventListener('scroll', reflow, { passive: true, capture: true });
    window.addEventListener('resize', reflow, { passive: true });
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
