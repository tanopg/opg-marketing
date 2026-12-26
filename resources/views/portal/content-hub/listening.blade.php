@php
    use App\Http\Controllers\Portal\ContentHubController as C;
    use App\Support\Hub\Text;
    $q = request()->query();
    $d = (array) ($data['data'] ?? $data ?? []);
    $pct = fn ($v) => $v === null ? 'mới' : (($v >= 0 ? '+' : '').round($v * 100).'%');
    $kpiLabels = ['mentions' => 'Lượt nhắc', 'posts' => 'Bài đăng', 'comment_mentions' => 'Bình luận', 'unique_authors' => 'Tác giả', 'views' => 'Lượt xem', 'interactions' => 'Tương tác', 'reactions' => 'Cảm xúc', 'shares' => 'Chia sẻ', 'buzz' => 'Buzz'];
    $sent = ['positive' => ['Tích cực', 'bg-emerald-500'], 'neutral' => ['Trung tính', 'bg-gray-400'], 'negative' => ['Tiêu cực', 'bg-red-500'], 'unknown' => ['Chưa rõ', 'bg-gray-200']];
@endphp
@extends('portal.layout', ['title' => 'Content Hub · Social listening', 'breadcrumbs' => ['Marketing' => null, 'Content Hub' => route($pr.'.hub'), 'Social listening' => null], 'portal' => $pr])

{{-- tab Social listening — xem thẳng dữ liệu project dịch vụ marketing (không lưu), như hệ cũ --}}
@section('content')
@include('portal.content-hub._tabs')
@if(! $ready)
    <div class="p-card p-6 text-sm">{{ $hasClient ? 'Chưa chọn project listening.' : 'Chưa có kết nối dịch vụ marketing.' }} Vào <a class="text-brand" href="{{ route($hasClient ? 'admin.hub.settings' : 'admin.mkt') }}">{{ $hasClient ? 'Content Hub › Cấu hình' : 'Marketing' }}</a> để thiết lập.</div>
