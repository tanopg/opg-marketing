@php
    use App\Support\Marketing\{MarketingClient, MarketingUi};
    $tz = 'Asia/Ho_Chi_Minh';
    // huy hiệu kênh: logo thật (App\Support\BrandIcon); kênh chưa có logo → màu thương hiệu + chữ viết tắt
    $pf = function (?string $k, int $px = 20) {
        $p = MarketingUi::platform($k);
        if ($p['icon']) return \App\Support\BrandIcon::img($k, $px, $p['label']);
        return '<span title="'.e($p['label']).'" class="inline-grid place-items-center shrink-0 rounded-full font-bold text-white ring-2 ring-white/70" style="width:'.$px.'px;height:'.$px.'px;font-size:'.max(8, (int) ($px * .42)).'px;background:'.$p['color'].'">'.e($p['short']).'</span>';
    };
    $tag = fn (array $map, ?string $k) => '<span class="'.MarketingUi::tag($map, $k)[1].'">'.e(MarketingUi::tag($map, $k)[0]).'</span>';
    $dt = fn ($x, $f = 'H:i d/m') => $x ? \Illuminate\Support\Carbon::parse($x)->timezone($tz)->format($f) : '—';
    $nm = fn ($x) => MarketingClient::brandless(is_array($x) ? ($x['name'] ?? '') : (string) $x);
    $url = fn (array $q = []) => route($pr.'.mkt', array_merge(['tab' => $tab], $q));
    $cfg = $client ? [
        'x' => route($pr.'.mkt.x', '__'), 'do' => route($pr.'.mkt.do', '__'), 'labels' => MarketingUi::forJs(), 'admin' => $pr === 'admin',
        'projects' => $projects ?? [], 'accounts' => collect($acc['data'] ?? [])->map(fn ($a) => ['id' => $a['id'] ?? null, 'platform' => $a['platform'] ?? null, 'name' => $nm($a['name'] ?? $a['username'] ?? '')])->values(),
        'campaigns' => $campaignList ?? [], 'campaignDefaults' => $opts['defaults'] ?? [],
        'stamps' => collect($approvals ?? [])->pluck('updated_at', 'id'), // duyệt hàng loạt (chống ghi đè)
    ] : [];
@endphp
@extends('portal.layout', ['title' => 'Marketing', 'breadcrumbs' => ['Marketing' => null, (\App\Http\Controllers\Portal\MarketingController::TABS[$tab] ?? 'Tổng quan') => null], 'portal' => $pr])

{{-- module Marketing đầy đủ (dịch vụ marketing — không hiện tên nhà cung cấp). Controller: MarketingController, JS: public/js/marketing.js --}}
@section('content')
@if($tab === 'report')
    {{-- Báo cáo social — số trong hệ thống (kết nối Facebook Page), chạy được cả khi chưa nối dịch vụ marketing --}}
    <div class="flex items-center gap-2 mb-3 border-b border-line">
        <nav class="flex gap-0.5 overflow-x-auto -mb-px">
            @foreach($tabs as $k => $label)<a href="{{ route($pr.'.mkt', ['tab' => $k]) }}" class="p-tab {{ $tab === $k ? 'p-tab-active' : '' }}">{{ $label }}</a>@endforeach
        </nav>
    </div>
    @include('portal.marketing._report')
@elseif(! $client)
    <div class="p-card p-8 max-w-2xl">
        <div class="flex items-start gap-4">
            <span class="p-page-ic shrink-0"><x-portal.icon name="chart" class="w-5 h-5"/></span>
            <div class="text-[14px] leading-relaxed">
                <p class="font-semibold text-[17px] mb-1">Chưa kết nối dịch vụ marketing</p>
                    <p class="text-muted">Tạo kết nối <b>Marketing (social)</b>, dán token của tổ chức rồi bấm Kiểm tra. Xong là quản lý nội dung, duyệt bài, lịch, chiến dịch, link theo dõi, hộp thư ngay tại đây.</p>
                    <div class="mt-3 flex gap-2"><a class="p-btn-primary" href="{{ route('admin.connectors.create', ['provider' => 'marketing']) }}"><x-portal.icon name="plus" class="w-4 h-4"/>Tạo kết nối</a>
                        @if($connector)<a class="p-btn-default" href="{{ route('admin.connectors.show', $connector) }}">Mở kết nối #{{ $connector->id }}</a>@endif
                        <a class="p-btn-default" href="{{ route('admin.mkt', ['tab' => 'report']) }}"><x-portal.icon name="chart" class="w-4 h-4"/>Báo cáo social</a></div>
            </div>
        </div>
    </div>
