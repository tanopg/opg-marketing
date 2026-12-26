@php use App\Models\Kol\{KolSample, KolProduct}; $fu = $table->facetUrl(); $h = fn ($k, $cls = null) => ['t' => $table, 'col' => $table->col($k), 'facetUrl' => $fu, 'thClass' => $cls]; @endphp
@extends('portal.layout', ['title' => 'Mẫu TikTok', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Mẫu TikTok' => null], 'portal' => $pr])

{{-- đơn xin mẫu miễn phí của KOC trên TikTok (sample application) — duyệt / từ chối làm ở bước 2 --}}
@section('content')
@include('portal.kolb._nav')
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">@include('portal.partials.hidden-query', ['only' => ['cf', 'sort', 'dir', 'per_page', 'shop', 'product']])
    <div class="flex-1 min-w-[220px]"><label class="p-label">Mã đơn mẫu / KOC / sản phẩm</label><input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm…"></div>
    <label class="inline-flex items-center gap-2 h-9"><input type="checkbox" name="open" value="1" @checked(request('open') === '1') onchange="this.form.submit()"> Chỉ mẫu đang cần xử lý</label>
    @if($product)<span class="p-tag-blue">SP: {{ \Illuminate\Support\Str::limit($product->name, 40) }}</span>@endif
    <button class="p-btn-primary">Tìm kiếm</button>
    @if(request()->hasAny(['q', 'open', 'cf', 'sort', 'product']))<a href="{{ route($pr.'.kolb.samples', array_filter(['shop' => $shop])) }}" class="text-muted hover:text-danger h-9 inline-flex items-center">Xoá lọc</a>@endif
</form>
<div class="p-card">
    @include('portal.partials.col-chips', ['t' => $table])
    <div class="overflow-x-auto"><table class="p-table" x-data="tableTools('{{ $pr }}/kol-samples')"><thead><tr>
        @include('portal.partials.col-head', $h('application_id'))
        @include('portal.partials.col-head', $h('creator_name'))
        @include('portal.partials.col-head', $h('product.name'))
        <th data-col="opg" data-label="SP hệ thống">SP hệ thống</th>
        <th class="text-right" data-col="rate" data-label="Hoa hồng">Hoa hồng</th>
        @include('portal.partials.col-head', $h('kol_shop_id'))
        @include('portal.partials.col-head', $h('status'))
        <th data-col="deal" data-label="Deal">Deal</th>
        @include('portal.partials.col-head', $h('received_at'))
        @include('portal.partials.col-head', $h('created_at'))
        @include('portal.partials.col-head', $h('updated_at'))
    </tr></thead>
    <tbody>@forelse($samples as $s)@php $tr = (array) $s->tracking; @endphp
        <tr>
            <td class="font-mono text-xs">{{ $s->application_id }}</td>
            <td>@include('portal.kolb._koc', ['c' => $s->creator, 'fallback' => $tr['creator'] ?? []])
                @if(! $s->creator && isset($tr['creator']['followerCount']))<div class="text-xs text-muted">{{ number_format((int) $tr['creator']['followerCount'], 0, ',', '.') }} follower</div>@endif</td>
            <td class="text-xs max-w-[280px]">
                <div class="flex items-center gap-2">@if($s->product?->image_url)<button type="button" data-media="kol-samples" data-src="{{ $s->product->image_url }}" data-type="image" data-name="{{ $s->productTitle() }}" class="shrink-0"><img src="{{ $s->product->image_url }}" alt="" loading="lazy" class="w-9 h-9 rounded object-cover"></button>@endif
                <span>{{ \Illuminate\Support\Str::limit($s->productTitle(), 70) }}</span></div></td>
            <td class="text-xs">@if($s->product?->product)<a href="{{ route('portal.crud.show', ['admin', 'products', $s->product->product_id]) }}" class="text-brand hover:underline">{{ \Illuminate\Support\Str::limit($s->product->product->name, 30) }}</a>@endif</td>
            <td class="text-right text-xs">{{ isset($tr['commissionRate']) ? rtrim(rtrim((string) $tr['commissionRate'], '0'), '.').'%' : '' }}</td>
            <td class="text-xs">{{ $s->shop?->label() }}</td>
            <td>@include('portal.kolb._tag', ['value' => $s->status, 'map' => KolSample::STATUSES, 'colors' => KolSample::COLORS])
                @if(! empty($tr['trackingNumber']))<div class="text-xs text-muted">Vận đơn {{ $tr['trackingNumber'] }}</div>@endif
                @if($s->status === 'PENDING' && $canManage && in_array($s->kol_shop_id, $liveShops))
                    <div class="flex flex-wrap gap-1 mt-1">
                        @if(($tr['isApprovable'] ?? null) !== false)<form method="POST" action="{{ route($pr.'.kolb.review', $s) }}" onsubmit="return confirm('Duyệt gửi mẫu cho KOC này trên TikTok?')">@csrf<input type="hidden" name="decision" value="APPROVE"><button class="p-btn-primary h-7 text-xs">Duyệt</button></form>
                        @else<span class="text-xs text-danger">TikTok không cho duyệt{{ ($tr['disapprovableReasons'] ?? []) ? ': '.implode(', ', $tr['disapprovableReasons']) : '' }}</span>@endif
                        <form method="POST" action="{{ route($pr.'.kolb.review', $s) }}" class="flex gap-1" onsubmit="return confirm('Từ chối yêu cầu mẫu này trên TikTok?')">@csrf<input type="hidden" name="decision" value="REJECT">
                            <select name="reason" class="p-input h-7 text-xs w-28" required><option value="">Lý do…</option>@foreach(\App\Support\Kol\KolRules::SAMPLE_REJECT_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                            <button class="p-btn-default h-7 text-xs">Từ chối</button></form>
                    </div>
                    @if(! empty($tr['approveExpiresAt']))<div class="text-[11px] text-muted">Hạn duyệt {{ \Illuminate\Support\Carbon::createFromTimestamp((int) $tr['approveExpiresAt'], config('app.timezone'))->format('H:i d/m') }}</div>@endif
                @endif</td>
            <td class="text-xs">@if($s->deal)<a href="{{ route($pr.'.kolb.deal', $s->deal) }}" class="text-brand hover:underline">{{ \Illuminate\Support\Str::limit($s->deal->title, 30) }}</a>@endif</td>
            <td class="text-xs text-muted">{{ $s->received_at?->format('d/m/Y') }}</td>
            <td class="text-xs text-muted">{{ $s->created_at?->format('H:i d/m/Y') }}</td>
            <td class="text-xs text-muted">{{ $s->updated_at?->format('H:i d/m/Y') }}</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 11, 'title' => 'Chưa có đơn mẫu'])@endforelse</tbody>
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $samples])</div>
</div>
@endsection
