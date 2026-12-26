/* Giao diện cổng: giao diện tối (nhớ trong trình duyệt), số chạy lên ở ô số liệu, màu biểu đồ theo giao diện */
const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const chartColors = () => {
    const Chart = window.Chart; if (! Chart) return;
    const dark = document.documentElement.dataset.theme === 'dark';
    Chart.defaults.color = dark ? '#97a6bd' : '#5b6270';
    Chart.defaults.borderColor = dark ? 'rgba(148,170,210,.14)' : 'rgba(15,27,45,.08)';
    Object.values(Chart.instances || {}).forEach((c) => c.update('none'));
};

window.pTheme = {
    toggle() {
        const dark = document.documentElement.dataset.theme !== 'dark';
        if (dark) document.documentElement.dataset.theme = 'dark'; else delete document.documentElement.dataset.theme;
        try { localStorage.setItem('opg-theme', dark ? 'dark' : 'light'); } catch (e) { /* trình duyệt chặn lưu: chỉ đổi trong phiên */ }
        chartColors();
        window.dispatchEvent(new CustomEvent('theme-changed', { detail: dark }));
        return dark;
    },
};

/* Số chạy lên: "1.234", "68,4 tr", "12 ★" — giữ phần chữ trước / sau, định dạng vi-VN */
const countUp = (el) => {
    const text = el.textContent;
    const m = text.match(/\d[\d.]*(,\d+)?/);
    if (! m) return;
    const dec = m[1] ? m[1].length - 1 : 0;
    const target = parseFloat(m[0].replace(/\./g, '').replace(',', '.'));
    if (! isFinite(target) || target === 0) return;
    const pre = text.slice(0, m.index); const post = text.slice(m.index + m[0].length);
    const fmt = (v) => v.toLocaleString('vi-VN', { minimumFractionDigits: dec, maximumFractionDigits: dec });
    const dur = Math.min(900, 400 + target.toString().length * 60); const t0 = performance.now();
    const step = (t) => {
        const p = Math.min(1, (t - t0) / dur); const e = 1 - Math.pow(1 - p, 3);
        el.textContent = pre + fmt(target * e) + post;
        if (p < 1) requestAnimationFrame(step); else el.textContent = text;
    };
    requestAnimationFrame(step);
};

document.addEventListener('DOMContentLoaded', () => {
    chartColors();
    if (reduce) return;
    const els = document.querySelectorAll('[data-countup]');
    if (! ('IntersectionObserver' in window)) { els.forEach(countUp); return; }
    const io = new IntersectionObserver((entries) => entries.forEach((en) => { if (en.isIntersecting) { io.unobserve(en.target); countUp(en.target); } }), { threshold: .4 });
    els.forEach((el) => io.observe(el));
});

/* Lưu bản ghi vừa xem (trang chi tiết đặt data-recent-record) cho ⌘K "Xem gần đây" — chỉ là tiện ích theo trình duyệt */
document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('[data-recent-record]');
    if (! el) return;
    try {
        const rec = JSON.parse(el.dataset.recentRecord);
        const key = 'cmd-records:' + location.pathname.split('/')[1];
        const list = JSON.parse(localStorage.getItem(key) || '[]').filter((x) => x.href !== rec.href);
        localStorage.setItem(key, JSON.stringify([rec, ...list].slice(0, 6)));
    } catch (e) { /* bỏ qua */ }
});
