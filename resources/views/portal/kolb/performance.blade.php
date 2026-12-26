@php
    use App\Models\Kol\{KolContentStat, KolAdsSpend};
    $views = ['content' => 'Theo nội dung', 'creators' => 'Theo KOC', 'programs' => 'Theo chương trình', 'ads' => 'Ads theo ngày', 'lives' => 'LIVE (GMV Max)'];
    $base = array_filter(['shop' => $shop, 'from' => $from, 'to' => $to]);
    $sortLink = function (string $col, string $label, string $cls = 'text-right') {
        $cur = request('sort') === $col; $dir = $cur && request('dir') !== 'asc' ? 'asc' : 'desc';
        return '<th class="'.$cls.'"><a class="hover:text-ink '.($cur ? 'text-ink' : '').'" href="'.e(request()->fullUrlWithQuery(['sort' => $col, 'dir' => $dir, 'page' => null])).'">'.e($label).($cur ? (request('dir') === 'asc' ? ' ▲' : ' ▼') : '').'</a></th>';
    };
    $roi = fn ($g, $cost) => $cost > 0 ? number_format($g / $cost, 2, ',', '.').'×' : '—';
    $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
@endphp
@extends('portal.layout', ['title' => 'Hiệu quả & Ads', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Hiệu quả & Ads' => null], 'portal' => $pr])

{{-- đơn affiliate (GMV, hoa hồng) theo nội dung / KOC / chương trình, chi phí TikTok Ads (GMV Max) theo ngày / LIVE, ROI --}}
@section('content')
@include('portal.kolb._nav')
<div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'Đơn affiliate', 'value' => number_format((int) $sum->o, 0, ',', '.'), 'icon' => 'list'])
    @include('portal.partials.stat', ['label' => 'GMV affiliate', 'value' => vnd((int) $sum->g), 'icon' => 'money'])
    @include('portal.partials.stat', ['label' => 'Hoa hồng KOC', 'value' => vnd((int) $sum->c), 'icon' => 'money'])
    @include('portal.partials.stat', ['label' => 'Chi phí Ads', 'value' => vnd((int) $adsSum->cost), 'icon' => 'bolt'])
    @include('portal.partials.stat', ['label' => 'Doanh thu Ads', 'value' => vnd((int) $adsSum->rev), 'icon' => 'chart'])
    @include('portal.partials.stat', ['label' => 'ROAS Ads', 'value' => $roi((int) $adsSum->rev, (int) $adsSum->cost), 'icon' => 'chart'])
</div>
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">
    @if($shop)<input type="hidden" name="shop" value="{{ $shop }}">@endif<input type="hidden" name="view" value="{{ $view }}">
    <div><label class="p-label">Từ ngày</label><input type="date" name="from" value="{{ $from }}" class="p-input"></div>
    <div><label class="p-label">Đến ngày</label><input type="date" name="to" value="{{ $to }}" class="p-input"></div>
    @if($view === 'content')<div><label class="p-label">Loại nội dung</label><select name="type" class="p-input" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach(KolContentStat::CONTENT_TYPES as $t => $l)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $l }}</option>@endforeach</select></div>@endif
    <button class="p-btn-primary">Xem</button>
    <p class="text-xs text-muted ml-auto">Dữ liệu đơn {{ $d($sum->d1) }} – {{ $d($sum->d2) }} · Ads {{ $d($adsSum->d1) }} – {{ $d($adsSum->d2) }}</p>
</form>
<div class="flex flex-wrap gap-1 mb-3">@foreach($views as $v => $label)
    <a href="{{ route($pr.'.kolb.performance', $base + ['view' => $v]) }}" class="px-3 h-8 inline-flex items-center rounded-full text-sm border {{ $view === $v ? 'bg-brand text-white border-brand' : 'border-line text-muted hover:text-ink' }}">{{ $label }}</a>
