@php use App\Models\Kol\KolProduct; $fu = $table->facetUrl(); $h = fn ($k, $cls = null) => ['t' => $table, 'col' => $table->col($k), 'facetUrl' => $fu, 'thClass' => $cls]; @endphp
@extends('portal.layout', ['title' => 'SP affiliate TikTok', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'SP affiliate' => null], 'portal' => $pr])

{{-- SP TikTok trong affiliate — hoa hồng mặc định / sàn / trần (1/100 %), giá vốn mẫu, ghép SP hệ thống bằng mã SP --}}
@section('content')
@include('portal.kolb._nav')
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">@include('portal.partials.hidden-query', ['only' => ['cf', 'sort', 'dir', 'per_page', 'shop']])
    <div class="flex-1 min-w-[220px]"><label class="p-label">Tên / id SP TikTok</label><input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm…"></div>
    <button class="p-btn-primary">Tìm kiếm</button>
    @if(request()->hasAny(['q', 'cf', 'sort']))<a href="{{ route($pr.'.kolb.products', array_filter(['shop' => $shop])) }}" class="text-muted hover:text-danger h-9 inline-flex items-center">Xoá lọc</a>@endif
</form>
<div class="p-card">
    @include('portal.partials.col-chips', ['t' => $table])
    <div class="overflow-x-auto"><table class="p-table" x-data="tableTools('{{ $pr }}/kol-products')"><thead><tr>
        <th data-col="img" data-label="Ảnh">Ảnh</th>
        @include('portal.partials.col-head', $h('name'))
        @include('portal.partials.col-head', $h('kol_shop_id'))
        @include('portal.partials.col-head', $h('price', 'text-right'))
        @include('portal.partials.col-head', $h('default_rate', 'text-right'))
        <th class="text-right" data-col="range" data-label="Sàn – trần">Sàn – trần</th>
        @include('portal.partials.col-head', $h('sample_cost', 'text-right'))
        @include('portal.partials.col-head', $h('on_sale'))
        @include('portal.partials.col-head', $h('linked'))
        @include('portal.partials.col-head', $h('samples_count', 'text-right'))
        @include('portal.partials.col-head', $h('updated_at'))
    </tr></thead>
    <tbody>@forelse($products as $p)
        <tr>
            <td>@if($p->image_url)<button type="button" data-media="kol-products" data-src="{{ $p->image_url }}" data-type="image" data-name="{{ $p->name }}"><img src="{{ $p->image_url }}" alt="" loading="lazy" class="w-10 h-10 rounded object-cover"></button>@endif</td>
            <td class="text-sm max-w-[360px]">{{ $p->name }}<div class="text-xs text-muted font-mono">{{ $p->tiktok_product_id }}</div>
                @if($canManage)<details class="mt-1"><summary class="text-xs text-brand cursor-pointer">Sửa hoa hồng / giá vốn mẫu / ghép SP</summary>
                    <form method="POST" action="{{ route($pr.'.kolb.products.update', $p) }}" class="grid grid-cols-4 gap-1 mt-1 items-end" onsubmit="return confirm('Lưu cấu hình hoa hồng của SP này?')">@csrf
                        <label class="text-[11px] text-muted">Mặc định %<input name="default_rate" value="{{ $p->default_rate !== null ? $p->default_rate / 100 : '' }}" class="p-input h-8"></label>
                        <label class="text-[11px] text-muted">Sàn %<input name="min_rate" value="{{ $p->min_rate !== null ? $p->min_rate / 100 : '' }}" class="p-input h-8"></label>
                        <label class="text-[11px] text-muted">Trần %<input name="max_rate" value="{{ $p->max_rate !== null ? $p->max_rate / 100 : '' }}" class="p-input h-8"></label>
                        <label class="text-[11px] text-muted">Giá vốn mẫu<input name="sample_cost" type="number" min="0" value="{{ $p->sample_cost }}" class="p-input h-8"></label>
                        <label class="text-[11px] text-muted col-span-4">Mã SP hệ thống (để trống = chưa ghép)<input name="product_code" value="{{ $p->product?->code }}" class="p-input h-8"></label>
                        <button class="p-btn-default h-8 col-span-4">Lưu</button></form></details>@endif</td>
            <td class="text-xs">{{ $p->shop?->label() }}</td>
            <td class="text-right tabular-nums">{{ vnd($p->price) }}</td>
            <td class="text-right tabular-nums">{{ KolProduct::rate($p->default_rate) }}</td>
            <td class="text-right tabular-nums text-xs">{{ $p->min_rate || $p->max_rate ? KolProduct::rate($p->min_rate).' – '.KolProduct::rate($p->max_rate) : '—' }}</td>
            <td class="text-right tabular-nums">{{ $p->sample_cost ? vnd($p->sample_cost) : '—' }}</td>
            <td>{!! $p->on_sale ? '<span class="p-tag-green">Đang bán</span>' : '<span class="p-tag-gray">Ngừng</span>' !!}</td>
            <td class="text-xs">@if($p->product)<a href="{{ route('portal.crud.show', ['admin', 'products', $p->product_id]) }}" class="text-brand hover:underline">{{ \Illuminate\Support\Str::limit($p->product->name, 40) }}</a>@else<span class="text-muted">Chưa ghép</span>@endif</td>
            <td class="text-right tabular-nums">@if($p->samples_count)<a href="{{ route($pr.'.kolb.samples', ['product' => $p->id]) }}" class="text-brand hover:underline">{{ $p->samples_count }}</a>@endif</td>
            <td class="text-xs text-muted">{{ $p->updated_at?->format('H:i d/m/Y') }}</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 11, 'title' => 'Chưa có SP affiliate'])@endforelse</tbody>
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $products])</div>
</div>
@endsection
