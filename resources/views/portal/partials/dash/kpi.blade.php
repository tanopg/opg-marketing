{{-- Thẻ KPI: $label, $value, $color, $icon, $delta (?float, %), $deltaLabel, $spark (array số), $sub (HTML), $href, $invert (giảm là tốt) --}}
@php
    $d = $delta ?? null;
    $good = $d === null ? null : (($invert ?? false) ? $d <= 0 : $d >= 0);
@endphp
<a @isset($href) href="{{ $href }}" @endisset class="group relative block overflow-hidden rounded-2xl border border-line bg-white p-3.5 sm:p-4 transition hover:-translate-y-0.5 hover:shadow-[0_12px_28px_-18px_rgba(16,30,60,.45)]">
    <div class="flex items-center gap-2 text-[12.5px] text-muted">
        <span class="grid place-items-center w-7 h-7 shrink-0 rounded-lg text-white" style="background: {{ $color }}"><x-portal.icon :name="$icon ?? 'chart'" class="w-4 h-4"/></span>
        <span class="truncate">{{ $label }}</span>
    </div>
    <p class="mt-2 text-[22px] sm:text-[26px] font-extrabold tracking-tight leading-none whitespace-nowrap text-ink tabular-nums" data-countup>{{ $value }}</p>
    <div class="mt-1.5 flex items-center gap-1.5 text-[12px] sm:pr-20">
        @if($d === null)<span class="font-semibold text-muted">mới</span>
        @elseif($d == 0)<span class="font-semibold text-muted">— 0%</span>
        @else<span class="font-bold whitespace-nowrap {{ $good ? 'text-green-600' : 'text-rose-600' }}">{{ $d > 0 ? '▲' : '▼' }} {{ number_format(abs($d), 1, ',', '.') }}%</span>@endif
        <span class="text-muted truncate">{{ $deltaLabel ?? 'so với kỳ trước' }}</span>
    </div>
    @isset($sub)<p class="mt-1 text-[11.5px] text-muted leading-snug pr-1">{!! $sub !!}</p>@endisset
    @if(! empty($spark))
        <svg class="block mt-2 w-full h-6 sm:absolute sm:mt-0 sm:right-3 sm:top-12 sm:w-[76px] sm:h-[28px]" viewBox="0 0 80 28" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ \App\Support\DashboardStats::spark($spark) }}" fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>
    @endif
</a>
