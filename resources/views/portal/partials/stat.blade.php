{{-- Ô số liệu: $label, $value, $accent (kiểu cũ) | $color, $icon, $spark (mảng số 14 ngày), $delta (% hôm nay so với hôm qua), $today, $href (bấm để lọc), $active, $sub (HTML), $invert --}}
@php
    // màu ô số liệu: accent kiểu cũ (border-t-ok / warn / danger / navy / [#hex]) → --st; không truyền thì theo màu khu vực (--mod)
    $acc = $accent ?? null;
    $st = $acc ? (['border-t-ok' => '#16a34a', 'border-t-warn' => '#d97706', 'border-t-danger' => '#e11d48', 'border-t-navy' => '#1070B6', 'border-t-brand' => '#1070B6'][$acc] ?? (preg_match('/#[0-9a-fA-F]{3,8}/', $acc, $hx) ? $hx[0] : null)) : null;
    $st = $color ?? $st;
    $link = $href ?? null;
    $d = $delta ?? null;
    $hasSpark = ! empty($spark) && count($spark) > 1;
    $good = $d === null ? null : (($invert ?? false) ? $d <= 0 : $d >= 0);
    $pts = $hasSpark ? \App\Support\DashboardStats::spark($spark, 96, 32) : null;
@endphp
<{{ $link ? 'a' : 'div' }} @if($link) href="{{ $link }}" @endif class="p-stat {{ $link ? 'p-stat-link' : '' }} {{ ! empty($active) ? 'is-active' : '' }}" @if($st) style="--st: {{ $st }}" @endif>
    <div class="flex items-start justify-between gap-2">
        <p class="text-[13px] font-medium text-muted leading-5">{{ $label }}</p>
        @if(isset($icon) || $hasSpark)<span class="p-stat-ic {{ $iconBg ?? '' }}"><x-portal.icon :name="$icon ?? 'chart'" class="w-4 h-4"/></span>@endif
    </div>
    <p class="mt-1.5 text-[24px] leading-8 font-extrabold tracking-[-.02em] text-ink tabular-nums" data-countup>{{ $value }}</p>
    @if($hasSpark)
        <div class="mt-1 flex items-center gap-1.5 text-[12px] pr-[100px]">
            @if($d === null)<span class="font-semibold" style="color: var(--st, var(--mod))">mới</span>
            @elseif($d == 0)<span class="font-semibold text-muted">— 0%</span>
            @else<span class="font-bold whitespace-nowrap {{ $good ? 'text-[#16a34a]' : 'text-[#e11d48]' }}">{{ $d > 0 ? '▲' : '▼' }} {{ number_format(abs($d), 0, ',', '.') }}%</span>@endif
            <span class="text-muted truncate" title="Phát sinh hôm nay so với hôm qua">hôm nay{{ isset($today) && $today !== null && empty($money) ? ' +'.number_format($today, 0, ',', '.') : '' }}</span>
        </div>
        <svg class="p-stat-spark" viewBox="0 0 96 32" preserveAspectRatio="none" aria-hidden="true">
            <polygon points="0,32 {{ $pts }} 96,32" fill="currentColor" opacity=".12"/>
            <polyline points="{{ $pts }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
        </svg>
    @endif
    @if(! empty($sub))<p class="mt-1 text-xs text-muted {{ $hasSpark ? 'pr-[100px]' : '' }}">{!! $sub !!}</p>@endif
</{{ $link ? 'a' : 'div' }}>
