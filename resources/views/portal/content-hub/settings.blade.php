@php use App\Models\Hub\{HubPost, HubSyncRun}; $tz = 'Asia/Ho_Chi_Minh'; @endphp
@extends('portal.layout', ['title' => 'Content Hub · Cấu hình', 'breadcrumbs' => ['Marketing' => null, 'Content Hub' => route($pr.'.hub'), 'Cấu hình' => null], 'portal' => $pr])

{{-- cấu hình Content Hub — project dịch vụ marketing, kênh + số bài, lịch tự động, crawl ngay, brand, công cụ, nhật ký crawl --}}
@section('content')
@include('portal.content-hub._tabs')
@if($errors->any())<div class="p-card p-3 mb-3 text-sm text-danger">{{ $errors->first() }}</div>@endif
@if($missing)<div class="p-card p-3 mb-3 text-sm bg-amber-50">Chưa crawl được: {{ $missing }}</div>@endif

<div class="grid gap-3 lg:grid-cols-2">
    <form method="POST" action="{{ route($pr.'.hub.settings.save') }}" class="p-card p-4 grid gap-3 text-sm">@csrf
        <p class="font-semibold">Nguồn dữ liệu: social listening</p>
        @if(! $hasClient)
            <p class="text-muted">Chưa có kết nối dịch vụ marketing — xem ở <a class="text-brand" href="{{ route($pr.'.mkt') }}">Marketing</a>.</p>
        @else
            <label class="grid gap-1"><span class="text-xs text-muted">Project listening (hashtag brand sẽ được thêm làm source của project này)</span>
                <select name="listening_project_id" class="p-input h-9"><option value="">— chọn project —</option>
                    @foreach($projects as $p)<option value="{{ $p['id'] }}" @selected($setting->listening_project_id === (string) $p['id'])>{{ $p['name'] ?? $p['id'] }} ({{ $p['mentions_count'] ?? 0 }} mention)</option>@endforeach
                    @if($setting->listening_project_id && ! collect($projects)->contains('id', $setting->listening_project_id))<option value="{{ $setting->listening_project_id }}" selected>{{ $setting->listening_project_id }}</option>@endif
                </select></label>
            @if($projectError)<p class="text-xs text-danger">Không lấy được danh sách project: {{ $projectError }}</p>@endif
        @endif
        <div><p class="text-xs text-muted mb-1">Kênh crawl · số bài tối đa mỗi source / lượt</p>
            <div class="grid grid-cols-2 gap-2">@foreach(collect(HubPost::PLATFORMS)->only(HubPost::CRAWL_PLATFORMS) as $k => $v)
                <label class="flex items-center gap-2 rounded-lg border border-line px-2 h-9"><input type="checkbox" name="platforms[{{ $k }}][enabled]" value="1" @checked($crawl['platforms'][$k]['enabled'] ?? false)> <span class="flex-1">{{ $v }}</span>
                    <input type="number" min="1" max="1000" name="platforms[{{ $k }}][results]" value="{{ $crawl['platforms'][$k]['results'] ?? 50 }}" class="p-input h-7 w-20"></label>
            @endforeach</div>
            <p class="text-[11px] text-muted mt-1">Facebook chỉ có source trang (không theo hashtag); Shopee ở nguồn listening là đánh giá, không có bài nên không có ở đây.</p></div>
        <div class="grid grid-cols-3 gap-2 items-end">
            <label class="flex items-center gap-2 h-9"><input type="hidden" name="auto_enabled" value="0"><input type="checkbox" name="auto_enabled" value="1" @checked($crawl['auto']['enabled'])> Tự crawl</label>
            <label class="grid gap-1"><span class="text-xs text-muted">Mỗi (ngày)</span><input type="number" min="1" max="60" name="interval_days" value="{{ $crawl['auto']['interval_days'] }}" class="p-input h-9"></label>
            <label class="grid gap-1"><span class="text-xs text-muted">Lúc (giờ VN)</span><input type="number" min="0" max="23" name="hour" value="{{ $crawl['auto']['hour'] }}" class="p-input h-9"></label>
        </div>
        @if($next)<p class="text-xs text-muted">Lần tự chạy tới: {{ $next->timezone($tz)->format('H:i d/m/Y') }}</p>@endif
        <button class="p-btn-primary h-9 justify-self-start">Lưu cấu hình</button>
    </form>

    <form method="POST" action="{{ route($pr.'.hub.sync') }}" class="p-card p-4 grid gap-3 text-sm">@csrf
        <p class="font-semibold">Crawl ngay</p>
        <div class="flex flex-wrap gap-2">@foreach(collect(HubPost::PLATFORMS)->only(HubPost::CRAWL_PLATFORMS) as $k => $v)@if($crawl['platforms'][$k]['enabled'] ?? false)<label class="flex items-center gap-1.5 rounded-full border border-line px-3 h-8"><input type="checkbox" name="platforms[]" value="{{ $k }}" checked> {{ $v }}</label>@endif @endforeach</div>
        <div class="grid grid-cols-2 gap-2">
            <label class="grid gap-1"><span class="text-xs text-muted">Chỉ brand</span><select name="brand_id" class="p-input h-9"><option value="">Mọi brand</option>@foreach($brands->where('is_active', true) as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            <label class="grid gap-1"><span class="text-xs text-muted">Bài đăng từ ngày (trống = từ lần trước)</span><input type="date" name="since" class="p-input h-9"></label>
        </div>
        <label class="flex items-center gap-2"><input type="checkbox" name="sync_only" value="1"> Chỉ đồng bộ dữ liệu đã có (không kích crawl mới)</label>
        <button class="p-btn-primary h-9 justify-self-start" @disabled($running || $missing)>{{ $running ? 'Đang có lượt chạy…' : 'Crawl ngay' }}</button>
        <div class="border-t border-line pt-3 flex flex-wrap gap-2">
            <button form="hub-refilter" class="p-btn-ghost h-8">Lọc lại toàn bộ bài</button>
            <button form="hub-images" class="p-btn-ghost h-8">Tải ảnh bài về kho</button>
        </div>
    </form>
</div>
<form id="hub-refilter" method="POST" action="{{ route($pr.'.hub.refilter') }}">@csrf</form>
<form id="hub-images" method="POST" action="{{ route($pr.'.hub.images') }}">@csrf</form>

<div class="p-card mt-3" x-data="{ edit: null }">
    <div class="flex items-center p-3 border-b border-line"><p class="font-semibold text-sm flex-1">Brand theo dõi</p><button type="button" class="p-btn-primary h-8" @click="edit = { id: null, name: '', slug: '', hashtags: '', keywords: '', store_id: '', is_active: true }">Thêm brand</button></div>
    <table class="w-full text-[13px]"><thead class="bg-gray-50 text-muted text-left"><tr><th class="px-3 py-2">Brand</th><th class="px-2 py-2">Hashtag (crawl)</th><th class="px-2 py-2">Từ khoá (lọc)</th><th class="px-2 py-2">Gian hàng</th><th class="px-2 py-2 text-right">Bài hiện / tổng</th><th class="px-2 py-2"></th></tr></thead>
        <tbody>@forelse($brands as $b)
            <tr class="border-t border-line {{ $b->is_active ? '' : 'opacity-60' }}"><td class="px-3 py-2"><b>{{ $b->name }}</b><br><span class="text-xs text-muted">{{ $b->slug }}{{ $b->is_active ? '' : ' · tắt' }}</span></td>
                <td class="px-2 py-2 text-xs">{{ collect($b->hashtags)->map(fn ($t) => '#'.$t)->join(' ') }}</td><td class="px-2 py-2 text-xs">{{ collect($b->keywords)->join(', ') ?: '(theo hashtag)' }}</td>
                <td class="px-2 py-2 text-xs">{{ $stores->firstWhere('id', $b->store_id)?->name }}</td><td class="px-2 py-2 text-right tabular-nums">{{ $b->visible_count }} / {{ $b->posts_count }}</td>
                <td class="px-2 py-2 text-right"><button type="button" class="text-xs text-brand" @click="edit = @js(['id' => $b->id, 'name' => $b->name, 'slug' => $b->slug, 'hashtags' => implode(', ', (array) $b->hashtags), 'keywords' => implode(', ', (array) $b->keywords), 'store_id' => $b->store_id, 'is_active' => $b->is_active])">Sửa</button></td></tr>
        @empty<tr><td colspan="6" class="px-3 py-6 text-center text-muted">Chưa có brand. Thêm brand (vd Tên hãng, hashtag tenhang) để bắt đầu crawl.</td></tr>@endforelse</tbody></table>
    <div x-show="edit" x-cloak class="border-t border-line p-3">
        <form method="POST" :action="edit && edit.id ? @js(url('admin/marketing/content-hub/brands')) + '/' + edit.id : @js(route($pr.'.hub.brand'))" class="grid gap-2 md:grid-cols-6 text-sm items-end">@csrf
            <label class="grid gap-1 md:col-span-1"><span class="text-xs text-muted">Tên</span><input name="name" x-model="edit && edit.name" required class="p-input h-9"></label>
            <label class="grid gap-1"><span class="text-xs text-muted">Mã (slug)</span><input name="slug" x-model="edit && edit.slug" placeholder="tự sinh" class="p-input h-9"></label>
            <label class="grid gap-1 md:col-span-2"><span class="text-xs text-muted">Hashtag (phẩy)</span><input name="hashtags" x-model="edit && edit.hashtags" required placeholder="tenhang, tenhangbag" class="p-input h-9"></label>
            <label class="grid gap-1"><span class="text-xs text-muted">Từ khoá lọc (phẩy)</span><input name="keywords" x-model="edit && edit.keywords" placeholder="trống = hashtag" class="p-input h-9"></label>
            <label class="grid gap-1"><span class="text-xs text-muted">Gian hàng</span><select name="store_id" x-model="edit && edit.store_id" class="p-input h-9"><option value="">—</option>@foreach($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
            <label class="flex items-center gap-2 h-9"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" :checked="edit && edit.is_active"> Đang theo dõi</label>
            <div class="md:col-span-5 flex gap-2"><button class="p-btn-primary h-9">Lưu brand</button><button type="button" class="p-btn-ghost h-9" @click="edit = null">Huỷ</button></div>
        </form>
    </div>
</div>

<div class="p-card mt-3">
    <p class="font-semibold text-sm p-3 border-b border-line">Nhật ký crawl (8 lượt gần nhất)</p>
    @forelse($runs as $r)
        <details class="border-t border-line first:border-t-0 text-sm" @if($r->status === 'running') open x-data="{ log: @js($r->log), done: false }" x-init="const t = setInterval(async () => { const d = await (await fetch(@js(route($pr.'.hub.run', $r)))).json(); log = d.log; if (d.finished) { clearInterval(t); location.reload(); } }, 5000)" @endif>
            <summary class="px-3 py-2 cursor-pointer flex flex-wrap gap-2 items-center"><b>#{{ $r->id }}</b> <span>{{ HubSyncRun::TRIGGERS[$r->trigger] ?? $r->trigger }}</span>
                <span class="rounded px-1.5 text-xs {{ ['running' => 'bg-amber-100 text-amber-800', 'success' => 'bg-emerald-100 text-emerald-800', 'failed' => 'bg-red-100 text-red-700'][$r->status] ?? '' }}">{{ HubSyncRun::STATUSES[$r->status] ?? $r->status }}</span>
                <span class="text-xs text-muted">{{ $r->started_at->timezone($tz)->format('H:i d/m') }}{{ $r->finished_at ? ' → '.$r->finished_at->timezone($tz)->format('H:i') : '' }} · {{ implode(', ', (array) ($r->options['platforms'] ?? [])) }}{{ $r->user ? ' · '.$r->user->name : '' }}</span></summary>
            @if($r->status === 'running')<pre class="px-3 pb-3 text-xs whitespace-pre-wrap" x-text="log"></pre>@else<pre class="px-3 pb-3 text-xs whitespace-pre-wrap">{{ $r->log }}</pre>@endif
        </details>
    @empty<p class="p-6 text-center text-muted text-sm">Chưa crawl lần nào.</p>@endforelse
</div>
@endsection
