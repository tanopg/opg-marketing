{{-- Marketing › Tổng quan: KPI, biểu đồ đăng / tương tác theo ngày, chiến dịch theo trạng thái, lịch 7 ngày tới, việc cần xử lý, hạn mức AI, kênh, link --}}
@php
    $posts = $o['posts'] ?? []; $eng = $o['engagement'] ?? []; $series = collect($o['series'] ?? []);
    $cs = $o['campaigns']['by_status'] ?? [];
    $quotaLabels = ['marketing_ai_posts_monthly' => 'Bài AI viết / tháng', 'ai_images_monthly' => 'Ảnh AI / tháng', 'ai_video_seconds_monthly' => 'Giây video AI / tháng', 'ai_monthly_micro_usd' => 'Chi phí AI / tháng'];
    $lineChart = ['type' => 'line', 'data' => ['labels' => $series->map(fn ($d) => substr($d['date'], 8, 2).'/'.substr($d['date'], 5, 2))->all(), 'datasets' => [
        ['label' => 'Bài đã đăng', 'data' => $series->pluck('published')->all(), 'borderColor' => '#1070B6', 'backgroundColor' => 'rgba(16,112,182,.12)', 'fill' => true, 'tension' => .3, 'cubicInterpolationMode' => 'monotone', 'yAxisID' => 'y'],
        ['label' => 'Tương tác', 'data' => $series->pluck('engagement')->all(), 'borderColor' => '#8b5cf6', 'backgroundColor' => 'transparent', 'tension' => .3, 'cubicInterpolationMode' => 'monotone', 'yAxisID' => 'y1'],
        ['label' => 'Đăng lỗi', 'data' => $series->pluck('failed')->all(), 'borderColor' => '#e11d48', 'backgroundColor' => 'transparent', 'borderDash' => [4, 4], 'tension' => .3, 'cubicInterpolationMode' => 'monotone', 'yAxisID' => 'y']]],
        'options' => ['interaction' => ['mode' => 'index', 'intersect' => false], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false]], 'x' => ['grid' => ['display' => false]]]]];
    $csMap = collect(\App\Support\Marketing\MarketingUi::CAMPAIGN)->only(array_keys(array_filter($cs)));
    $colors = ['writing' => '#8b5cf6', 'failed' => '#e11d48', 'needs_attention' => '#f97316', 'needs_review' => '#f59e0b', 'running' => '#3b82f6', 'done' => '#16a34a', 'draft' => '#94a3b8'];
    $donut = ['type' => 'doughnut', 'data' => ['labels' => $csMap->map(fn ($v) => $v[0])->values()->all(), 'datasets' => [['data' => $csMap->keys()->map(fn ($k) => $cs[$k])->all(),
        'backgroundColor' => $csMap->keys()->map(fn ($k) => $colors[$k] ?? '#94a3b8')->all(), 'borderWidth' => 0]]], 'options' => ['cutout' => '68%', 'plugins' => ['legend' => ['position' => 'right']]]];
@endphp
<div class="flex flex-wrap items-center gap-2 mb-3">
    <div class="inline-flex rounded-xl bg-black/[.04] p-0.5">@foreach([7, 30, 90] as $d)<a href="{{ $url(['days' => $d]) }}" class="px-3 h-8 inline-flex items-center rounded-[10px] text-[13px] font-medium {{ $days === $d ? 'bg-white shadow-btn text-ink' : 'text-muted hover:text-ink' }}">{{ $d }} ngày</a>@endforeach</div>
    <span class="text-[12px] text-muted">{{ \Illuminate\Support\Carbon::parse($o['window']['from'] ?? now())->format('d/m') }} – {{ \Illuminate\Support\Carbon::parse($o['window']['to'] ?? now())->format('d/m/Y') }} · cập nhật {{ $dt($o['as_of'] ?? null) }}</span>
</div>

