{{-- Biểu đồ vùng SVG (không thư viện): $vals, $labels, $color, $gid (id gradient duy nhất), $money (bool), $series2 ['nhãn' => [..]] hiện trong tooltip --}}
@php
    $A = \App\Support\DashboardStats::area($vals);
    $fmt = fn ($v) => ($money ?? true) ? \App\Support\DashboardStats::short($v) : number_format($v, 0, ',', '.');
    $tip = collect($vals)->map(fn ($v, $i) => ['d' => $labels[$i] ?? '', 'v' => ($money ?? true) ? vnd($v) : number_format($v, 0, ',', '.'),
        'x' => collect($series2 ?? [])->map(fn ($s, $l) => $l.': '.number_format($s[$i] ?? 0, 0, ',', '.'))->values()->all()])->values();
    $n = count($vals);
@endphp
<div class="relative h-56 sm:h-64 pl-12 pb-6 select-none" x-data="{ i: null, t: @js($tip), n: {{ $n }}, at(e) { const r = this.$refs.plot.getBoundingClientRect(); this.i = Math.max(0, Math.min(this.n - 1, Math.round((e.clientX - r.left) / r.width * (this.n - 1)))); } }">
    {{-- trục y --}}
    @foreach($A['ticks'] as $k => $t)
        <div class="absolute left-0 right-0 flex items-center" style="top: calc({{ $k / 3 }} * (100% - 1.5rem) - 7px)">
            <span class="w-11 pr-2 text-right text-[10.5px] text-muted tabular-nums">{{ $fmt($t) }}</span>
            <span class="flex-1 border-t border-dashed border-black/[.07]"></span>
        </div>
    @endforeach
    <div x-ref="plot" class="relative h-full" @mousemove="at($event)" @mouseleave="i = null" @touchstart.passive="at($event.touches[0])" @touchmove.passive="at($event.touches[0])">
        <svg class="absolute inset-0 w-full h-full overflow-visible" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-label="Biểu đồ {{ $n }} ngày" role="img">
            <defs><linearGradient id="{{ $gid }}" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="{{ $color }}" stop-opacity=".32"/><stop offset="1" stop-color="{{ $color }}" stop-opacity="0"/></linearGradient></defs>
            <polygon points="{{ $A['fill'] }}" fill="url(#{{ $gid }})"/>
            <polyline points="{{ $A['line'] }}" fill="none" stroke="{{ $color }}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
        </svg>
        {{-- điểm cuối (hôm nay) --}}
        <span class="absolute w-3 h-3 -ml-1.5 -mt-1.5 rounded-full border-2 border-white shadow" style="left: {{ $A['last'][0] / 10 }}%; top: {{ $A['last'][1] / 3 }}%; background: {{ $color }}"></span>
        {{-- con trỏ + tooltip --}}
        <template x-if="i !== null">
            <div class="pointer-events-none absolute inset-y-0" :style="`left: ${i / (n - 1) * 100}%`">
                <span class="absolute inset-y-0 border-l border-black/15"></span>
                <div class="absolute top-0 z-10 -translate-y-1 rounded-lg bg-slate-900 px-2.5 py-1.5 text-[11.5px] text-white shadow-lg whitespace-nowrap" :class="i > n / 2 ? 'right-2' : 'left-2'">
                    <p class="text-white/60" x-text="t[i].d"></p><p class="font-bold" x-text="t[i].v"></p>
                    <template x-for="s in t[i].x"><p class="text-white/80" x-text="s"></p></template>
                </div>
            </div>
        </template>
    </div>
    <div class="absolute left-12 right-0 bottom-0 flex justify-between text-[10.5px] text-muted">
        <span>{{ $labels[0] ?? '' }}</span>@if($n > 4)<span class="hidden sm:inline">{{ $labels[intdiv($n, 2)] ?? '' }}</span>@endif<span>{{ $labels[$n - 1] ?? '' }}</span>
    </div>
</div>
