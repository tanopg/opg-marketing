@php
    use App\Models\Hub\HubPost;
    use App\Support\Hub\{Query, Text};
    $q = request()->query();
    $url = fn (array $set) => route($pr.'.hub', array_filter(array_merge($q, $set, ['page' => null]), fn ($v) => $v !== null && $v !== ''));
    $o = $overview;
    $maxViews = max(1, collect($o['trend'])->max('views'));
    $today = end($o['trend']); $yday = prev($o['trend']) ?: ['posts' => 0, 'views' => 0];
    $active = array_filter(['brand' => $q['brand'] ?? null, 'platform' => $q['platform'] ?? null, 'type' => $q['type'] ?? null, 'period' => $q['period'] ?? null, 'author' => $q['author'] ?? null, 'tag' => $q['tag'] ?? null, 'q' => $q['q'] ?? null]);
@endphp
@extends('portal.layout', ['title' => 'Content Hub', 'breadcrumbs' => ['Marketing' => null, 'Content Hub' => null], 'portal' => $pr])

{{-- Thư viện Content Hub — port tab "Thư viện" của hệ cũ (dữ liệu crawl qua dịch vụ marketing) --}}
@section('content')
@include('portal.content-hub._tabs')

<div class="grid gap-3 md:grid-cols-4 mb-3">
    <div class="p-card p-3"><p class="text-xs text-muted">Hôm nay</p><p class="text-xl font-semibold tabular-nums">{{ $today['posts'] }} bài</p>
        <p class="text-xs text-muted">👁 {{ Text::compact($today['views']) }} · hôm qua {{ $yday['posts'] }} bài</p></div>
    <div class="p-card p-3"><p class="text-xs text-muted">Creator đăng hôm nay</p><p class="text-xl font-semibold tabular-nums">{{ $today['creators'] }}</p>
        <p class="text-xs text-muted">tương tác {{ Text::compact($today['interactions']) }}</p></div>
    <div class="p-card p-3"><p class="text-xs text-muted">Toàn bộ thư viện</p><p class="text-xl font-semibold tabular-nums">{{ number_format($o['totals']['posts'], 0, ',', '.') }} bài</p>
        <p class="text-xs text-muted">video {{ $o['types']['video'] }} · ảnh {{ $o['types']['image'] }} · {{ $o['totals']['creators'] }} creator · 👁 {{ Text::compact($o['totals']['views']) }}</p></div>
    <div class="p-card p-3"><p class="text-xs text-muted mb-1">14 ngày (lượt xem bài đăng mỗi ngày)</p>
        <div class="flex items-end gap-[3px] h-12">@foreach($o['trend'] as $d)<span title="{{ \Illuminate\Support\Carbon::parse($d['day'])->format('d/m') }}: {{ $d['posts'] }} bài, {{ number_format($d['views'], 0, ',', '.') }} xem" class="flex-1 rounded-t bg-brand/70" style="height: {{ max(4, round($d['views'] / $maxViews * 100)) }}%"></span>@endforeach</div>
        <p class="text-[11px] text-muted mt-1">Cập nhật {{ $o['last_crawl'] ? \Illuminate\Support\Carbon::parse($o['last_crawl'])->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : 'chưa crawl' }}</p></div>
</div>

@if($o['hot']->isNotEmpty())
<div class="p-card p-3 mb-3">
    <p class="text-sm font-semibold mb-2">🔥 Bài nổi bật</p>
    <div class="flex gap-3 overflow-x-auto pb-1">
        @foreach($o['hot'] as $p)
            <a href="{{ $p->url }}" target="_blank" rel="noopener" class="shrink-0 w-28">
                <span class="block aspect-[3/4] rounded-lg bg-gray-100 overflow-hidden">@if($p->thumb())<img src="{{ $p->thumb() }}" alt="" loading="lazy" class="w-full h-full object-cover" onerror="this.remove()">@endif</span>
                <span class="block text-[11px] truncate mt-1">{{ '@'.$p->author }}</span><span class="block text-[11px] text-muted">👁 {{ Text::compact($p->views) }}</span>
            </a>
        @endforeach
    </div>
</div>
@endif