<div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'Bài đã đăng', 'value' => number_format($posts['published'] ?? 0, 0, ',', '.'), 'icon' => 'check', 'color' => '#16a34a', 'sub' => null])
    @include('portal.partials.stat', ['label' => 'Đã lên lịch', 'value' => number_format($posts['scheduled'] ?? 0, 0, ',', '.'), 'icon' => 'clock', 'color' => '#8b5cf6'])
    @include('portal.partials.stat', ['label' => 'Chờ duyệt', 'value' => number_format($o['approvals_waiting'] ?? 0, 0, ',', '.'), 'icon' => 'alert', 'color' => '#f59e0b', 'href' => route($pr.'.mkt', ['tab' => 'approvals'])])
    @include('portal.partials.stat', ['label' => 'Đăng lỗi', 'value' => number_format($posts['failed'] ?? 0, 0, ',', '.'), 'icon' => 'x', 'color' => '#e11d48'])
    @include('portal.partials.stat', ['label' => 'Tương tác', 'value' => number_format($eng['total'] ?? 0, 0, ',', '.'), 'icon' => 'chat', 'color' => '#1070B6'])
    @include('portal.partials.stat', ['label' => 'Tương tác / bài', 'value' => isset($eng['per_post']) ? number_format($eng['per_post'], 1, ',', '.') : '—', 'icon' => 'chart', 'color' => '#0ea5e9'])
</div>