@else
<div x-data="mkt(@js($cfg))" x-init="init()" class="mkt">
    {{-- thanh tab --}}
    <div class="flex items-center gap-2 mb-3 border-b border-line">
        <nav class="flex gap-0.5 overflow-x-auto -mb-px">
            @foreach($tabs as $k => $label)
                <a href="{{ route($pr.'.mkt', ['tab' => $k]) }}" class="p-tab {{ $tab === $k ? 'p-tab-active' : '' }}">{{ $label }}
                    @if($k === 'approvals' && ($counts['approvals'] ?? 0) > 0)<span class="p-count ml-1">{{ $counts['approvals'] }}</span>@endif</a>
            @endforeach
        </nav>
        <div class="ml-auto hidden md:flex items-center gap-2 pb-1 shrink-0">
            <span class="text-[12px] text-muted">@if($pr === 'admin')<a class="hover:text-brand" href="{{ route('admin.connectors.show', $connector) }}">Kết nối #{{ $connector->id }}</a>@else Kết nối của {{ $connector->store?->name ?? 'shop #'.$connector->store_id }}@endif</span>
            <button type="button" class="p-btn-primary p-btn-sm" @click="openNew()"><x-portal.icon name="plus" class="w-4 h-4"/>Soạn bài</button>
        </div>
    </div>

    @if($needToken)
        <div class="p-card p-5 mb-3 text-[13.5px] leading-relaxed border-l-4 border-amber-400">
            <p class="font-semibold text-[15px] mb-1">Cần token marketing để dùng các tab này</p>
            <p class="text-muted mb-2">Token đang gắn chỉ có quyền <b>social listening</b> (dùng cho Content Hub) và bị giới hạn theo dự án, nên không đọc được nội dung, hộp thư, kênh, chiến dịch, link theo dõi.</p>
            <ol class="list-decimal ml-5 space-y-1">
                <li>Tạo token API mới của tổ chức trên dịch vụ marketing, cấp quyền <b>marketing</b> (đọc, ghi, đăng) và <b>không</b> giới hạn theo dự án.</li>
                <li>@if($pr === 'admin')Mở <a class="text-brand hover:underline" href="{{ route('admin.connectors.show', $connector) }}">Kết nối #{{ $connector->id }}</a> → dán vào ô <b>Token marketing</b> → Lưu → Kiểm tra.@else Nhờ quản trị sàn dán token vào ô <b>Token marketing</b> của kết nối Marketing của shop.@endif</li>
            </ol>
        </div>
    @elseif($error)
        <div class="p-card p-4 mb-3 flex items-start gap-3 text-[13.5px]"><span class="p-tag-red shrink-0">Lỗi</span><div><p>{{ $error }}</p><a href="{{ request()->fullUrl() }}" class="text-brand text-[13px] hover:underline">Thử lại</a></div></div>
    @else
        @include('portal.marketing._'.$tab)
    @endif

    {{-- ngăn kéo / hộp thoại đưa ra <body> (trang có hiệu ứng transform làm fixed bị giới hạn trong khung nội dung) --}}
    <template x-teleport="body"><div class="mkt-layer">@include('portal.marketing._drawers')</div></template>
</div>
<script src="{{ asset('js/marketing.js') }}?v={{ @filemtime(public_path('js/marketing.js')) }}"></script>
@endif
@endsection