@else
<div class="p-card p-3 mb-3 flex flex-wrap items-center gap-3 text-sm">
    <div><b>{{ $info['name'] ?? 'Project' }}</b> <span class="text-muted text-xs">· {{ $info['sources_count'] ?? count($info['sources'] ?? []) }} source · {{ number_format((int) ($info['mentions_count'] ?? 0), 0, ',', '.') }} mention · {{ $info['status'] ?? '' }}</span></div>
    <form method="GET" class="ml-auto flex flex-wrap items-center gap-2">
        <select name="days" class="p-input h-8 w-28">@foreach([7, 14, 30, 90] as $n)<option value="{{ $n }}" @selected((int) ($q['days'] ?? 30) === $n)>{{ $n }} ngày</option>@endforeach</select>
        <select name="platform" class="p-input h-8 w-32"><option value="">Mọi kênh</option>@foreach(\App\Models\Hub\HubPost::PLATFORMS as $k => $v)<option value="{{ $k }}" @selected(($q['platform'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        @if(in_array($view, ['feed', 'influencers'], true))
            <select name="sentiment" class="p-input h-8 w-32"><option value="">Mọi cảm xúc</option>@foreach(['positive', 'neutral', 'negative'] as $s)<option value="{{ $s }}" @selected(($q['sentiment'] ?? '') === $s)>{{ $sent[$s][0] }}</option>@endforeach</select>
            <input name="q" value="{{ $q['q'] ?? '' }}" placeholder="Tìm" class="p-input h-8 w-36">
        @endif
        <button class="p-btn-primary h-8">Xem</button>
    </form>
</div>
<div class="flex flex-wrap gap-1 mb-3 text-sm">
    @foreach(C::VIEWS as $k => $v)<a href="{{ route($pr.'.hub.listening', array_merge(array_intersect_key($q, array_flip(['days', 'platform'])), ['view' => $k])) }}" class="rounded-full px-3 h-8 inline-flex items-center border {{ $view === $k ? 'bg-ink text-white border-ink' : 'border-line hover:border-ink' }}">{{ $v }}</a>@endforeach
</div>
@if($error)<div class="p-card p-4 text-sm text-danger">{{ $error }}</div>@endif

@if($view === 'dashboard' && $d)
    <div class="grid gap-3 grid-cols-2 md:grid-cols-4 lg:grid-cols-5 mb-3">
        @foreach($kpiLabels as $k => $label)@if(isset($d['kpis'][$k]))
            <div class="p-card p-3"><p class="text-xs text-muted">{{ $label }}</p><p class="text-lg font-semibold tabular-nums">{{ Text::compact((float) $d['kpis'][$k]['value']) }}</p>
                <p class="text-xs {{ ($d['kpis'][$k]['change'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $pct($d['kpis'][$k]['change'] ?? null) }} so kỳ trước</p></div>
        @endif @endforeach
    </div>
    <div class="grid gap-3 lg:grid-cols-2 mb-3">
        @php $daily = (array) ($d['daily'] ?? []); $mx = max(1, collect($daily)->max('mentions')); @endphp
        <div class="p-card p-3"><p class="text-sm font-semibold mb-2">Lượt nhắc theo ngày</p>
            <div class="flex items-end gap-[2px] h-32">@foreach($daily as $x)<span class="flex-1 rounded-t bg-brand/70" style="height: {{ max(2, round(($x['mentions'] ?? 0) / $mx * 100)) }}%" title="{{ $x['day'] }}: {{ $x['mentions'] ?? 0 }} nhắc, {{ $x['interactions'] ?? 0 }} tương tác"></span>@endforeach</div></div>
        @php $s = (array) ($d['sentiment'] ?? []); $st = max(1, array_sum($s)); @endphp
        <div class="p-card p-3"><p class="text-sm font-semibold mb-2">Cảm xúc</p>
            <div class="flex h-4 rounded overflow-hidden mb-2">@foreach($sent as $k => [$l, $c])@if(($s[$k] ?? 0) > 0)<span class="{{ $c }}" style="width: {{ $s[$k] / $st * 100 }}%"></span>@endif @endforeach</div>
            <div class="flex flex-wrap gap-3 text-xs">@foreach($sent as $k => [$l, $c])<span><i class="inline-block w-2.5 h-2.5 rounded-full {{ $c }}"></i> {{ $l }} {{ $s[$k] ?? 0 }}</span>@endforeach</div>
            <p class="text-sm font-semibold mt-4 mb-1">Own / Paid / Earned</p>
            <div class="flex flex-wrap gap-3 text-xs">@foreach((array) ($d['media'] ?? []) as $m)<span>{{ ucfirst($m['media']) }}: {{ $m['mentions'] }} ({{ round(($m['share'] ?? 0) * 100) }}%)</span>@endforeach</div></div>
    </div>
    <div class="p-card overflow-x-auto"><table class="w-full text-[13px]"><thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Kênh</th><th class="px-2 py-2 text-right">Lượt nhắc</th><th class="px-2 py-2 text-right">Thay đổi</th><th class="px-2 py-2 text-right">Bài</th><th class="px-2 py-2 text-right">Bình luận</th><th class="px-2 py-2 text-right">Tương tác</th><th class="px-2 py-2 text-right">Lượt xem</th></tr></thead>
        <tbody>@foreach((array) ($d['by_platform'] ?? []) as $r)<tr class="border-t border-line"><td class="px-3 py-2">{!! \App\Support\BrandIcon::img($r['platform'] ?? null, 14) !!} {{ $r['platform'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $r['mentions'] }}</td><td class="px-2 py-2 text-right">{{ $pct($r['change'] ?? null) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $r['posts'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $r['comment_mentions'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($r['interactions']) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($r['views']) }}</td></tr>@endforeach</tbody></table></div>
@elseif($view === 'hashtag-trends')
    @php $rows = (array) ($d['data'] ?? $d); @endphp
    <div class="p-card overflow-x-auto"><table class="w-full text-[13px]"><thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Hashtag</th><th class="px-2 py-2 text-right">Lượt nhắc</th><th class="px-2 py-2 text-right">Tương tác</th><th class="px-2 py-2 text-right">Thay đổi</th></tr></thead>
        <tbody>@forelse($rows as $r)<tr class="border-t border-line"><td class="px-3 py-2">#{{ $r['tag'] ?? '' }} @if(! empty($r['rising']))<span class="text-[10px] rounded bg-emerald-100 text-emerald-700 px-1">đang lên</span>@endif</td><td class="px-2 py-2 text-right">{{ $r['mentions'] ?? 0 }}</td><td class="px-2 py-2 text-right">{{ Text::compact((float) ($r['interactions'] ?? 0)) }}</td><td class="px-2 py-2 text-right">{{ $pct($r['change'] ?? null) }}</td></tr>@empty<tr><td colspan="4" class="px-3 py-6 text-center text-muted">Chưa có dữ liệu.</td></tr>@endforelse</tbody></table></div>
@elseif($view === 'topics')
    @php $rows = collect((array) ($d['data'] ?? $d)); $mx = max(1, $rows->max('count')); @endphp
    <div class="p-card p-4 flex flex-wrap gap-2 items-baseline">@forelse($rows as $t)<span class="rounded px-1.5" style="font-size: {{ 12 + round(($t['count'] ?? 0) / $mx * 16) }}px" title="{{ $t['count'] ?? 0 }} lần · {{ $t['kind'] ?? '' }}">{{ $t['term'] ?? '' }}</span>@empty<span class="text-muted text-sm">Chưa có dữ liệu.</span>@endforelse</div>
@elseif($view === 'peaks')
    @forelse((array) ($d['data'] ?? $d) as $pk)
        <div class="p-card p-3 mb-2 text-sm"><b>{{ $pk['day'] ?? '' }}</b> — {{ $pk['mentions'] ?? 0 }} lượt nhắc (gấp {{ round((float) ($pk['ratio'] ?? 0), 1) }} lần bình thường), {{ Text::compact((float) ($pk['interactions'] ?? 0)) }} tương tác
            <p class="text-xs text-muted mt-1">Hashtag: {{ collect($pk['top_hashtags'] ?? [])->map(fn ($h) => '#'.$h['tag'])->join(' ') }} · Tác giả: {{ collect($pk['top_authors'] ?? [])->map(fn ($a) => '@'.($a['handle'] ?? ''))->join(', ') }}</p>
            <div class="flex flex-wrap gap-2 mt-2">@foreach(array_slice((array) ($pk['top_posts'] ?? []), 0, 6) as $m)<a href="{{ $m['url'] ?? '#' }}" target="_blank" rel="noopener" class="text-xs text-brand truncate max-w-xs">{{ '@'.($m['author_handle'] ?? '') }}: {{ \Illuminate\Support\Str::limit($m['text'] ?? '', 60) }}</a>@endforeach</div></div>
    @empty<div class="p-card p-6 text-center text-muted text-sm">Chưa có đỉnh thảo luận.</div>@endforelse
@elseif($view === 'feed')
    <div class="p-card divide-y divide-line">
        @forelse((array) ($data['data'] ?? []) as $m)
            <div class="p-3 flex gap-3 text-sm">
                @if(! empty($m['thumbnail_url']))<img src="{{ $m['thumbnail_url'] }}" alt="" loading="lazy" class="w-14 h-14 rounded object-cover shrink-0" onerror="this.remove()">@endif
                <div class="min-w-0 flex-1"><p class="text-xs text-muted">{!! \App\Support\BrandIcon::img($m['platform'] ?? null, 12) !!} {{ $m['platform'] ?? '' }} · {{ ($m['kind'] ?? '') === 'comment' ? 'bình luận' : 'bài' }} · <b class="text-ink">{{ '@'.($m['author_handle'] ?? '') }}</b> · {{ ! empty($m['published_at']) ? \Illuminate\Support\Carbon::parse($m['published_at'])->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : '' }}@if(! empty($m['sentiment'])) · {{ $sent[$m['sentiment']][0] ?? $m['sentiment'] }}@endif</p>
                    <p class="line-clamp-3">{{ $m['text'] ?? '' }}</p>
                    <p class="text-xs text-muted">👁 {{ Text::compact((float) ($m['views'] ?? 0)) }} · ♥ {{ Text::compact((float) ($m['likes'] ?? 0)) }} · 💬 {{ $m['comments'] ?? 0 }} · <a href="{{ $m['url'] ?? '#' }}" target="_blank" rel="noopener" class="text-brand">Mở</a></p></div>
            </div>
        @empty<p class="p-6 text-center text-muted text-sm">Chưa có bài nhắc tới.</p>@endforelse
    </div>
    @php $meta = (array) ($data['meta'] ?? []); @endphp
    @if(($meta['last_page'] ?? 1) > 1)<div class="flex gap-3 p-3 text-sm">@if(($meta['current_page'] ?? 1) > 1)<a class="text-brand" href="{{ route($pr.'.hub.listening', array_merge($q, ['view' => 'feed', 'page' => $meta['current_page'] - 1])) }}">← Trước</a>@endif<span class="text-muted">Trang {{ $meta['current_page'] }} / {{ $meta['last_page'] }}</span>@if($meta['current_page'] < $meta['last_page'])<a class="text-brand" href="{{ route($pr.'.hub.listening', array_merge($q, ['view' => 'feed', 'page' => $meta['current_page'] + 1])) }}">Sau →</a>@endif</div>@endif
@elseif($view === 'influencers')
    <div class="p-card overflow-x-auto"><table class="w-full text-[13px]"><thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Tác giả</th><th class="px-2 py-2">Kênh</th><th class="px-2 py-2 text-right">Follower</th><th class="px-2 py-2 text-right">Lượt nhắc</th><th class="px-2 py-2 text-right">Tương tác</th><th class="px-2 py-2 text-right">Lượt xem</th><th class="px-2 py-2">Gần nhất</th></tr></thead>
        <tbody>@forelse((array) ($data['data'] ?? []) as $r)<tr class="border-t border-line"><td class="px-3 py-2">@if(! empty($r['url']))<a class="text-brand" href="{{ $r['url'] }}" target="_blank" rel="noopener">{{ '@'.($r['handle'] ?? '') }}</a>@else{{ '@'.($r['handle'] ?? '') }}@endif<br><span class="text-xs text-muted">{{ $r['name'] ?? '' }}</span></td><td class="px-2 py-2">{!! \App\Support\BrandIcon::img($r['platform'] ?? null, 14) !!} {{ $r['platform'] ?? '' }}</td><td class="px-2 py-2 text-right tabular-nums">{{ isset($r['followers']) ? Text::compact((float) $r['followers']) : '—' }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $r['mentions'] ?? 0 }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact((float) ($r['interactions'] ?? 0)) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact((float) ($r['views'] ?? 0)) }}</td><td class="px-2 py-2 text-xs text-muted">{{ ! empty($r['last_at']) ? \Illuminate\Support\Carbon::parse($r['last_at'])->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') : '' }}</td></tr>@empty<tr><td colspan="7" class="px-3 py-6 text-center text-muted">Chưa có dữ liệu.</td></tr>@endforelse</tbody></table></div>
@endif
@endif
@endsection
