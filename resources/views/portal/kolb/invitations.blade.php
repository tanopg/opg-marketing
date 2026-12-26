@php use App\Models\Kol\{KolInvitation, KolProduct}; $fu = $table->facetUrl(); $h = fn ($k, $cls = null) => ['t' => $table, 'col' => $table->col($k), 'facetUrl' => $fu, 'thClass' => $cls]; @endphp
@extends('portal.layout', ['title' => 'Lời mời KOC', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Lời mời' => null], 'portal' => $pr])

@section('content')
@include('portal.kolb._nav')
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">@include('portal.partials.hidden-query', ['only' => ['cf', 'sort', 'dir', 'per_page', 'shop']])
    <div class="flex-1 min-w-[220px]"><label class="p-label">Tên lời mời / KOC</label><input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm…"></div>
    <button class="p-btn-primary">Tìm kiếm</button>
    @if(request()->hasAny(['q', 'cf', 'sort']))<a href="{{ route($pr.'.kolb.invitations', array_filter(['shop' => $shop])) }}" class="text-muted hover:text-danger h-9 inline-flex items-center">Xoá lọc</a>@endif
</form>
<div class="p-card">
    @include('portal.partials.col-chips', ['t' => $table])
    <div class="overflow-x-auto"><table class="p-table" x-data="tableTools('{{ $pr }}/kol-invitations')"><thead><tr>
        @include('portal.partials.col-head', $h('name'))
        @include('portal.partials.col-head', $h('creator.nickname'))
        @include('portal.partials.col-head', $h('kol_shop_id'))
        @include('portal.partials.col-head', $h('status'))
        @include('portal.partials.col-head', $h('source'))
        <th data-col="products" data-label="Sản phẩm · hoa hồng">Sản phẩm · hoa hồng</th>
        @include('portal.partials.col-head', $h('free_sample'))
        @include('portal.partials.col-head', $h('showcase_count', 'text-right'))
        <th class="text-right" data-col="deals" data-label="Deal">Deal</th>
        @include('portal.partials.col-head', $h('created_at'))
    </tr></thead>
    <tbody>@forelse($invitations as $i)
        <tr>
            <td>{{ $i->name ?: '—' }}@if($i->link)<a href="{{ $i->link }}" target="_blank" rel="noopener" class="text-xs text-brand ml-1">link ↗</a>@endif
                @if($i->error)<div class="text-xs text-danger">{{ \Illuminate\Support\Str::limit($i->error, 120) }}</div>@endif
                @if($i->target_collaboration_id)<div class="text-xs text-muted font-mono">{{ $i->target_collaboration_id }}</div>@endif</td>
            <td>@include('portal.kolb._koc', ['c' => $i->creator])</td>
            <td class="text-xs">{{ $i->shop?->label() }}</td>
            <td>@include('portal.kolb._tag', ['value' => $i->status, 'map' => KolInvitation::STATUSES, 'colors' => KolInvitation::COLORS])
                @if($i->error)<div class="text-[11px] text-muted max-w-[220px]">{{ \Illuminate\Support\Str::limit($i->error, 120) }}</div>@endif
                @if($canManage && in_array($i->kol_shop_id, $liveShops))
                    @if(in_array($i->status, ['unknown', 'sending'], true))<form method="POST" action="{{ route($pr.'.kolb.reconcile', $i) }}" class="mt-1">@csrf<button class="p-btn-default h-7 text-xs">Đối soát</button></form>@endif
                    @if($i->status === 'sent' && $i->target_collaboration_id)<form method="POST" action="{{ route($pr.'.kolb.invitation.remove', $i) }}" class="mt-1" onsubmit="return confirm('Gỡ KOC khỏi lời mời này trên TikTok? KOC sẽ không còn hưởng mức hoa hồng của lời mời.')">@csrf<button class="p-btn-default h-7 text-xs">Gỡ lời mời</button></form>@endif
                @endif</td>
            <td class="text-xs">{{ KolInvitation::SOURCES[$i->source] ?? $i->source }}</td>
            <td class="text-xs">@foreach(array_slice((array) $i->products, 0, 3) as $p)<div>{{ \Illuminate\Support\Str::limit($productNames[$p['productId'] ?? ''] ?? ($p['productId'] ?? ''), 40) }} · {{ KolProduct::rate($p['rate'] ?? null) }}</div>@endforeach
                @if(count((array) $i->products) > 3)<div class="text-muted">+{{ count($i->products) - 3 }} SP</div>@endif</td>
            <td>{{ $i->free_sample ? 'Có' : 'Không' }}{{ $i->sample_approval_exempt ? ' · miễn duyệt' : '' }}</td>
            <td class="text-right tabular-nums">{{ $i->showcase_count ?? '—' }}</td>
            <td class="text-right tabular-nums">{{ $i->deals_count ?: '' }}</td>
            <td class="text-xs text-muted">{{ $i->created_at?->format('H:i d/m/Y') }}</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 10, 'title' => 'Chưa có lời mời'])@endforelse</tbody>
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $invitations])</div>
</div>
@endsection
