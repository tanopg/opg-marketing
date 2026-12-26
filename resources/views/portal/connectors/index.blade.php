@extends('portal.layout', ['title' => 'Kết nối', 'breadcrumbs' => ['Kết nối' => null], 'portal' => $portal])

@section('content')
@if(session('warning'))<div class="p-card px-4 py-3 mb-3 text-[13px] text-danger break-all">{{ session('warning') }}</div>@endif

<div class="p-card p-4 mb-3 text-[13px] leading-relaxed">
    <p class="text-muted"><b>Marketing (social)</b>: màn Marketing (đăng bài, chiến dịch, link theo dõi) và nguồn bài cho Content Hub. <b>Facebook / Instagram</b>, <b>Kênh TikTok</b>: số liệu cho Marketing › Báo cáo.</p>
</div>

<div class="p-card mb-3">@include('portal.partials.search-bar', ['bar' => \App\Portal\SearchBar::simple($portal.'/connectors', array_values(array_filter([
    ['key' => 'q', 'label' => 'Tên / mã ngoài'],
    ['key' => 'store_id', 'label' => 'Shop', 'type' => 'select', 'options' => ['platform' => '— Dùng chung —'] + $stores->all()],
    ['key' => 'provider', 'label' => 'Loại', 'type' => 'select', 'options' => collect($drivers)->map(fn ($d) => $d->label())->all()],
    ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'select', 'options' => \App\Models\Connector::STATUSES],
])), ['placeholder' => 'Tìm tên kết nối, mã shop ngoài… hoặc gõ tên shop / loại / trạng thái'])])
</div>

<div class="p-card mb-3"><div class="overflow-x-auto"><table class="p-table"><thead><tr>
    <th>Kết nối</th><th>Shop</th><th>Loại</th><th>Mã ngoài</th><th>Trạng thái</th><th>Chạy gần nhất</th><th>Lỗi gần nhất</th></tr></thead><tbody>
@forelse($connectors as $c)
    <tr><td><a href="{{ route($portal.'.connectors.show', $c) }}" class="text-brand font-medium">{{ $c->name }}</a></td>
        <td class="text-xs">{{ $c->store?->name ?? 'Dùng chung' }}</td>
        <td><span class="{{ $c->driver()->color() }}">{!! \App\Support\BrandIcon::img($c->provider, 14) !!}{{ $c->driver()->label() }}</span></td>
        <td class="font-mono text-xs">{{ $c->external_id }}</td>
        <td>@include('portal.connectors.partials.status', ['c' => $c])</td>
        <td class="text-xs whitespace-nowrap">{{ $c->last_run_at?->format('d/m H:i') ?? '—' }}</td>
        <td class="text-xs text-danger max-w-xs truncate" title="{{ $c->last_error }}">{{ $c->last_error }}</td></tr>
@empty @include('portal.partials.empty', ['colspan' => 7, 'title' => 'Chưa có kết nối nào', 'compact' => true])@endforelse
</tbody></table></div></div>

<div class="p-card p-4">
    <p class="font-semibold mb-3">Thêm kết nối</p>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
    @foreach($drivers as $k => $d)
        <form method="GET" action="{{ route($portal.'.connectors.create') }}" class="border border-line rounded-md p-3 flex flex-col gap-2 text-[13px]">
            <input type="hidden" name="provider" value="{{ $k }}">
            <div class="flex items-center gap-2">{!! \App\Support\BrandIcon::img($k, 28) !!}<span class="{{ $d->color() }}">{{ $d->label() }}</span></div>
            <p class="text-xs text-muted flex-1">{{ $d->description() }}</p>
                <select name="store_id" class="p-input h-8"><option value="">— Dùng chung —</option>@foreach($stores as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <button class=\"p-btn-primary h-8\">Thêm</button>
        </form>
    @endforeach
    </div>
</div>
@endsection