<div class="p-card">
    <form method="GET" class="flex flex-wrap items-center gap-2 p-3 border-b border-line text-sm">
        <input name="q" value="{{ $q['q'] ?? '' }}" placeholder="Tìm caption / creator" class="p-input h-9 w-56">
        <select name="brand" class="p-input h-9 w-40"><option value="">Mọi brand</option>@foreach($brands as $b)<option value="{{ $b->slug }}" @selected(($q['brand'] ?? '') === $b->slug)>{{ $b->name }}</option>@endforeach</select>
        <select name="platform" class="p-input h-9 w-36"><option value="">Mọi kênh</option>@foreach(HubPost::PLATFORMS as $k => $v)<option value="{{ $k }}" @selected(($q['platform'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        <select name="type" class="p-input h-9 w-28"><option value="">Mọi dạng</option><option value="video" @selected(($q['type'] ?? '') === 'video')>Video</option><option value="image" @selected(($q['type'] ?? '') === 'image')>Ảnh</option></select>
        <select name="period" class="p-input h-9 w-32"><option value="">Mọi lúc</option>@foreach(Query::PERIODS as $k => $v)<option value="{{ $k }}" @selected((int) ($q['period'] ?? 0) === $k)>{{ $v }}</option>@endforeach</select>
        @if($view === 'creators')
            <select name="csort" class="p-input h-9 w-32">@foreach(Query::CREATOR_SORTS as $k => $v)<option value="{{ $k }}" @selected($csort === $k)>{{ $v }}</option>@endforeach</select>
        @else
            <select name="sort" class="p-input h-9 w-36">@foreach(Query::SORTS as $k => $v)<option value="{{ $k }}" @selected($sort === $k)>{{ $v }}</option>@endforeach</select>
        @endif
        <input type="hidden" name="view" value="{{ $view }}">
        @foreach(['author', 'tag'] as $k)@if(! empty($q[$k]))<input type="hidden" name="{{ $k }}" value="{{ $q[$k] }}">@endif @endforeach
        <button class="p-btn-primary h-9">Lọc</button>
        @if($active)<a href="{{ route($pr.'.hub', ['view' => $view]) }}" class="text-xs text-muted hover:text-ink">Xoá lọc</a>@endif
        <span class="ml-auto inline-flex rounded-lg border border-line overflow-hidden text-xs">
            @foreach(['table' => 'Bảng', 'grid' => 'Lưới', 'creators' => 'Theo creator'] as $k => $v)<a href="{{ $url(['view' => $k]) }}" class="px-3 h-9 inline-flex items-center {{ $view === $k ? 'bg-ink text-white' : 'hover:bg-gray-50' }}">{{ $v }}</a>@endforeach
        </span>
    </form>
    @if($o['tags']->isNotEmpty())
        <div class="flex flex-wrap gap-1.5 px-3 py-2 border-b border-line">
            @foreach($o['tags'] as $t => $c)<a href="{{ $url(['tag' => ($q['tag'] ?? '') === $t ? null : $t]) }}" class="rounded-full border px-2.5 h-7 inline-flex items-center text-xs {{ ($q['tag'] ?? '') === $t ? 'bg-ink text-white border-ink' : 'border-line hover:border-ink' }}">#{{ $t }} <span class="ml-1 opacity-60">{{ $c }}</span></a>@endforeach
        </div>
    @endif
    @if(! empty($q['author']))<div class="px-3 py-2 text-xs border-b border-line">Đang xem bài của <b>{{ '@'.$q['author'] }}</b> · <a class="text-brand" href="{{ $url(['author' => null]) }}">bỏ lọc creator</a></div>@endif

    @if($view === 'creators')
        <div class="px-3 py-2 text-xs text-muted">{{ number_format($creators['total'], 0, ',', '.') }} creator</div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
            <thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Creator</th><th class="px-2 py-2">Kênh</th><th class="px-2 py-2 text-right">Bài</th><th class="px-2 py-2 text-right">Xem</th><th class="px-2 py-2 text-right">Xem/bài</th><th class="px-2 py-2 text-right">Thích</th><th class="px-2 py-2 text-right">B.luận</th><th class="px-2 py-2 text-right">Chia sẻ</th><th class="px-2 py-2 text-right">ER</th><th class="px-2 py-2">Bài cuối</th></tr></thead>
            <tbody>@forelse($creators['items'] as $c)
                <tr class="border-t border-line hover:bg-gray-50 cursor-pointer" onclick="location.href=@js($url(['author' => $c['author'], 'view' => 'table']))">
                    <td class="px-3 py-2"><div class="flex items-center gap-2"><span class="w-9 h-12 rounded bg-gray-100 overflow-hidden shrink-0">@if($c['thumb'])<img src="{{ $c['thumb'] }}" alt="" loading="lazy" class="w-full h-full object-cover" onerror="this.remove()">@endif</span><span><b>{{ '@'.$c['author'] }}</b><br><span class="text-muted text-xs">{{ $c['author_name'] }}</span></span></div></td>
                    <td class="px-2 py-2 text-xs">{!! collect($c['platforms'])->map(fn ($p) => \App\Support\BrandIcon::img($p, 12).' '.e(HubPost::PLATFORMS[$p] ?? $p))->join(', ') !!}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ $c['posts'] }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($c['views']) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($c['avg']) }}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($c['likes']) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($c['comments']) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($c['shares']) }}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ $c['er'] !== null ? $c['er'].'%' : '—' }}</td><td class="px-2 py-2 text-xs text-muted">{{ $c['latest']?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</td>
                </tr>
            @empty<tr><td colspan="10" class="px-3 py-8 text-center text-muted">Chưa có bài nào.</td></tr>@endforelse</tbody>
        </table></div>
        @if($creators['pages'] > 1)<div class="flex gap-2 p-3 text-sm">@for($i = 1; $i <= min($creators['pages'], 40); $i++)<a href="{{ route($pr.'.hub', array_merge($q, ['page' => $i])) }}" class="px-2 {{ $page === $i ? 'font-semibold text-brand' : 'text-muted' }}">{{ $i }}</a>@endfor</div>@endif
    @elseif($view === 'grid')
        <div class="px-3 py-2 text-xs text-muted">{{ number_format($posts->total(), 0, ',', '.') }} bài</div>
        <div class="grid gap-3 p-3 grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
            @forelse($posts as $p)@include('portal.content-hub._post-card', ['p' => $p, 'hot' => $o['hot_threshold']])@empty<p class="col-span-full py-8 text-center text-muted">Chưa có bài nào.</p>@endforelse
        </div>
        <div class="p-3">@include('portal.partials.pagination', ['paginator' => $posts])</div>
    @else
        <div class="px-3 py-2 text-xs text-muted">{{ number_format($posts->total(), 0, ',', '.') }} bài</div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
            <thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Bài</th><th class="px-2 py-2">Creator</th><th class="px-2 py-2">Brand</th><th class="px-2 py-2 text-right">Xem</th><th class="px-2 py-2 text-right">Thích</th><th class="px-2 py-2 text-right">B.luận</th><th class="px-2 py-2 text-right">Chia sẻ</th><th class="px-2 py-2 text-right">ER</th><th class="px-2 py-2">Đăng</th><th class="px-2 py-2"></th></tr></thead>
            <tbody>@forelse($posts as $p)
                <tr class="border-t border-line align-top" x-data="{ saved: @js(isset($saved[$p->id])) }">
                    <td class="px-3 py-2"><div class="flex gap-2 max-w-md"><a href="{{ $p->url }}" target="_blank" rel="noopener" class="relative w-12 h-16 rounded bg-gray-100 overflow-hidden shrink-0">@if($p->thumb())<img src="{{ $p->thumb() }}" alt="" loading="lazy" class="w-full h-full object-cover" onerror="this.remove()">@endif @if($p->views >= $o['hot_threshold'])<span class="absolute bottom-0 inset-x-0 bg-red-600 text-white text-[9px] text-center">HOT</span>@endif</a>
                        <div class="min-w-0"><span class="text-[11px] text-muted">{!! \App\Support\BrandIcon::img($p->platform, 12) !!} {{ HubPost::PLATFORMS[$p->platform] ?? $p->platform }}{{ $p->media_type === 'video' ? ' · video'.($p->duration ? ' '.$p->duration.'s' : '') : ' · '.($p->media_type === 'album' ? 'album' : 'ảnh') }}</span>
                            <p class="line-clamp-2">{{ $p->caption }}</p>
                            <p class="text-[11px] text-brand">@foreach($tags->filter($p->hashtags) as $t)<a href="{{ $url(['tag' => $t]) }}" class="mr-1">#{{ $t }}</a>@endforeach</p></div></div></td>
                    <td class="px-2 py-2"><a href="{{ $url(['author' => $p->author]) }}" class="font-medium hover:text-brand">{{ '@'.$p->author }}</a><br><span class="text-xs text-muted">{{ $p->author_name }}</span></td>
                    <td class="px-2 py-2 text-xs">{{ $p->brand?->name }}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($p->views) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($p->likes) }}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($p->comments) }}</td><td class="px-2 py-2 text-right tabular-nums">{{ Text::compact($p->shares) }}</td>
                    <td class="px-2 py-2 text-right tabular-nums">{{ $p->er() !== null ? $p->er().'%' : '—' }}</td>
                    <td class="px-2 py-2 text-xs text-muted whitespace-nowrap">{{ $p->published_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</td>
                    <td class="px-2 py-2 whitespace-nowrap text-right">
                        <button type="button" class="text-xs" :class="saved ? 'text-amber-600' : 'text-muted hover:text-ink'" x-text="saved ? '★' : '☆'" title="Lưu"
                                @click="fetch(@js(route($pr.'.hub.save', $p)), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(r => r.json()).then(d => saved = d.saved)"></button>
                        <a href="{{ $p->url }}" target="_blank" rel="noopener" class="text-xs text-brand ml-2">Mở</a>
                        <form method="POST" action="{{ route($pr.'.hub.hide', $p) }}" class="inline">@csrf<input type="hidden" name="hidden" value="1"><button class="text-xs text-muted hover:text-danger ml-2">Ẩn</button></form>
                    </td>
                </tr>
            @empty<tr><td colspan="10" class="px-3 py-8 text-center text-muted">Chưa có bài nào. Vào <a class="text-brand" href="{{ route('admin.hub.settings') }}">Cấu hình</a> chọn project listening, thêm brand rồi bấm Crawl ngay.</td></tr>@endforelse</tbody>
        </table></div>
        <div class="p-3">@include('portal.partials.pagination', ['paginator' => $posts])</div>
    @endif
</div>
@endsection
