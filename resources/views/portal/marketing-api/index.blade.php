@php $mc = ['GET' => 'p-tag-blue', 'POST' => 'p-tag-green', 'PUT' => 'p-tag-orange', 'PATCH' => 'p-tag-orange', 'DELETE' => 'p-tag-red']; @endphp
@extends('portal.layout', ['title' => 'Marketing · toàn bộ API', 'breadcrumbs' => ['Marketing' => route('admin.mkt'), 'Toàn bộ API' => null], 'portal' => 'admin'])

{{-- danh sách API dịch vụ marketing đã mở cho hệ thống (App\Support\Marketing\MarketingApiSpec, đọc từ openapi.yaml của dịch vụ marketing) --}}
@section('content')
<div class="p-card p-4 mb-3 text-[13px] leading-relaxed">
    Mọi API của dịch vụ marketing ({{ $total }} thao tác đã mở) gọi bằng token của tổ chức của bạn. Màn sinh từ đặc tả OpenAPI của dịch vụ
    @if($specAt)(cập nhật {{ \Illuminate\Support\Carbon::createFromTimestamp($specAt)->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}, tự cập nhật mỗi ngày)@endif
    — dịch vụ thêm API thì ở đây tự có. Không mở: vận hành nội bộ, đăng nhập thay, thu nhập, giới thiệu, quyền sở hữu tài khoản; gói / tổ chức chỉ xem.
    @unless($client)<p class="mt-2 text-danger">Chưa kết nối dịch vụ marketing — <a class="underline" href="{{ route('admin.mkt') }}">xem cách nối</a>. Vẫn xem được danh sách API.</p>@endunless
    @unless($total)<p class="mt-2 text-danger">Chưa có đặc tả — chạy <code>php artisan opg:marketing-spec</code>.</p>@endunless
</div>
<div class="grid lg:grid-cols-[240px_minmax(0,1fr)] gap-3">
    <div class="p-card p-2 h-fit text-[13px]">
        <a href="{{ route('admin.mkt.api') }}" class="flex justify-between px-3 py-2 rounded-lg {{ ! $area ? 'bg-ink text-white' : 'hover:bg-gray-50' }}"><span>Tất cả</span><span>{{ $total }}</span></a>
        @foreach($areas as $k => $a)
            <a href="{{ route('admin.mkt.api', ['area' => $k]) }}" class="flex justify-between px-3 py-2 rounded-lg {{ $area === $k ? 'bg-ink text-white' : 'hover:bg-gray-50' }}"><span>{{ $a['label'] }}</span><span>{{ $a['count'] }}</span></a>
        @endforeach
    </div>
    <div class="p-card">
        <form class="px-4 py-3 border-b border-line flex gap-2">@if($area)<input type="hidden" name="area" value="{{ $area }}">@endif
            <input name="q" value="{{ $q }}" placeholder="Tìm theo đường dẫn hoặc mô tả (vd: items, publish, links)…" class="p-input h-9 flex-1"><button class="p-btn">Tìm</button></form>
        <div class="divide-y divide-line">
            @forelse($ops as $o)
                <a href="{{ route('admin.mkt.api.show', $o['id']) }}" class="flex gap-3 px-4 py-2.5 hover:bg-gray-50 items-start">
                    <span class="{{ $mc[$o['method']] ?? 'p-tag-gray' }} w-16 justify-center shrink-0">{{ $o['method'] }}</span>
                    <span class="min-w-0"><code class="text-[13px]">{{ $o['path'] }}</code>@if($o['confirm'])<span class="p-tag-red ml-2">cần xác nhận</span>@endif
                        <span class="block text-xs text-muted truncate">{{ \Illuminate\Support\Str::limit($o['summary'], 180) }}</span></span>
                </a>
            @empty
                @include('portal.partials.empty', ['title' => 'Không có API phù hợp', 'compact' => true])
            @endforelse
        </div>
    </div>
</div>
@endsection
