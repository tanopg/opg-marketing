@php
    use App\Support\Hub\Query;
    $usd = fn (float $v) => '$'.number_format($v, $v < 10 ? 3 : 2, '.', ',');
    $cost = fn (float $v, bool $priced) => $priced ? $usd($v) : '—';
    $n = fn (int $v) => number_format($v, 0, ',', '.');
    $groups = $data['groups'] ?? collect();
    $t = $data['total'] ?? null;
@endphp
@extends('portal.layout', ['title' => 'Content Hub · Thống kê', 'breadcrumbs' => ['Marketing' => null, 'Content Hub' => route($pr.'.hub'), 'Thống kê' => null], 'portal' => $pr])

{{-- Thống kê Content Hub — port tab "Content Hub" ở hệ cũ (hub.analytics.tsx): lượt crawl, bài trả về, bài mới, chi phí theo khoảng ngày --}}
@section('content')
@include('portal.content-hub._tabs')

<section class="p-card p-4 grid gap-3 min-w-0">
    <form method="GET" class="flex flex-wrap items-end justify-between gap-2">
        <h3 class="text-xs font-semibold uppercase tracking-wide text-muted">Chi phí crawl của Content Hub</h3>
        <div class="flex flex-wrap items-end gap-2 text-sm">
            <label class="grid gap-1"><span class="text-[11px] text-muted">Từ ngày</span><input type="date" name="from" value="{{ $from }}" max="{{ $to }}" required class="p-input h-9" onchange="this.form.requestSubmit()"></label>
            <label class="grid gap-1"><span class="text-[11px] text-muted">Đến ngày</span><input type="date" name="to" value="{{ $to }}" min="{{ $from }}" required class="p-input h-9" onchange="this.form.requestSubmit()"></label>
            <label class="grid gap-1"><span class="text-[11px] text-muted">Nhóm theo</span><select name="by" class="p-input h-9" onchange="this.form.requestSubmit()">@foreach(Query::GROUPS as $k => $v)<option value="{{ $k }}" @selected($by === $k)>{{ $v }}</option>@endforeach</select></label>
            <noscript><button class="p-btn-primary h-9">Xem</button></noscript>
        </div>
    </form>

    @if($t)
    <div class="grid gap-3 grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-line p-3"><p class="text-xs text-muted">Chi phí Apify</p><p class="text-xl font-bold tabular-nums">{{ $cost($t['cost'], $t['priced']) }}</p><p class="text-[11px] text-muted">Số Apify tính tiền (usageTotalUsd)</p></div>
        <div class="rounded-xl border border-line p-3"><p class="text-xs text-muted">Lượt crawl</p><p class="text-xl font-bold tabular-nums">{{ $n($t['runs']) }}</p></div>
        <div class="rounded-xl border border-line p-3"><p class="text-xs text-muted">Bài crawl trả về</p><p class="text-xl font-bold tabular-nums">{{ $n($t['items']) }}</p><p class="text-[11px] text-muted">Mỗi bài đều tính tiền</p></div>
        <div class="rounded-xl border border-line p-3"><p class="text-xs text-muted">Bài mới lưu</p><p class="text-xl font-bold tabular-nums">{{ $n($t['created']) }}</p>@if($t['created'] && $t['priced'])<p class="text-[11px] text-muted">{{ $usd($t['cost'] / $t['created']) }} / bài mới</p>@endif</div>
    </div>
    @endif

    <div class="overflow-x-auto">
        <table class="w-full text-[13px]">
            <thead class="bg-gray-50 text-muted text-left text-[11px] uppercase"><tr>
                <th class="px-3 py-2">{{ Query::GROUPS[$by] }}</th><th class="px-2 py-2 text-right">Lượt crawl</th><th class="px-2 py-2 text-right">Bài trả về</th>
                <th class="px-2 py-2 text-right">Bài mới</th><th class="px-2 py-2 text-right">Chi phí</th><th class="px-3 py-2 text-right">TB / bài mới</th>
            </tr></thead>
            <tbody>
                @foreach($groups as $g)
                    <tr class="border-t border-line"><td class="px-3 py-2">{{ $g['label'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $g['runs'] }}</td>
                        <td class="px-2 py-2 text-right tabular-nums">{{ $g['items'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $g['created'] }}</td>
                        <td class="px-2 py-2 text-right tabular-nums font-semibold">{{ $cost($g['cost'], $g['priced']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-muted">{{ $g['created'] && $g['priced'] ? $usd($g['cost'] / $g['created']) : '—' }}</td></tr>
                @endforeach
                @if($groups->isNotEmpty())
                    <tr class="border-t border-line font-bold" style="border-top-width: 2px"><td class="px-3 py-2">Tổng</td><td class="px-2 py-2 text-right tabular-nums">{{ $t['runs'] }}</td>
                        <td class="px-2 py-2 text-right tabular-nums">{{ $t['items'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $t['created'] }}</td>
                        <td class="px-2 py-2 text-right tabular-nums">{{ $cost($t['cost'], $t['priced']) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ $t['created'] && $t['priced'] ? $usd($t['cost'] / $t['created']) : '—' }}</td></tr>
                @endif
            </tbody>
        </table>
        @if(! $valid)<p class="px-3 py-2 text-sm text-red-600">Chọn ngày bắt đầu trước ngày kết thúc.</p>
        @elseif($t && ! $t['runs'])<p class="px-3 py-8 text-center text-sm text-muted">Không có lượt crawl nào trong khoảng này.</p>@endif
    </div>

    @if($t && $t['without_cost'] > 0)
        <p class="text-[11px] text-muted">{{ $t['without_cost'] }} lượt crawl không ghi chi phí (crawl qua dịch vụ marketing — dịch vụ tự tính tiền theo gói, hoặc lượt Apify chạy trước khi hệ thống ghi chi phí): không tính vào tổng. Xem số chính xác ở console.apify.com &gt; Billing hoặc trang gói dịch vụ marketing.</p>
    @endif
</section>
@endsection
