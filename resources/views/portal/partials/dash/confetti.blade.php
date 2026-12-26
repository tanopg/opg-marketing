{{-- Pháo giấy CSS khi đạt mốc (vd đơn đầu tiên hôm nay) — tắt khi người dùng chọn giảm chuyển động --}}
@php $__ck = 'og-confetti:'.($confettiKey ?? 'm').':'.today()->format('Ymd'); @endphp
<div class="og-confetti pointer-events-none absolute inset-0" aria-hidden="true" x-data="{ on: false }" x-init="try { on = ! localStorage.getItem(@js($__ck)); localStorage.setItem(@js($__ck), 1) } catch (e) { on = true }" x-show="on">
    @foreach(['#F5B301', '#ffffff', '#ff5c8a', '#34d399', '#60a5fa', '#F5B301', '#ffffff', '#a78bfa', '#fb923c', '#34d399', '#ffffff', '#F5B301'] as $i => $c)
        <i style="--x: {{ ($i % 2 ? 1 : -1) * (40 + ($i * 37) % 160) }}px; --y: {{ -60 - ($i * 23) % 70 }}px; --r: {{ ($i * 67) % 360 }}deg; --d: {{ ($i % 4) * 60 }}ms; background: {{ $c }}; left: {{ 18 + ($i * 7) % 60 }}%"></i>
    @endforeach
</div>
<style>
    .og-confetti i { position: absolute; top: 70%; width: 7px; height: 11px; border-radius: 2px; opacity: 0; animation: og-burst 1.6s cubic-bezier(.2,.7,.3,1) var(--d) 1 both; }
    .og-confetti i:nth-child(3n) { width: 6px; height: 6px; border-radius: 50%; }
    @keyframes og-burst { 0% { opacity: 0; transform: translate(0, 0) rotate(0) } 15% { opacity: 1 } 45% { transform: translate(calc(var(--x) * .6), var(--y)) rotate(calc(var(--r) / 2)) } 100% { opacity: 0; transform: translate(var(--x), calc(var(--y) + 90px)) rotate(var(--r)) } }
    @media (prefers-reduced-motion: reduce) { .og-confetti { display: none } }
</style>