@endforeach</div>
<div class="p-card">
    <div class="overflow-x-auto"><table class="p-table">
    @if($view === 'content')
        <thead><tr><th>Nội dung</th><th>Loại</th><th>KOC</th>{!! $sortLink('orders', 'Đơn') !!}{!! $sortLink('gmv', 'GMV') !!}{!! $sortLink('commission', 'Hoa hồng') !!}{!! $sortLink('ads_cost', 'Chi phí Ads') !!}<th class="text-right">ROI</th>{!! $sortLink('last_day', 'Ngày', '') !!}</tr></thead>
        <tbody>@forelse($rows as $r)@php $kc = $creatorIds[$r->kol_shop_id.'|'.mb_strtolower((string) $r->creator_username)] ?? null; $cost = $r->commission + $r->ads_cost; @endphp
            <tr><td class="font-mono text-xs">@if($r->content_id && $r->content_type === 'VIDEO')<a href="{{ 'https://www.tiktok.com/@'.$r->creator_username.'/video/'.$r->content_id }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ $r->content_id }} ↗</a>@else{{ $r->content_id ?: '—' }}@endif</td>
                <td class="text-xs">{{ KolContentStat::CONTENT_TYPES[$r->content_type] ?? $r->content_type }}</td>
                <td>@include('portal.kolb._koc', ['c' => $kc, 'fallback' => ['username' => $r->creator_username]])</td>
                <td class="text-right tabular-nums">{{ number_format((int) $r->orders, 0, ',', '.') }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->gmv) }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->commission) }}</td>
                <td class="text-right tabular-nums">{{ $r->ads_cost ? vnd((int) $r->ads_cost) : '—' }}</td><td class="text-right tabular-nums">{{ $roi((int) $r->gmv, (int) $cost) }}</td>
                <td class="text-xs text-muted whitespace-nowrap">{{ $d($r->first_day) }} – {{ $d($r->last_day) }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 9, 'title' => 'Chưa có đơn affiliate'])@endforelse</tbody>
    @elseif($view === 'creators')
        <thead><tr><th>KOC</th>{!! $sortLink('contents', 'Nội dung') !!}{!! $sortLink('orders', 'Đơn') !!}{!! $sortLink('gmv', 'GMV') !!}{!! $sortLink('commission', 'Hoa hồng') !!}<th class="text-right">GMV / hoa hồng</th>{!! $sortLink('last_day', 'Đơn gần nhất', '') !!}</tr></thead>
        <tbody>@forelse($rows as $r)@php $kc = $creatorIds[$r->kol_shop_id.'|'.mb_strtolower((string) $r->creator_username)] ?? null; @endphp
            <tr><td>@include('portal.kolb._koc', ['c' => $kc, 'fallback' => ['username' => $r->creator_username]])</td><td class="text-right tabular-nums">{{ $r->contents }}</td>
                <td class="text-right tabular-nums">{{ number_format((int) $r->orders, 0, ',', '.') }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->gmv) }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->commission) }}</td>
                <td class="text-right tabular-nums">{{ $roi((int) $r->gmv, (int) $r->commission) }}</td><td class="text-xs text-muted">{{ $d($r->last_day) }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 7, 'title' => 'Chưa có đơn affiliate'])@endforelse</tbody>
    @elseif($view === 'programs')
        <thead><tr><th>Chương trình</th><th>Mã</th>{!! $sortLink('creators', 'KOC') !!}{!! $sortLink('orders', 'Đơn') !!}{!! $sortLink('gmv', 'GMV') !!}{!! $sortLink('commission', 'Hoa hồng') !!}<th>Ngày</th></tr></thead>
        <tbody>@forelse($rows as $r)
            <tr><td>{{ KolContentStat::PROGRAMS[$r->program_type] ?? $r->program_type }}</td><td class="font-mono text-xs">{{ $r->program_id ?: '—' }}</td><td class="text-right tabular-nums">{{ $r->creators }}</td>
                <td class="text-right tabular-nums">{{ number_format((int) $r->orders, 0, ',', '.') }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->gmv) }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->commission) }}</td>
                <td class="text-xs text-muted whitespace-nowrap">{{ $d($r->first_day) }} – {{ $d($r->last_day) }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 7, 'title' => 'Chưa có dữ liệu'])@endforelse</tbody>
    @elseif($view === 'ads')
        <thead><tr>{!! $sortLink('day', 'Ngày', '') !!}{!! $sortLink('cost', 'Chi phí') !!}<th class="text-right">GMV Max video</th><th class="text-right">GMV Max LIVE</th><th class="text-right">Thẻ SP</th><th class="text-right">QC thường</th>{!! $sortLink('rev', 'Doanh thu') !!}{!! $sortLink('orders', 'Đơn') !!}<th class="text-right">ROAS</th><th class="text-right">Nội dung</th></tr></thead>
        <tbody>@forelse($rows as $r)
            <tr><td class="text-sm">{{ $d($r->day) }}</td><td class="text-right tabular-nums font-medium">{{ vnd((int) $r->cost) }}</td><td class="text-right tabular-nums text-xs">{{ vnd((int) $r->cost_item) }}</td>
                <td class="text-right tabular-nums text-xs">{{ vnd((int) $r->cost_room) }}</td><td class="text-right tabular-nums text-xs">{{ vnd((int) $r->cost_card) }}</td><td class="text-right tabular-nums text-xs">{{ vnd((int) $r->cost_ad) }}</td>
                <td class="text-right tabular-nums">{{ vnd((int) $r->rev) }}</td><td class="text-right tabular-nums">{{ number_format((int) $r->orders, 0, ',', '.') }}</td><td class="text-right tabular-nums">{{ $roi((int) $r->rev, (int) $r->cost) }}</td><td class="text-right tabular-nums">{{ $r->contents }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 10, 'title' => 'Chưa có chi phí Ads'])@endforelse</tbody>
    @else
        <thead><tr><th>Phiên LIVE</th>{!! $sortLink('launched_at', 'Bắt đầu', '') !!}<th>Thời lượng</th>{!! $sortLink('cost', 'Chi phí Ads') !!}{!! $sortLink('rev', 'Doanh thu') !!}{!! $sortLink('orders', 'Đơn') !!}<th class="text-right">ROAS</th><th>Trạng thái</th></tr></thead>
        <tbody>@forelse($rows as $r)
            <tr><td>{{ $r->name ?: '—' }}<div class="text-xs text-muted font-mono">{{ $r->room_id }}</div></td><td class="text-xs">{{ $r->launched_at?->format('H:i d/m/Y') }}</td><td class="text-xs">{{ $r->duration }}</td>
                <td class="text-right tabular-nums">{{ vnd((int) $r->cost) }}</td><td class="text-right tabular-nums">{{ vnd((int) $r->rev) }}</td><td class="text-right tabular-nums">{{ number_format((int) $r->orders, 0, ',', '.') }}</td>
                <td class="text-right tabular-nums">{{ $roi((int) $r->rev, (int) $r->cost) }}</td><td class="text-xs">{{ $r->status === 'END' ? 'Đã kết thúc' : $r->status }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 8, 'title' => 'Chưa có phiên LIVE'])@endforelse</tbody>
    @endif
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $rows])</div>
    <p class="px-4 pb-4 text-xs text-muted">ROI nội dung = GMV ÷ (hoa hồng + chi phí Ads của đúng video / LIVE đó). Chi phí Ads (GMV Max) lấy từ TikTok Ads của tài khoản quảng cáo gắn shop; tiền VND.</p>
</div>
@endsection