<div class="grid lg:grid-cols-3 gap-3 mb-3">
    <div class="p-card p-4 lg:col-span-2">
        <div class="flex items-center justify-between mb-2"><p class="font-semibold">Đăng bài &amp; tương tác theo ngày</p>
            <span class="text-[12px] text-muted">👍 {{ number_format($eng['likes'] ?? 0, 0, ',', '.') }} · 💬 {{ number_format($eng['comments'] ?? 0, 0, ',', '.') }} · ↗ {{ number_format($eng['shares'] ?? 0, 0, ',', '.') }}</span></div>
        <div class="h-[240px]"><canvas data-chart='@json($lineChart)'></canvas></div>
        @if(($eng['posts_with_metrics'] ?? 0) === 0)<p class="text-[12px] text-muted mt-2">Chưa có số tương tác: số liệu chỉ có khi bài được đăng qua kênh đã nối (tab Kênh).</p>@endif
    </div>
    <div class="p-card p-4">
        <div class="flex items-center justify-between mb-2"><p class="font-semibold">Chiến dịch</p><a href="{{ route($pr.'.mkt', ['tab' => 'campaigns']) }}" class="text-[12px] text-brand hover:underline">{{ $o['campaigns']['total'] ?? 0 }} chiến dịch →</a></div>
        @if($csMap->isNotEmpty())<div class="h-[150px]"><canvas data-chart='@json($donut)'></canvas></div>@else<p class="text-muted text-[13px] py-10 text-center">Chưa có chiến dịch</p>@endif
        <div class="mt-3 space-y-2">
            @foreach(array_slice($o['campaigns']['active'] ?? [], 0, 4) as $c)
                @php $pct = ($c['total'] ?? 0) ? round(100 * (($c['published'] ?? 0) + ($c['scheduled'] ?? 0)) / $c['total']) : 0; @endphp
                <button type="button" @click="openCampaign({{ $c['id'] }})" class="block w-full text-left rounded-lg hover:bg-black/[.03] p-1.5 -mx-1.5">
                    <p class="text-[13px] font-medium truncate">{{ $c['name'] }}</p>
                    <div class="flex items-center gap-2 mt-1"><div class="flex-1 h-1.5 rounded-full bg-black/[.06] overflow-hidden"><div class="h-full bg-brand rounded-full" style="width: {{ $pct }}%"></div></div>
                        <span class="text-[11px] text-muted tabular-nums">{{ ($c['published'] ?? 0) + ($c['scheduled'] ?? 0) }}/{{ $c['total'] ?? 0 }}</span></div>
                </button>
            @endforeach
        </div>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-3 mb-3">
    <div class="p-card">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between"><p class="font-semibold">7 ngày tới</p><a href="{{ route($pr.'.mkt', ['tab' => 'calendar']) }}" class="text-[12px] text-brand hover:underline">Mở lịch →</a></div>
        <div class="divide-y divide-line">
            @forelse(array_slice($o['agenda']['entries'] ?? [], 0, 8) as $e)
                <button type="button" @if($e['item_id'])@click="openItem({{ $e['item_id'] }})"@endif class="w-full text-left px-4 py-2.5 flex items-center gap-3 hover:bg-black/[.02]">
                    {!! $pf($e['platform'] ?? null, 22) !!}
                    <div class="min-w-0 flex-1"><p class="text-[13px] truncate">{{ $e['title'] }}</p><p class="text-[11.5px] text-muted">{{ $dt($e['at'], 'H:i · D d/m') }}</p></div>
                    {!! $tag(\App\Support\Marketing\MarketingUi::LIFECYCLE, $e['kind'] ?? null) !!}
                </button>
            @empty
                <p class="px-4 py-8 text-center text-[13px] text-muted">Không có bài nào trong 7 ngày tới</p>
            @endforelse
        </div>
    </div>
    <div class="p-card">
        <div class="px-4 py-3 border-b border-line"><p class="font-semibold">Cần xử lý</p></div>
        <div class="divide-y divide-line">
            @forelse(array_slice($o['needs_action']['posts'] ?? [], 0, 6) as $p)
                <button type="button" @if(! empty($p['item_id']))@click="openItem({{ $p['item_id'] }})"@endif class="w-full text-left px-4 py-2.5 flex items-center gap-3 hover:bg-black/[.02]">
                    {!! $pf($p['platform'] ?? null, 22) !!}<div class="min-w-0 flex-1"><p class="text-[13px] truncate">{{ $p['title'] ?? $p['text'] ?? 'Bài #'.$p['id'] }}</p><p class="text-[11.5px] text-danger">{{ $nm($p['reason'] ?? $p['hold_reason'] ?? $p['status'] ?? '') }}</p></div>
                </button>
            @empty
                <div class="px-4 py-8 text-center"><p class="text-[22px]">✓</p><p class="text-[13px] text-muted">Không có bài lỗi hay bị giữ lại</p></div>
            @endforelse
        </div>
        @if(($o['approvals_waiting'] ?? 0) > 0)<a href="{{ route($pr.'.mkt', ['tab' => 'approvals']) }}" class="block px-4 py-2.5 border-t border-line text-[13px] text-brand hover:bg-black/[.02]">{{ $o['approvals_waiting'] }} bài đang chờ duyệt →</a>@endif
    </div>
    <div class="p-card p-4">
        <p class="font-semibold mb-3">Hạn mức AI tháng này</p>
        @foreach(array_merge($o['quotas']['marketing'] ?? [], isset($o['quotas']['ai_money']) ? [$o['quotas']['ai_money']] : []) as $q)
            @php $money = $q['key'] === 'ai_monthly_micro_usd'; $fmt = fn ($v) => $money ? '$'.number_format($v / 1e6, 2) : number_format($v, 0, ',', '.'); $pct = $q['limit'] ? min(100, round(100 * $q['used'] / $q['limit'])) : 0; @endphp
            <div class="mb-3">
                <div class="flex justify-between text-[12.5px]"><span>{{ $quotaLabels[$q['key']] ?? $q['key'] }}</span><span class="tabular-nums text-muted">{{ $fmt($q['used']) }} / {{ $q['limit'] === null ? 'không giới hạn' : $fmt($q['limit']) }}</span></div>
                <div class="h-1.5 mt-1 rounded-full bg-black/[.06] overflow-hidden"><div class="h-full rounded-full {{ $pct > 85 ? 'bg-danger' : 'bg-brand' }}" style="width: {{ $q['limit'] === null ? 4 : max(2, $pct) }}%"></div></div>
            </div>
        @endforeach
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-3">
    <div class="p-card">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between"><p class="font-semibold">Bài nổi bật</p></div>
        <div class="divide-y divide-line">
            @forelse(array_slice($o['top_posts'] ?? [], 0, 5) as $p)
                <div class="px-4 py-2.5 flex items-center gap-3">{!! $pf($p['platform'] ?? null, 22) !!}<p class="text-[13px] flex-1 truncate">{{ $p['title'] ?? $p['text'] ?? '' }}</p>
                    <span class="text-[12px] text-muted tabular-nums">{{ number_format($p['engagement'] ?? (($p['likes'] ?? 0) + ($p['comments'] ?? 0) + ($p['shares'] ?? 0)), 0, ',', '.') }} tương tác</span>
                    @if(! empty($p['url']))<a href="{{ $p['url'] }}" target="_blank" rel="noopener" class="text-muted hover:text-brand"><x-portal.icon name="external" class="w-4 h-4"/></a>@endif</div>
            @empty
                <p class="px-4 py-8 text-center text-[13px] text-muted">Chưa có bài đã đăng có số liệu</p>
            @endforelse
        </div>
    </div>
    <div class="p-card">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between"><p class="font-semibold">Link nhiều click nhất</p><a href="{{ route($pr.'.mkt', ['tab' => 'links']) }}" class="text-[12px] text-brand hover:underline">Tất cả link →</a></div>
        <div class="divide-y divide-line">
            @forelse($topLinks as $l)
                <button type="button" @click="openLink({{ $l['id'] }})" class="w-full text-left px-4 py-2.5 flex items-center gap-3 hover:bg-black/[.02]">
                    <span class="p-stat-ic !w-8 !h-8 shrink-0"><x-portal.icon name="link" class="w-4 h-4"/></span>
                    <div class="min-w-0 flex-1"><p class="text-[13px] truncate">{{ $l['label'] ?: $l['destination'] }}</p><p class="text-[11.5px] text-muted truncate">{{ $l['short_url'] }}</p></div>
                    <span class="text-[13px] font-semibold tabular-nums">{{ number_format($l['clicks'], 0, ',', '.') }}</span>
                </button>
            @empty
                <p class="px-4 py-8 text-center text-[13px] text-muted">Chưa có link theo dõi — <a class="text-brand" href="{{ route($pr.'.mkt', ['tab' => 'links']) }}">tạo link</a> để đếm click từ bài đăng.</p>
            @endforelse
        </div>
    </div>
