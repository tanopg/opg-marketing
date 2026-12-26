{{-- Khung đầu trang chi tiết: $title, $kicker (dòng nhỏ trên tiêu đề), $image, $square, $pills [[nhãn, màu]], $facts [[nhãn, giá trị, icon?]], $gallery [url], $steps (Steps), $recent ['label','group','href'] cho ⌘K; nút thao tác lấy từ @section('actions') --}}
<div class="p-hero mb-5" @isset($recent) data-recent-record='@json($recent)' @endisset x-data="{ zoom: null }">
    <div class="relative px-5 pt-5 pb-4 flex flex-wrap items-start gap-x-5 gap-y-4">
        <div class="p-hero-media {{ empty($square) ? '!rounded-full' : '' }}">
            @if(! empty($image))<img src="{{ $image }}" alt="" class="w-full h-full object-cover">
            @elseif(! empty($icon))<span class="grid place-items-center w-full h-full text-white" style="background: linear-gradient(135deg, var(--mod), color-mix(in srgb, var(--mod) 60%, #F5B301))"><x-portal.icon :name="$icon" class="w-8 h-8"/></span>
            @else @include('portal.partials.avatar', ['name' => $title, 'size' => 76, 'square' => ! empty($square)])@endif
        </div>
        <div class="min-w-0 flex-1 basis-[280px]">
            @if(! empty($kicker))<p class="flex items-center gap-1.5 text-[12px] font-semibold uppercase tracking-wide" style="color: color-mix(in srgb, var(--mod) 80%, var(--p-contrast))"><x-portal.icon name="{{ $kickerIcon ?? 'file' }}" class="w-3.5 h-3.5"/>{{ $kicker }}</p>@endif
            <h1 class="mt-0.5 text-[24px] leading-8 font-extrabold tracking-[-.02em] text-[#14161a] break-words">{{ $title }}</h1>
            @if(! empty($pills) || ! empty($facts))
                <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    @foreach($pills ?? [] as [$pl, $pc])<span class="p-tag-{{ $pc }}">{{ $pl }}</span>@endforeach
                    @foreach($facts ?? [] as $f)
                        <span class="p-hero-chip" title="{{ $f[0] }}: {{ $f[1] }}">@if(! empty($f[2]))<x-portal.icon :name="$f[2]" class="w-3.5 h-3.5 text-muted shrink-0"/>@endif<span class="text-muted">{{ $f[0] }}</span><b>{{ $f[1] }}</b></span>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2 ml-auto">@yield('actions')</div>
    </div>
    @if(! empty($gallery) && count($gallery) > 1)
        <div class="relative px-5 pb-4 flex items-center gap-2 overflow-x-auto [scrollbar-width:thin]">
            @foreach($gallery as $g)<img src="{{ $g }}" alt="" loading="lazy" class="p-gallery-img shrink-0" @click="zoom = @js($g)">@endforeach
            <span class="text-[12px] text-muted whitespace-nowrap ml-1">{{ count($gallery) }} ảnh</span>
        </div>
        <div x-show="zoom" x-cloak x-transition.opacity @click="zoom = null" @keydown.escape.window="zoom = null" class="fixed inset-0 z-[70] bg-black/70 backdrop-blur-sm grid place-items-center p-6 cursor-zoom-out"><img :src="zoom" alt="" class="max-w-[min(900px,92vw)] max-h-[86vh] rounded-2xl shadow-flyout"></div>
    @endif
    @if(! empty($steps))
        <div class="relative px-5 pt-4 pb-4 border-t border-line overflow-x-auto">
            <div class="p-steps min-w-[520px]" style="--n: {{ count($steps) }}">
                @foreach($steps as $s)
                    <div class="p-step is-{{ $s['state'] }}">
                        <span class="p-step-dot">@if($s['state'] === 'done')<x-portal.icon name="check" class="w-4 h-4"/>@elseif($s['state'] === 'bad')<x-portal.icon name="x" class="w-4 h-4"/>@else{{ $loop->iteration }}@endif</span>
                        <p class="p-step-label">{{ $s['label'] }}</p>
                        <p class="p-step-date">{{ $s['date'] ? \Illuminate\Support\Carbon::parse($s['date'])->timezone(config('app.timezone'))->format('d-m-Y H:i') : '—' }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
