{{-- Dải chào trang chủ: $grad (CSS gradient), $hello, $line (HTML), $buttons [[nhãn, href, 'y'|'g']], $aside (HTML tuỳ chọn), $confetti (bool) --}}
<section class="relative overflow-hidden rounded-2xl px-5 py-5 sm:px-6 text-white shadow-[0_18px_40px_-24px_rgba(16,30,60,.55)]" style="background: {{ $grad }}">
    <svg class="pointer-events-none absolute -right-10 -top-16 w-72 h-72 opacity-15" viewBox="0 0 200 200" aria-hidden="true"><circle cx="100" cy="100" r="80" fill="none" stroke="#fff" stroke-width="22"/><circle cx="160" cy="170" r="30" fill="#fff"/></svg>
    @if(! empty($confetti))@include('portal.partials.dash.confetti')@endif
    <div class="relative grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
        <div class="min-w-0">
            <p class="text-[12px] font-medium uppercase tracking-wider text-white/70">{{ now()->locale('vi')->isoFormat('dddd, DD/MM/YYYY') }}</p>
            <h2 class="mt-1 text-[22px] sm:text-[24px] font-extrabold leading-tight tracking-tight">{{ $hello }}</h2>
            <p class="mt-1.5 text-[14px] text-white/90 max-w-[70ch]">{!! $line !!}</p>
            @isset($aside)<div class="mt-3">{!! $aside !!}</div>@endisset
        </div>
        @if(! empty($buttons))
            <div class="flex flex-wrap gap-2">
                @foreach($buttons as [$l, $href, $style])
                    <a href="{{ $href }}" class="inline-flex items-center gap-1.5 h-10 px-4 rounded-xl text-[13px] font-bold whitespace-nowrap transition {{ $style === 'y' ? 'bg-accent text-[#1a1300] hover:brightness-105 shadow-sm' : 'bg-white/15 text-white hover:bg-white/25 ring-1 ring-white/25' }}">{{ $l }}@if($style === 'y')<span aria-hidden="true">→</span>@endif</a>
                @endforeach
            </div>
        @endif
    </div>
</section>
