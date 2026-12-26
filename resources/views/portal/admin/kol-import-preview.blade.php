@php
    $rows = collect($p['rows'])->when($onlyErrors, fn ($c) => $c->filter(fn ($r) => $r['error']));
    $show = ['name', 'platform', 'handle', 'followers', 'niches', 'city', 'phone', 'email', 'consent_at', 'consent_by'];
@endphp
@extends('portal.layout', ['title' => 'Kiểm tra file '.$p['file'], 'breadcrumbs' => ['Danh Bạ KOL' => route('portal.crud.index', ['admin', 'kol-directory']), 'Nhập từ file' => route('admin.kol-import'), 'Kiểm tra' => null], 'portal' => 'admin'])

@section('actions')
    <a href="{{ route('admin.kol-import') }}" class="p-btn-default">Chọn file khác</a>
    @if($p['valid'])
        <form method="POST" action="{{ route('admin.kol-import.write', $token) }}" onsubmit="return confirm('Ghi {{ $p['valid'] }} dòng hợp lệ vào Danh Bạ KOL?')">@csrf<button class="p-btn-primary">Ghi {{ $p['valid'] }} dòng hợp lệ</button></form>
    @endif
@endsection

@section('content')
<div class="grid sm:grid-cols-3 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'File', 'value' => $p['file']])
    @include('portal.partials.stat', ['label' => 'Dòng hợp lệ', 'value' => $p['valid'].' / '.count($p['rows']), 'accent' => 'border-t-ok'])
    @include('portal.partials.stat', ['label' => 'Dòng lỗi (sẽ bỏ qua)', 'value' => $p['errors']])
</div>
<div class="p-card">
    <div class="flex items-center gap-3 px-4 py-3 text-[13px]">
        <a href="{{ route('admin.kol-import', ['t' => $token]) }}" class="{{ $onlyErrors ? 'p-btn-ghost' : 'p-btn-default' }}">Tất cả dòng</a>
        <a href="{{ route('admin.kol-import', ['t' => $token, 'errors' => 1]) }}" class="{{ $onlyErrors ? 'p-btn-default' : 'p-btn-ghost' }}">Chỉ dòng lỗi</a>
        <span class="text-muted">Bản kiểm tra giữ 1 giờ.</span>
    </div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Dòng</th>@foreach($show as $k)<th>{{ \App\Support\KolImport::title($columns[$k][0]) }}</th>@endforeach<th>Kết quả</th></tr></thead><tbody>
        @forelse($rows->take(1000) as $r)
            <tr><td>{{ $r['line'] }}</td>
                @foreach($show as $k)<td>{{ $k === 'platform' ? (\App\Models\KolDirectory::PLATFORMS[$r['data'][$k] ?? ''] ?? ($r['data'][$k] ?? '')) : ($r['data'][$k] ?? '') }}</td>@endforeach
                <td>@if($r['error'])<span class="p-tag-red whitespace-normal">{{ $r['error'] }}</span>@elseif(\App\Models\KolDirectory::findByChannels([['platform' => $r['data']['platform'], 'handle' => $r['data']['handle']]]))<span class="p-tag-orange">Cập nhật KOL đã có</span>@else<span class="p-tag-blue">Thêm mới</span>@endif</td></tr>
        @empty<tr><td colspan="{{ count($show) + 2 }}" class="text-center text-muted py-6">Không có dòng.</td></tr>@endforelse
    </tbody></table></div>
    @if($rows->count() > 1000)<p class="px-4 py-3 text-[13px] text-muted">Hiện 1.000 dòng đầu / {{ $rows->count() }}.</p>@endif
</div>
@endsection
