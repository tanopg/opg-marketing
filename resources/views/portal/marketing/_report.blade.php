{{-- Marketing › Báo cáo: số liệu social đã đồng bộ về hệ thống (kết nối Facebook Page — Graph API, Instagram gắn với Page, Kênh TikTok — Accounts API).
     TikTok và Instagram không tách organic / quảng cáo → ô organic / ads của dòng TikTok / Instagram hiện "—", chỉ có tổng views. Controller: MarketingController::tabReport --}}
@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $pct = fn ($a, $b) => $b ? number_format(100 * $a / $b, 1, ',', '.').'%' : '—';
    $t = $rep['total'];
    $platformNames = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'];
    $q = array_filter(['days' => $rep['days'], 'from' => $rep['days'] ? null : $rep['from']->toDateString(), 'to' => $rep['days'] ? null : $rep['to']->toDateString(), 'platform' => $rep['platform'], 'channel' => $rep['channel']]);
    $dates = collect();
    for ($d = $rep['from']->copy(); $d->lte($rep['to']); $d->addDay()) $dates->push($d->toDateString());
    $series = fn ($k) => $dates->map(fn ($d) => (int) ($rep['byDate'][$d]->{$k} ?? 0))->all();
    $chart = ['type' => 'line', 'data' => ['labels' => $dates->map(fn ($d) => substr($d, 8, 2).'/'.substr($d, 5, 2))->all(), 'datasets' => [
        ['label' => 'Views (tổng)', 'data' => $series('views'), 'borderColor' => '#0f172a', 'backgroundColor' => 'transparent', 'tension' => .3, 'yAxisID' => 'y'],
        ['label' => 'Views organic', 'data' => $series('views_organic'), 'borderColor' => '#16a34a', 'backgroundColor' => 'rgba(22,163,74,.10)', 'fill' => true, 'tension' => .3, 'yAxisID' => 'y'],
        ['label' => 'Views quảng cáo', 'data' => $series('views_ads'), 'borderColor' => '#1070B6', 'backgroundColor' => 'transparent', 'tension' => .3, 'yAxisID' => 'y'],
        ['label' => 'Tương tác', 'data' => $series('engagement'), 'borderColor' => '#8b5cf6', 'backgroundColor' => 'transparent', 'borderDash' => [4, 4], 'tension' => .3, 'yAxisID' => 'y1']]],
        'options' => ['interaction' => ['mode' => 'index', 'intersect' => false], 'scales' => ['y' => ['beginAtZero' => true], 'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false]], 'x' => ['grid' => ['display' => false]]]]];
    $kinds = \App\Models\SocialPost::KINDS;
    $noSplit = 'TikTok / Instagram chỉ trả tổng views qua API chính thức, không tách organic và quảng cáo — xem cột Views';
    $split = fn ($row, $v) => in_array($row->platform, ['tiktok', 'instagram'], true) ? '<span class="text-muted cursor-help" title="'.e($noSplit).'">— ⓘ</span>' : $n($v); // TikTok, Instagram không tách organic / ads
@endphp

{{-- kết nối nguồn số liệu --}}
@if($rep['connectors']->isEmpty())
    <div class="p-card p-5 mb-3 text-[13.5px] leading-relaxed border-l-4 border-amber-400">
        <p class="font-semibold text-[15px] mb-1">Chưa có nguồn số liệu</p>
        <p class="text-muted mb-2">Báo cáo lấy số trực tiếp từ API của nền tảng. Tạo kết nối <b>Facebook Page (Graph API)</b> (dán token có quyền đọc Page, kèm Instagram gắn với Page) hoặc <b>Kênh TikTok (Accounts API)</b> (App ID + Secret của app TikTok, rồi thêm từng kênh) — hệ thống tự kéo số mỗi sáng (06:15 / 06:45), kéo lại 7 ngày gần nhất.</p>
        @if($pr === 'admin')<div class="flex flex-wrap gap-2"><a class="p-btn-primary" href="{{ route('admin.connectors.create', ['provider' => 'meta']) }}"><x-portal.icon name="plus" class="w-4 h-4"/>Kết nối Facebook Page</a>
            <a class="p-btn-default" href="{{ route('admin.connectors.create', ['provider' => 'tiktok_social']) }}"><x-portal.icon name="plus" class="w-4 h-4"/>Kết nối kênh TikTok</a></div>@endif
    </div>
@else
    <div class="flex flex-wrap items-center gap-2 mb-3 text-[12.5px]">
        <span class="text-muted">Nguồn:</span>
        @foreach($rep['connectors'] as $c)
            <a href="{{ route('admin.connectors.show', $c) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-2 py-1 hover:border-brand">
                {!! $pf($c->provider === 'tiktok_social' ? 'tiktok' : 'facebook', 16) !!}<span>{{ $c->name }}</span>
                <span class="{{ $c->status === 'error' ? 'p-tag-red' : ($c->status === 'paused' ? 'p-tag-gray' : 'p-tag-green') }}">{{ \App\Models\Connector::STATUSES[$c->status] ?? $c->status }}</span>
                <span class="text-muted">· {{ $c->last_run_at ? 'đồng bộ '.$c->last_run_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : 'chưa đồng bộ' }}</span>
            </a>
        @endforeach
        <a href="{{ route('admin.connectors.create', ['provider' => 'meta']) }}" class="text-brand hover:underline">+ Facebook</a>
        @if($rep['connectors']->where('provider', 'tiktok_social')->isEmpty())<a href="{{ route('admin.connectors.create', ['provider' => 'tiktok_social']) }}" class="text-brand hover:underline">+ TikTok</a>@endif
    </div>
@endif

{{-- bộ lọc --}}
<form method="get" action="{{ route($pr.'.mkt') }}" class="relative z-40 flex flex-wrap items-center gap-2 mb-3">{{-- z-40: menu chọn nhiều đè lên thẻ số bên dưới --}}
    <input type="hidden" name="tab" value="report">
    <div class="inline-flex rounded-xl bg-black/[.04] p-0.5">@foreach([7, 14, 30, 90] as $d)<a href="{{ $url(array_merge(array_diff_key($q, ['from' => 1, 'to' => 1]), ['days' => $d])) }}" class="px-3 h-8 inline-flex items-center rounded-[10px] text-[13px] font-medium {{ $rep['days'] === $d ? 'bg-white shadow-btn text-ink' : 'text-muted hover:text-ink' }}">{{ $d }} ngày</a>@endforeach</div>
    <input type="date" name="from" value="{{ $rep['from']->toDateString() }}" class="p-input h-8 w-auto text-[13px]">
    <span class="text-muted">–</span>
    <input type="date" name="to" value="{{ $rep['to']->toDateString() }}" class="p-input h-8 w-auto text-[13px]">
    {{-- chọn nhiều nền tảng / kênh: không tick = tất cả --}}
    <details class="relative">
        <summary class="p-input h-8 w-auto text-[13px] inline-flex items-center gap-2 cursor-pointer select-none list-none">
            {{ $rep['platform'] ? implode(', ', array_map(fn ($k) => $platformNames[$k], $rep['platform'])) : 'Mọi nền tảng' }} <span class="text-muted">▾</span></summary>
        <div class="absolute left-0 top-full mt-1 z-30 bg-white rounded-xl shadow-lg border border-line p-1" style="min-width:200px">
            @foreach($platformNames as $k => $l)
                <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-[13px] cursor-pointer hover:bg-black/[.04]"><input type="checkbox" name="platform[]" value="{{ $k }}" @checked(in_array($k, $rep['platform'], true))>{!! $pf($k, 16) !!}{{ $l }}</label>
            @endforeach
        </div>
    </details>
    <details class="relative">
        <summary class="p-input h-8 w-auto text-[13px] inline-flex items-center gap-2 cursor-pointer select-none list-none">
            <span class="truncate max-w-[200px]">{{ match (count($rep['channel'])) { 0 => 'Mọi kênh', 1 => ($rep['channels']->firstWhere('channel_id', $rep['channel'][0])?->channel_name ?: $rep['channel'][0]), default => count($rep['channel']).' kênh' } }}</span> <span class="text-muted">▾</span></summary>
        <div class="absolute left-0 top-full mt-1 z-30 bg-white rounded-xl shadow-lg border border-line p-1 max-h-80 overflow-y-auto" style="min-width:220px">
            @foreach($rep['channels'] as $ch)
                <label class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-[13px] cursor-pointer hover:bg-black/[.04] whitespace-nowrap"><input type="checkbox" name="channel[]" value="{{ $ch->channel_id }}" @checked(in_array($ch->channel_id, $rep['channel'], true))>{!! $pf($ch->platform, 16) !!}{{ $ch->channel_name ?: $ch->channel_id }}</label>
            @endforeach
        </div>
    </details>
    <button class="p-btn-default p-btn-sm">Xem</button>
    <span class="text-[12px] text-muted">{{ $rep['from']->format('d/m') }} – {{ $rep['to']->format('d/m/Y') }}</span>
</form>

<div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'Views', 'value' => $n($t['views'] ?? 0), 'icon' => 'eye', 'color' => '#1070B6',
        'sub' => 'organic '.$n($t['views_organic'] ?? 0).' · ads '.$n($t['views_ads'] ?? 0)])
    @include('portal.partials.stat', ['label' => 'Views organic', 'value' => $n($t['views_organic'] ?? 0), 'icon' => 'chart', 'color' => '#16a34a',
        'sub' => $pct($t['views_organic'] ?? 0, $t['views'] ?? 0).' tổng views · TikTok, Instagram không tách'])
    @include('portal.partials.stat', ['label' => 'Người xem (cộng theo ngày)', 'value' => $n($t['reach'] ?? 0), 'icon' => 'users', 'color' => '#0ea5e9'])
    @include('portal.partials.stat', ['label' => 'Tương tác', 'value' => $n($t['engagement'] ?? 0), 'icon' => 'chat', 'color' => '#8b5cf6',
        'sub' => 'tỷ lệ '.$pct($t['engagement'] ?? 0, $t['views'] ?? 0)])
    @include('portal.partials.stat', ['label' => 'Truy cập trang · Follow mới', 'value' => $n($t['page_visits'] ?? 0).' · '.$n($t['follows'] ?? 0), 'icon' => 'users', 'color' => '#f59e0b'])
    @include('portal.partials.stat', ['label' => 'Số bài', 'value' => $n($t['posts'] ?? 0), 'icon' => 'file', 'color' => '#e11d48',
        'sub' => 'ảnh '.$n($t['posts_photo'] ?? 0).' · video '.$n($t['posts_video'] ?? 0)])
</div>

<div class="p-card p-4 mb-3">
    <p class="font-semibold mb-2">Views &amp; tương tác theo ngày</p>
    @if($rep['byDate']->isEmpty())<p class="text-muted text-[13px] py-10 text-center">Chưa có số liệu trong khoảng này</p>
    @else<div class="h-[240px]"><canvas data-chart='@json($chart)'></canvas></div>@endif
</div>


<div class="p-card mb-3 overflow-hidden">
    <div class="px-4 py-3 border-b border-line"><p class="font-semibold">Theo kênh</p>
        <p class="text-[12px] text-muted">"— ⓘ" ở cột organic / quảng cáo: TikTok và Instagram chỉ trả tổng views, không tách được — số tổng vẫn đúng ở cột Views.</p></div>
    <div class="overflow-x-auto">
        <table class="p-table w-full text-[13px]">
            <thead><tr><th class="text-left">Kênh</th><th class="text-right">Bài</th><th class="text-right">Ảnh</th><th class="text-right">Video</th><th class="text-right">Views</th><th class="text-right">Organic</th><th class="text-right">Ads</th>
                <th class="text-right">Người xem</th><th class="text-right">Tương tác</th><th class="text-right">Tỷ lệ TT</th><th class="text-right">Truy cập</th><th class="text-right">Follow mới</th><th class="text-right">Tổng follow</th></tr></thead>
            <tbody>
            @forelse($rep['byChannel'] as $r)
                <tr>
                    <td><span class="inline-flex items-center gap-2">{!! $pf($r->platform, 18) !!}{{ $r->channel_name ?: $r->channel_id }}</span></td>
                    <td class="text-right tabular-nums">{{ $n($r->posts) }}</td><td class="text-right tabular-nums">{{ $n($r->posts_photo) }}</td><td class="text-right tabular-nums">{{ $n($r->posts_video) }}</td>
                    <td class="text-right tabular-nums font-semibold">{{ $n($r->views) }}</td><td class="text-right tabular-nums">{!! $split($r, $r->views_organic) !!}</td><td class="text-right tabular-nums">{!! $split($r, $r->views_ads) !!}</td>
                    <td class="text-right tabular-nums">{{ $n($r->reach) }}</td><td class="text-right tabular-nums">{{ $n($r->engagement) }}</td><td class="text-right tabular-nums">{{ $pct($r->engagement, $r->views) }}</td>
                    <td class="text-right tabular-nums">{{ $n($r->page_visits) }}</td><td class="text-right tabular-nums">{{ $n($r->follows) }}</td>
                    <td class="text-right tabular-nums">{{ $r->followers !== null ? $n($r->followers) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="15" class="text-center text-muted py-6">Chưa có số liệu</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid lg:grid-cols-5 gap-3 mb-3">
    <div class="p-card overflow-hidden lg:col-span-3">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between"><p class="font-semibold">Top bài theo views</p><span class="text-[12px] text-muted">{{ $n($rep['postCount']) }} bài đăng trong khoảng · số lũy kế tới lần đồng bộ gần nhất</span></div>
        <div class="overflow-x-auto">
            <table class="p-table w-full text-[13px]">
                <thead><tr><th class="text-left">Bài</th><th class="text-left">Loại</th><th class="text-right">Views</th><th class="text-right">Organic</th><th class="text-right">Ads</th><th class="text-right">Cảm xúc</th><th class="text-right">BL</th><th class="text-right">Chia sẻ</th><th class="text-right">Click</th></tr></thead>
                <tbody>
                @forelse($rep['top'] as $p)
                    <tr>
                        <td class="max-w-[360px]"><div class="flex items-start gap-2">{!! $pf($p->platform, 16) !!}<div class="min-w-0">
                            @if($p->permalink)<a href="{{ $p->permalink }}" target="_blank" rel="noopener" class="block truncate hover:text-brand">{{ $p->caption ?: '(không có chữ)' }}</a>@else<span class="block truncate">{{ $p->caption ?: '(không có chữ)' }}</span>@endif
                            <span class="text-[11.5px] text-muted">{{ $p->channel_name }} · {{ $p->posted_at?->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') }}</span></div></div></td>
                        <td class="whitespace-nowrap">{{ $kinds[$p->kind] ?? $p->kind }}</td>
                        <td class="text-right tabular-nums font-semibold">{{ $n($p->views) }}</td><td class="text-right tabular-nums">{!! $split($p, $p->views_organic) !!}</td><td class="text-right tabular-nums">{!! $split($p, $p->views_ads) !!}</td>
                        <td class="text-right tabular-nums">{{ $n($p->reactions) }}</td><td class="text-right tabular-nums">{{ $n($p->comments) }}</td><td class="text-right tabular-nums">{{ $n($p->shares) }}</td><td class="text-right tabular-nums">{{ $n($p->clicks) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-6">Chưa có bài</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="p-card overflow-hidden lg:col-span-2">
        <div class="px-4 py-3 border-b border-line"><p class="font-semibold">Theo ngày</p></div>
        <div class="overflow-x-auto max-h-[480px]">
            <table class="p-table w-full text-[13px]">
                <thead><tr><th class="text-left">Ngày</th><th class="text-right">Bài</th><th class="text-right">Views</th><th class="text-right">Organic</th><th class="text-right">Ads</th><th class="text-right">Tương tác</th><th class="text-right">Follow</th></tr></thead>
                <tbody>
                @forelse($rep['byDate']->reverse() as $d => $r)
                    <tr><td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($d)->format('d/m') }}</td><td class="text-right tabular-nums">{{ $n($r->posts) }}</td><td class="text-right tabular-nums">{{ $n($r->views) }}</td>
                        <td class="text-right tabular-nums">{{ $n($r->views_organic) }}</td><td class="text-right tabular-nums">{{ $n($r->views_ads) }}</td>
                        <td class="text-right tabular-nums">{{ $n($r->engagement) }}</td><td class="text-right tabular-nums">{{ $n($r->follows) }}</td></tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-6">Chưa có số liệu</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
<p class="text-[12px] text-muted">Views = lượt xem nội dung của Page (Meta: Views), tách organic / quảng cáo theo Meta; TikTok: lượt xem video, gồm cả quảng cáo (TikTok không tách — ô organic / ads hiện "—"), số theo ngày của TikTok trễ 24–48 giờ; Instagram: lượt xem nội dung (Meta: Views), không tách quảng cáo.
    Truy cập = lượt vào trang Page / xem hồ sơ TikTok / Instagram; Tương tác TikTok = thích + bình luận + chia sẻ, Instagram = tổng tương tác (thích, bình luận, lưu, chia sẻ). Người xem cộng theo ngày nên 1 người xem nhiều ngày được đếm nhiều lần.
    Số của bài là lũy kế từ lúc đăng; cảm xúc / bình luận / chia sẻ gồm cả lượt từ quảng cáo. Chưa có: tin nhắn.</p>
