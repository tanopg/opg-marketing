@php use App\Models\Kol\KolPartner; @endphp
@extends('portal.layout', ['title' => 'Đối tác & nhóm KOC', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Đối tác & nhóm' => null], 'portal' => $pr])

{{-- agency / MCN mang KOC tới (phí, chiến dịch TAP, GMV) — ghép MCN của hệ thống cùng tên; nhóm KOC đã lưu --}}
@section('content')
@include('portal.kolb._nav')
<div class="p-card mb-3"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Đối tác agency / MCN</h3></div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Tên</th><th>Loại</th><th>Shop</th><th>Phí</th><th>Tên MCN trên TikTok</th><th>Chiến dịch TAP</th><th class="text-right">KOC</th><th class="text-right">Đơn</th><th class="text-right">GMV</th><th class="text-right">Hoa hồng</th><th>Liên hệ / ghi chú</th></tr></thead><tbody>
    @forelse($partners as $p)@php $g = $gmv[$p->id] ?? null; @endphp
        <tr><td class="font-medium">{{ $p->name }}
            @if($canManage)<details><summary class="text-xs text-brand cursor-pointer font-normal">Sửa</summary><form method="POST" action="{{ route($pr.'.kolb.partners.save', $p) }}" class="grid md:grid-cols-4 gap-2 mt-2 items-end text-xs" onsubmit="return confirm('Lưu đối tác?')">@csrf
                    <select name="shop" class="p-input h-8">@foreach($shops as $sid => $sl)<option value="{{ $sid }}" @selected(($p?->kol_shop_id ?? $shop) == $sid)>{{ $sl }}</option>@endforeach</select>
                    <input name="name" required placeholder="Tên" value="{{ $p?->name }}" class="p-input h-8">
                    <select name="kind" class="p-input h-8">@foreach(KolPartner::KINDS as $k => $v)<option value="{{ $k }}" @selected(($p?->kind ?? 'agency') === $k)>{{ $v }}</option>@endforeach</select>
                    <select name="fee_type" class="p-input h-8">@foreach(KolPartner::FEE_TYPES as $k => $v)<option value="{{ $k }}" @selected(($p?->fee_type ?? 'none') === $k)>{{ $v }}</option>@endforeach</select>
                    <input name="fee_value" placeholder="Phí (% GMV hoặc đ)" value="{{ $p && $p->fee_value !== null ? ($p->fee_type === 'gmv_percent' ? $p->fee_value / 100 : $p->fee_value) : '' }}" class="p-input h-8">
                    <input name="mcn_names" placeholder="Tên MCN trên TikTok (phẩy)" value="{{ implode(', ', (array) $p?->mcn_names) }}" class="p-input h-8">
                    <input name="campaign_ids" placeholder="Mã chiến dịch TAP (phẩy)" value="{{ implode(', ', (array) $p?->campaign_ids) }}" class="p-input h-8">
                    <input name="contact" placeholder="Liên hệ" value="{{ $p?->contact }}" class="p-input h-8">
                    <input name="note" placeholder="Ghi chú" value="{{ $p?->note }}" class="p-input h-8 md:col-span-3"><button class="p-btn-default h-8">Lưu</button></form>
                <form method="POST" action="{{ route($pr.'.kolb.partners.delete', $p) }}" class="mt-1" onsubmit="return confirm('Xoá đối tác này? KOC đang gắn sẽ bỏ gắn.')">@csrf<button class="text-xs text-danger">Xoá đối tác</button></form></details>@endif</td><td><span class="p-tag-{{ $p->kind === 'mcn' ? 'purple' : 'blue' }}">{{ KolPartner::KINDS[$p->kind] ?? $p->kind }}</span></td><td class="text-xs">{{ $p->shop?->label() }}</td>
            <td class="text-xs">{{ $p->feeLabel() }}</td><td class="text-xs">{{ implode(', ', (array) $p->mcn_names) ?: '—' }}</td><td class="text-xs font-mono">{{ implode(', ', (array) $p->campaign_ids) ?: '—' }}</td>
            <td class="text-right tabular-nums">@if($p->creators_count)<a href="{{ route($pr.'.kolb.creators', ['partner' => $p->id]) }}" class="text-brand hover:underline">{{ $p->creators_count }}</a>@else 0 @endif</td>
            <td class="text-right tabular-nums">{{ $g ? number_format((int) $g->o, 0, ',', '.') : '—' }}</td><td class="text-right tabular-nums">{{ $g ? vnd((int) $g->g) : '—' }}</td><td class="text-right tabular-nums">{{ $g ? vnd((int) $g->c) : '—' }}</td>

            <td class="text-xs">{{ $p->contact }} {{ $p->note }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 12, 'title' => 'Chưa có đối tác'])@endforelse
    </tbody></table></div>
    @if($canManage)<details class="px-4 pb-2"><summary class="text-sm text-brand cursor-pointer">+ Thêm đối tác</summary>@php $np = null; @endphp<form method="POST" action="{{ route($pr.'.kolb.partners.save') }}" class="grid md:grid-cols-4 gap-2 mt-2 items-end text-xs" onsubmit="return confirm('Thêm đối tác?')">@csrf
                    <select name="shop" class="p-input h-8">@foreach($shops as $sid => $sl)<option value="{{ $sid }}" @selected(($np?->kol_shop_id ?? $shop) == $sid)>{{ $sl }}</option>@endforeach</select>
                    <input name="name" required placeholder="Tên" value="{{ $np?->name }}" class="p-input h-8">
                    <select name="kind" class="p-input h-8">@foreach(KolPartner::KINDS as $k => $v)<option value="{{ $k }}" @selected(($np?->kind ?? 'agency') === $k)>{{ $v }}</option>@endforeach</select>
                    <select name="fee_type" class="p-input h-8">@foreach(KolPartner::FEE_TYPES as $k => $v)<option value="{{ $k }}" @selected(($np?->fee_type ?? 'none') === $k)>{{ $v }}</option>@endforeach</select>
                    <input name="fee_value" placeholder="Phí (% GMV hoặc đ)" value="{{ $np && $np->fee_value !== null ? ($np->fee_type === 'gmv_percent' ? $np->fee_value / 100 : $np->fee_value) : '' }}" class="p-input h-8">
                    <input name="mcn_names" placeholder="Tên MCN trên TikTok (phẩy)" value="{{ implode(', ', (array) $np?->mcn_names) }}" class="p-input h-8">
                    <input name="campaign_ids" placeholder="Mã chiến dịch TAP (phẩy)" value="{{ implode(', ', (array) $np?->campaign_ids) }}" class="p-input h-8">
                    <input name="contact" placeholder="Liên hệ" value="{{ $np?->contact }}" class="p-input h-8">
                    <input name="note" placeholder="Ghi chú" value="{{ $np?->note }}" class="p-input h-8 md:col-span-3"><button class="p-btn-default h-8">Lưu</button></form></details>@endif
    <p class="px-4 pb-4 text-xs text-muted">GMV đối tác = đơn affiliate thuộc chiến dịch TAP của đối tác.</p>
</div>
<div class="p-card"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Nhóm KOC đã lưu</h3></div>
    <table class="p-table"><thead><tr><th>Nhóm</th><th>Shop</th><th class="text-right">KOC</th><th>Ghi chú</th><th>Tạo lúc</th></tr></thead><tbody>
    @forelse($groups as $g)@php $n = $g->creatorCount(); @endphp
        <tr><td class="font-medium">{{ $g->name }}</td><td class="text-xs">{{ $g->shop?->label() }}</td>
            <td class="text-right tabular-nums">@if($n)<a href="{{ route($pr.'.kolb.creators', ['group' => $g->id]) }}" class="text-brand hover:underline">{{ $n }}</a>@else 0 @endif</td>
            <td class="text-xs">{{ $g->note }}
                @if($canManage)<details><summary class="text-xs text-brand cursor-pointer">Sửa</summary>
                    <form method="POST" action="{{ route($pr.'.kolb.groups.save', $g) }}" class="flex gap-1 mt-1">@csrf<input type="hidden" name="shop" value="{{ $g->kol_shop_id }}"><input name="name" value="{{ $g->name }}" required class="p-input h-8"><input name="note" value="{{ $g->note }}" class="p-input h-8"><button class="p-btn-default h-8">Lưu</button></form>
                    <form method="POST" action="{{ route($pr.'.kolb.groups.delete', $g) }}" class="mt-1" onsubmit="return confirm('Xoá nhóm này? KOC không bị xoá.')">@csrf<button class="text-xs text-danger">Xoá nhóm</button></form></details>@endif</td>
            <td class="text-xs text-muted">{{ $g->created_at?->format('d/m/Y') }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 5, 'title' => 'Chưa có nhóm'])@endforelse
    </tbody></table>
    @if($canManage)<form method="POST" action="{{ route($pr.'.kolb.groups.save') }}" class="p-4 flex flex-wrap gap-2 items-center text-sm">@csrf
        <span class="text-muted">Thêm nhóm</span><select name="shop" class="p-input h-8 w-48">@foreach($shops as $sid => $sl)<option value="{{ $sid }}" @selected($shop == $sid)>{{ $sl }}</option>@endforeach</select>
        <input name="name" required placeholder="Tên nhóm" class="p-input h-8 w-48"><input name="note" placeholder="Ghi chú" class="p-input h-8 w-60"><button class="p-btn-default h-8">Thêm</button></form>@endif
</div>
@endsection
