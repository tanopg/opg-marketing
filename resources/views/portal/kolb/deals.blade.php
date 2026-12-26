@php use App\Models\Kol\KolDeal; $fu = $table->facetUrl(); $h = fn ($k, $cls = null) => ['t' => $table, 'col' => $table->col($k), 'facetUrl' => $fu, 'thClass' => $cls]; @endphp
@extends('portal.layout', ['title' => 'Deal KOC', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Deal' => null], 'portal' => $pr])

@section('content')
@include('portal.kolb._nav')
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">@include('portal.partials.hidden-query', ['only' => ['cf', 'sort', 'dir', 'per_page', 'shop']])
    <div class="flex-1 min-w-[220px]"><label class="p-label">Tên deal / KOC</label><input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm…"></div>
    <label class="inline-flex items-center gap-2 h-9"><input type="checkbox" name="open" value="1" @checked(request('open') === '1') onchange="this.form.submit()"> Chỉ deal đang mở</label>
    <button class="p-btn-primary">Tìm kiếm</button>
    @if(request()->hasAny(['q', 'open', 'cf', 'sort']))<a href="{{ route($pr.'.kolb.deals', array_filter(['shop' => $shop])) }}" class="text-muted hover:text-danger h-9 inline-flex items-center">Xoá lọc</a>@endif
</form>
<div class="p-card">
    @include('portal.partials.col-chips', ['t' => $table])
    <div class="overflow-x-auto"><table class="p-table" x-data="tableTools('{{ $pr }}/kol-deals')"><thead><tr>
        @include('portal.partials.col-head', $h('title'))
        @include('portal.partials.col-head', $h('creator.nickname'))
        @include('portal.partials.col-head', $h('kol_shop_id'))
        @include('portal.partials.col-head', $h('type'))
        @include('portal.partials.col-head', $h('stage'))
        <th data-col="commitment" data-label="Cam kết">Cam kết</th>
        @include('portal.partials.col-head', $h('delivered', 'text-right'))
        @include('portal.partials.col-head', $h('cast_amount', 'text-right'))
        <th data-col="payment" data-label="Thanh toán">Thanh toán</th>
        @include('portal.partials.col-head', $h('start_date'))
        @include('portal.partials.col-head', $h('due_date'))
        @include('portal.partials.col-head', $h('created_at'))
    </tr></thead>
    <tbody>@forelse($deals as $d)
        <tr class="hover:bg-gray-50 cursor-pointer" onclick="if (!event.target.closest('a,button')) location.href=@js(route($pr.'.kolb.deal', $d))">
            <td class="font-medium"><a href="{{ route($pr.'.kolb.deal', $d) }}" class="hover:text-brand">{{ $d->title }}</a>@if($d->package)<div class="text-xs text-muted">Gói {{ $d->package->name }}</div>@endif</td>
            <td>@include('portal.kolb._koc', ['c' => $d->creator])</td>
            <td class="text-xs">{{ $d->shop?->label() }}</td>
            <td class="text-xs">{{ KolDeal::TYPES[$d->type] ?? $d->type }}</td>
            <td>@include('portal.kolb._tag', ['value' => $d->stage, 'map' => KolDeal::STAGES, 'colors' => KolDeal::COLORS])</td>
            <td class="text-xs">{{ $d->commitmentLabel() }}</td>
            <td class="text-right tabular-nums">{{ $d->delivered }}/{{ $d->target() }}</td>
            <td class="text-right tabular-nums">{{ $d->cast_amount ? vnd($d->cast_amount) : '—' }}</td>
            <td class="text-xs">{{ KolDeal::PAYMENT[$d->payment['status'] ?? ''] ?? '' }}</td>
            <td class="text-xs text-muted">{{ $d->start_date?->format('d/m/Y') }}</td>
            <td class="text-xs {{ $d->due_date && $d->due_date->isPast() && in_array($d->stage, KolDeal::OPEN, true) ? 'text-danger' : 'text-muted' }}">{{ $d->due_date?->format('d/m/Y') }}</td>
            <td class="text-xs text-muted">{{ $d->created_at?->format('H:i d/m/Y') }}</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 12, 'title' => 'Chưa có deal'])@endforelse</tbody>
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $deals])</div>
</div>
@endsection
