import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import './portal-form';
import './portal-cmd';
import './portal-ui';
import './nice-select';
import './nice-file';

window.Alpine = Alpine;
window.Chart = Chart;

// Biểu đồ khai báo bằng data-attribute: <canvas data-chart='{"type":"line",...}'>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('canvas[data-chart]').forEach((el) => {
        const cfg = JSON.parse(el.dataset.chart);
        cfg.options = Object.assign({ responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { family: 'Be Vietnam Pro' } } } } }, cfg.options || {});
        new Chart(el, cfg);
    });
});

window.copyText = (text, msg = 'Đã sao chép') => {
    navigator.clipboard?.writeText(text);
    window.dispatchEvent(new CustomEvent('toast', { detail: msg }));
};

Alpine.start();
