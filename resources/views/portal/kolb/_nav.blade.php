{{-- Booking KOL : trạng thái hệ chạy thật + thanh tab + lọc shop dùng chung. Biến: $shops, $shop, $importedAt, $pr, $liveShops --}}
@php
    $tabs = ['' => 'Tổng quan', '.creators' => 'KOC', '.find' => 'Tìm KOC', '.deals' => 'Deal', '.invitations' => 'Lời mời', '.samples' => 'Mẫu TikTok',
        '.inbox' => 'Hội thoại', '.performance' => 'Hiệu quả & Ads', '.products' => 'SP affiliate', '.partners' => 'Đối tác & nhóm',
        '.packages' => 'Gói deal mẫu', '.shops' => 'Shop & nhật ký'];
    $base = $pr.'.kolb';
    $active = fn ($r) => request()->routeIs($base.$r) || ($r === '.creators' && request()->routeIs($base.'.creator')) || ($r === '.deals' && request()->routeIs($base.'.deal'));
    $keep = array_filter(['shop' => $shop ?: null]);
    $liveShops ??= [];
    $shown = $shop ? [$shop] : array_keys($shops);
    $legacy = array_values(array_diff($shown, $liveShops));
@endphp
@if($legacy)
<div class="p-card p-3 mb-3 flex flex-wrap items-center gap-3 text-sm border-l-4 border-l-amber-400">
    <p class="flex-1 min-w-[280px]"><b>{{ collect($legacy)->map(fn ($id) => $shops[$id] ?? '')->filter()->join(', ') }}</b> chưa bật chạy thật — chỉ xem. Nạp khoá TikTok (opg:kol-secrets-import) rồi bật chạy thật (opg:kol-live) để mời KOC, nhắn tin, duyệt mẫu. @if($importedAt)<span class="text-muted">Dữ liệu nhập lúc {{ \Illuminate\Support\Carbon::parse($importedAt)->format('H:i d/m/Y') }}.</span>@endif</p>
    @include('portal.kolb._shopfilter')
</div>
@else
<div class="flex flex-wrap items-center gap-3 mb-3 text-sm">
    <p class="flex-1 text-muted">Booking KOL TikTok: đồng bộ TikTok theo lịch + webhook, thao tác trực tiếp lên TikTok Shop.</p>
    @include('portal.kolb._shopfilter')
</div>
@endif
<div class="flex flex-wrap items-center gap-1 mb-3 border-b border-line overflow-x-auto">
    @foreach($tabs as $r => $label)
        <a href="{{ route($base.$r, $keep) }}" class="px-3 h-10 inline-flex items-center text-sm border-b-2 -mb-px whitespace-nowrap {{ $active($r) ? 'border-brand text-brand font-medium' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}</a>
    @endforeach
</div>
