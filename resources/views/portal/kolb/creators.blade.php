@php use App\Models\Kol\{KolCreator, KolProduct}; $fu = $table->facetUrl(); $h = fn ($k, $cls = null) => ['t' => $table, 'col' => $table->col($k), 'facetUrl' => $fu, 'thClass' => $cls]; @endphp
@extends('portal.layout', ['title' => 'KOC TikTok', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'KOC' => null], 'portal' => $pr])

{{-- KOC đã tìm / lưu ở hệ cũ — chỉ số marketplace, điểm, liên kết creator hệ thống / Danh bạ KOL --}}
@section('content')
@include('portal.kolb._nav')
<form class="p-card p-3 mb-3 flex flex-wrap items-end gap-3 text-sm">@include('portal.partials.hidden-query', ['only' => ['cf', 'sort', 'dir', 'per_page', 'shop']])
    <div class="flex-1 min-w-[220px]"><label class="p-label">Tên / @username / open id</label><input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm…"></div>
    <div><label class="p-label">Nhóm</label><select name="group" class="p-input" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach($groups as $id => $n)<option value="{{ $id }}" @selected(request('group') == $id)>{{ $n }}</option>@endforeach</select></div>
    <div><label class="p-label">Đối tác</label><select name="partner" class="p-input" onchange="this.form.submit()"><option value="">Tất cả</option>@foreach($partners as $id => $n)<option value="{{ $id }}" @selected(request('partner') == $id)>{{ $n }}</option>@endforeach</select></div>
    <label class="inline-flex items-center gap-2 h-9"><input type="checkbox" name="saved" value="1" @checked(request('saved') === '1') onchange="this.form.submit()"> Chỉ KOC đã lưu</label>
    <button class="p-btn-primary">Tìm kiếm</button>
    @if(request()->hasAny(['q', 'group', 'partner', 'saved', 'cf', 'sort']))<a href="{{ route($pr.'.kolb.creators', array_filter(['shop' => $shop])) }}" class="text-muted hover:text-danger h-9 inline-flex items-center">Xoá lọc</a>@endif
</form>
<div class="p-card">
    @include('portal.partials.col-chips', ['t' => $table])
    <div class="overflow-x-auto"><table class="p-table" x-data="tableTools('{{ $pr }}/kol-creators')"><thead><tr>
        @include('portal.partials.col-head', $h('nickname'))
        @include('portal.partials.col-head', $h('kol_shop_id'))
        @include('portal.partials.col-head', $h('followers', 'text-right'))
        @include('portal.partials.col-head', $h('gmv30d', 'text-right'))
        <th class="text-right" data-col="gpm" data-label="GPM">GPM</th>
        <th class="text-right" data-col="views" data-label="Xem TB / video">Xem TB / video</th>
        @include('portal.partials.col-head', $h('score', 'text-right'))
        @include('portal.partials.col-head', $h('eligibility'))
        @include('portal.partials.col-head', $h('mcn_name'))
        @include('portal.partials.col-head', $h('deals_count', 'text-right'))
        @include('portal.partials.col-head', $h('samples_count', 'text-right'))
        @include('portal.partials.col-head', $h('linked'))
        @include('portal.partials.col-head', $h('saved_at'))
        @include('portal.partials.col-head', $h('updated_at'))
    </tr></thead>
    <tbody>@forelse($creators as $c)
        <tr class="hover:bg-gray-50 cursor-pointer" onclick="if (!event.target.closest('a,button')) location.href=@js(route($pr.'.kolb.creator', $c))">
            <td>@include('portal.kolb._koc', ['c' => $c])</td>
            <td class="text-xs">{{ $c->shop?->label() }}</td>
            <td class="text-right tabular-nums">{{ number_format($c->followers, 0, ',', '.') }}</td>
            <td class="text-right tabular-nums">{{ $c->gmv30d ? vnd($c->gmv30d) : '—' }}</td>
            <td class="text-right tabular-nums text-xs">{{ KolCreator::formatMetric('gpm', $c->metric('gpm')) }}</td>
            <td class="text-right tabular-nums text-xs">{{ KolCreator::formatMetric('avgVideoViews', $c->metric('avgVideoViews')) }}</td>
            <td class="text-right tabular-nums font-medium">{{ $c->score ?? '—' }}</td>
            <td>@if($c->eligibility)<span class="p-tag-{{ $c->eligibility === 'ok' ? 'green' : 'gray' }}">{{ KolCreator::ELIGIBILITY[$c->eligibility] ?? $c->eligibility }}</span>@endif</td>
            <td class="text-xs">{{ $c->partner?->name ?? $c->mcn_name }}</td>
            <td class="text-right tabular-nums">{{ $c->deals_count ?: '' }}</td>
            <td class="text-right tabular-nums">{{ $c->samples_count ?: '' }}</td>
            <td class="text-xs">
                @if($c->directory)<a href="{{ route('portal.crud.show', [$pr, 'kol-directory', $c->kol_directory_id]) }}" class="p-tag-blue">Danh bạ KOL</a>@endif
            </td>
            <td class="text-xs text-muted">{{ $c->saved_at?->format('d/m/Y') }}</td>
            <td class="text-xs text-muted">{{ $c->updated_at?->format('H:i d/m/Y') }}</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 14, 'title' => 'Chưa có KOC', 'hint' => 'Chạy lệnh nhập dữ liệu Booking KOL hoặc đổi bộ lọc.'])@endforelse</tbody>
    </table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $creators])</div>
</div>
@endsection