</div>
@if(! empty($perf['accounts']))
    <div class="p-card mt-3"><div class="px-4 py-3 border-b border-line font-semibold">Hiệu quả theo kênh (so kỳ trước)</div>
        <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Kênh</th><th class="text-right">Người theo dõi</th><th class="text-right">Bài</th><th class="text-right">Tương tác</th><th class="text-right">Tiếp cận</th></tr></thead><tbody>
            @foreach($perf['accounts'] as $a)
                <tr><td><span class="inline-flex items-center gap-2">{!! $pf($a['platform'] ?? null) !!}{{ $nm($a['name'] ?? '') }}</span></td>
                    @foreach(['followers', 'posts', 'engagement', 'reach'] as $k)@php $v = $a['numbers'][$k] ?? $a[$k] ?? null; $cur = is_array($v) ? ($v['value'] ?? $v['current'] ?? null) : $v; $chg = is_array($v) ? ($v['change'] ?? null) : null; @endphp
                        <td class="text-right tabular-nums">{{ $cur === null ? '—' : number_format($cur, 0, ',', '.') }}@if($chg !== null)<span class="ml-1 text-[11px] {{ $chg >= 0 ? 'text-[#16a34a]' : 'text-[#e11d48]' }}">{{ $chg >= 0 ? '▲' : '▼' }}{{ abs(round($chg)) }}%</span>@endif</td>@endforeach</tr>
            @endforeach
        </tbody></table></div></div>
@endif
