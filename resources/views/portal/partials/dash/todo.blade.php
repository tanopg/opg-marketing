{{-- "Việc cần làm": $todos [['label', 'count', 'href', 'color', 'icon', 'cta', 'hint'?]] — chỉ hiện việc > 0, hết việc thì hiện "Đã xong hết" --}}
@php $open = collect($todos)->filter(fn ($t) => ! empty($t['count']))->values(); @endphp
<div class="rounded-2xl border border-line bg-white p-4 flex flex-col">
    <div class="flex items-center justify-between mb-1">
        <p class="font-bold text-[15px]">Việc cần làm</p>
        @if($open->isNotEmpty())<span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-[11.5px] font-bold text-amber-700">{{ $open->count() }} đầu việc</span>@endif
    </div>
    @forelse($open as $t)
        <a href="{{ $t['href'] }}" class="group flex items-center gap-3 py-2.5 border-t border-line first-of-type:border-0 -mx-2 px-2 rounded-lg hover:bg-head">
            <span class="grid place-items-center w-9 h-9 shrink-0 rounded-xl text-white" style="background: {{ $t['color'] }}"><x-portal.icon :name="$t['icon']" class="w-[18px] h-[18px]"/></span>
            <span class="min-w-0 flex-1">
                <span class="block text-[13.5px] leading-snug"><b class="text-[15px] tabular-nums">{{ is_numeric($t['count']) ? number_format($t['count'], 0, ',', '.') : $t['count'] }}</b> {{ $t['label'] }}</span>
                @if(! empty($t['hint']))<span class="block text-[11.5px] text-muted truncate">{{ $t['hint'] }}</span>@endif
            </span>
            <span class="shrink-0 text-[12px] font-bold text-brand whitespace-nowrap group-hover:translate-x-0.5 transition">{{ $t['cta'] ?? 'Xem' }} →</span>
        </a>
    @empty
        <div class="flex-1 grid place-items-center py-8 text-center">
            <div>
                <span class="mx-auto grid place-items-center w-14 h-14 rounded-full bg-green-50 text-[26px]" aria-hidden="true">🎉</span>
                <p class="mt-3 font-bold text-[15px]">Đã xong hết!</p>
                <p class="text-[12.5px] text-muted">Không còn việc nào đang chờ bạn. Nghỉ tay một chút nhé.</p>
            </div>
        </div>
    @endforelse
</div>
