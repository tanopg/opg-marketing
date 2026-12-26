{{-- Marketing › Lịch nội dung: lưới tháng, kéo bài sang ngày khác để dời (giữ giờ), bấm bài để sửa, bấm + để soạn bài cho ngày đó; ngày lễ / ngày riêng hiện trong ô --}}
@php
    use App\Support\Marketing\MarketingUi;
    $prev = $month->copy()->subMonth()->format('Y-m'); $next = $month->copy()->addMonth()->format('Y-m');
    $q = array_filter(['platform' => request('platform'), 'campaign' => request('campaign')]);
    $today = now($tz)->toDateString();
@endphp
<div class="flex flex-wrap items-center gap-2 mb-3">
    <div class="inline-flex items-center gap-1">
        <a href="{{ $url($q + ['month' => $prev]) }}" class="p-btn-default p-btn-sm !px-2"><x-portal.icon name="chevron-left" class="w-4 h-4"/></a>
        <a href="{{ $url($q) }}" class="p-btn-default p-btn-sm">Tháng này</a>
        <a href="{{ $url($q + ['month' => $next]) }}" class="p-btn-default p-btn-sm !px-2"><x-portal.icon name="chevron-right" class="w-4 h-4"/></a>
    </div>
    <p class="font-semibold text-[16px] ml-1">Tháng {{ $month->format('n / Y') }}</p>
    <form method="GET" class="ml-auto flex flex-wrap gap-2"><input type="hidden" name="tab" value="calendar"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        <select name="platform" class="p-input h-8 text-[13px] !w-auto" onchange="this.form.submit()"><option value="">Mọi kênh</option>@foreach(MarketingUi::POST_PLATFORMS as $p)<option value="{{ $p }}" @selected(request('platform') === $p)>{{ MarketingUi::platform($p)['label'] }}</option>@endforeach</select>
        <select name="campaign" class="p-input h-8 text-[13px] max-w-[220px] !w-auto" onchange="this.form.submit()"><option value="">Mọi chiến dịch</option>@foreach($campaignList as $c)<option value="{{ $c['id'] }}" @selected((int) request('campaign') === $c['id'])>{{ $c['name'] }}</option>@endforeach</select>
    </form>
</div>
<p class="text-[12px] text-muted mb-2">Kéo một bài sang ngày khác để dời hạn đăng (giữ nguyên giờ). Bài đã lên lịch đăng thì đổi giờ trong ngăn sửa bài.</p>

<div class="p-card overflow-hidden">
    <div class="grid grid-cols-7 border-b border-line bg-black/[.02] text-[12px] font-semibold text-muted">
        @foreach(['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'] as $w)<div class="px-2 py-2">{{ $w }}</div>@endforeach
    </div>
    <div class="grid grid-cols-7">
        @for($d = $from->copy(); $d->lte($to); $d->addDay())
            @php $key = $d->toDateString(); $items = $days[$key]['items'] ?? []; $out = $d->month !== $month->month; @endphp
            <div class="group min-h-[118px] border-b border-r border-line p-1.5 relative transition-colors {{ $out ? 'bg-black/[.02]' : '' }}"
                 :class="drag && drag.date !== '{{ $key }}' ? 'hover:bg-[#EFF8FF]' : ''"
                 @dragover.prevent @drop.prevent="drop('{{ $key }}')">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[12px] font-semibold w-6 h-6 grid place-items-center rounded-full {{ $key === $today ? 'bg-brand text-white' : ($out ? 'text-muted' : '') }}">{{ $d->day }}</span>
                    <button type="button" title="Soạn bài cho ngày này" class="opacity-0 group-hover:opacity-100 p-btn-ghost p-btn-sm !h-6 !px-1" @click="openNew({ due_date: '{{ $key }}' })"><x-portal.icon name="plus" class="w-3.5 h-3.5"/></button>
                </div>
                @foreach($seasons[$key] ?? [] as $s)<p class="text-[10.5px] text-[#B54708] truncate mb-0.5" title="{{ $s['name'] ?? '' }}">★ {{ $s['name'] ?? '' }}</p>@endforeach
                <div class="space-y-1">
                    @foreach(array_slice($items, 0, 5) as $it)
                        @php $st = $it['lifecycle']['state'] ?? 'draft'; $p = MarketingUi::platform($it['body']['platform'] ?? null); @endphp
                        <button type="button" draggable="true" @dragstart="drag = { id: {{ $it['id'] }}, date: '{{ $key }}' }" @dragend="setTimeout(() => drag = null, 50)" @click="openItem({{ $it['id'] }})"
                                title="{{ $it['title'] }} — {{ MarketingUi::tag(MarketingUi::LIFECYCLE, $st)[0] }}"
                                class="w-full text-left flex items-center gap-1 rounded-md px-1 py-0.5 text-[11.5px] bg-white border border-line hover:border-brand cursor-grab active:cursor-grabbing {{ in_array($st, ['sent', 'posted_manually'], true) ? 'opacity-70' : '' }}"
                                style="border-left: 3px solid {{ $p['color'] }}">
                            {!! \App\Support\BrandIcon::img($it['body']['platform'] ?? null, 12) !!}
                            <span class="text-muted tabular-nums shrink-0">{{ $it['due_at'] ? $dt($it['due_at'], 'H:i') : '' }}</span>
                            <span class="truncate">{{ preg_replace('/^Ngày \d+ · [^:]+:\s*/u', '', $it['title']) }}</span>
                            @if($st === 'pending')<span class="ml-auto w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>@elseif(in_array($st, ['sent', 'posted_manually'], true))<span class="ml-auto text-[#16a34a] shrink-0">✓</span>@elseif($st === 'failed')<span class="ml-auto text-danger shrink-0">!</span>@endif
                        </button>
                    @endforeach
                    @if(count($items) > 5)<a href="{{ route($pr.'.mkt', ['tab' => 'items', 'due_from' => $key, 'due_to' => $key]) }}" class="block text-[11px] text-brand px-1">+{{ count($items) - 5 }} bài nữa</a>@endif
                </div>
            </div>
        @endfor
    </div>
</div>
<div class="flex flex-wrap gap-3 mt-2 text-[11.5px] text-muted">
    @foreach(MarketingUi::POST_PLATFORMS as $p)<span class="inline-flex items-center gap-1">@if(MarketingUi::platform($p)['icon']){!! \App\Support\BrandIcon::img($p, 12) !!}@else<span class="w-2.5 h-2.5 rounded-sm" style="background: {{ MarketingUi::platform($p)['color'] }}"></span>@endif{{ MarketingUi::platform($p)['label'] }}</span>@endforeach
    <span class="inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Chờ duyệt</span><span>✓ Đã đăng</span><span class="text-danger">! Lỗi</span>
</div>
