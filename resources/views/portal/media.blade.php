@php
    use App\Http\Controllers\Portal\MediaController as M;
    $q0 = ['src' => $src, 'type' => $type, 'q' => $q ?: null, 'flat' => $flat ? 1 : null, 'sort' => request('sort')];
    $go = fn (array $set) => route('admin.media', array_filter(array_merge($q0, ['path' => $path ?: null], $set), fn ($v) => $v !== null && $v !== ''));
    $crumbs = $path === '' ? [] : explode('/', $path);
    $kb = fn ($b) => $b === null ? '' : ($b >= 1048576 ? round($b / 1048576, 1).' MB' : max(1, round($b / 1024)).' KB');
@endphp
@extends('portal.layout', ['title' => 'Media', 'breadcrumbs' => ['Nội dung' => null, 'Media' => null], 'portal' => 'admin'])

{{-- Media: file trên kho --}}
@section('content')
<div x-data="{ sel: [], viewing: null, copied: '' }">
    <div class="flex flex-wrap items-center gap-1 mb-3 border-b border-line">
        @foreach(count(M::SOURCES) > 1 ? M::SOURCES : [] as $k => [, $label])<a href="{{ route('admin.media', ['src' => $k]) }}" class="px-3 h-10 inline-flex items-center text-sm border-b-2 -mb-px {{ $src === $k ? 'border-brand text-brand font-medium' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}</a>@endforeach
    </div>

    <div class="p-card p-3 mb-3 flex flex-wrap items-center gap-2 text-sm">
        @if($src === 'opg')
            <div class="flex flex-wrap gap-1">@foreach(M::SHORTCUTS as $dir => $label)@php [$d0, $fl] = array_pad(explode('?', $dir), 2, null); @endphp<a href="{{ $go(['path' => $d0 ?: null, 'flat' => $fl ? 1 : null, 'page' => null]) }}" class="rounded-full px-3 h-8 inline-flex items-center border {{ $path === $d0 && (bool) $fl === $flat ? 'bg-ink text-white border-ink' : 'border-line hover:border-ink' }}">{{ $label }}</a>@endforeach</div>
        @endif
        <form method="GET" class="ml-auto flex items-center gap-2">
            <input type="hidden" name="src" value="{{ $src }}"><input type="hidden" name="path" value="{{ $path }}">@if($flat)<input type="hidden" name="flat" value="1">@endif
            <select name="sort" class="p-input h-8 w-44" onchange="this.form.submit()" title="Sắp xếp">@foreach(M::SORTS as $k => $v)<option value="{{ $k }}" @selected($sort === $k)>{{ $v }}</option>@endforeach</select>
            <select name="type" class="p-input h-8 w-32" onchange="this.form.submit()"><option value="">Mọi loại</option>@foreach(['image' => 'Ảnh', 'video' => 'Video', 'audio' => 'Âm thanh', 'doc' => 'Tài liệu'] as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach</select>
            <input name="q" value="{{ $q }}" placeholder="Tìm tên file trong thư mục" class="p-input h-8 w-56"><button class="p-btn-primary h-8">Tìm</button>
        </form>
    </div>

    <div class="p-card">
        <div class="flex flex-wrap items-center gap-2 p-3 border-b border-line text-sm">
            <a href="{{ $go(['path' => null, 'page' => null]) }}" class="text-brand">{{ M::SOURCES[$src][1] }}</a>
            @foreach($crumbs as $i => $c)<span class="text-muted">/</span><a href="{{ $go(['path' => implode('/', array_slice($crumbs, 0, $i + 1)), 'page' => null]) }}" class="{{ $i === count($crumbs) - 1 ? 'font-semibold' : 'text-brand' }}">{{ $c }}</a>@endforeach
            <span class="text-xs text-muted ml-2">{{ $dirs->count() }} thư mục · {{ number_format($total, 0, ',', '.') }} file</span>
            <a href="{{ $go(['flat' => $flat ? null : 1, 'page' => null]) }}" class="text-xs rounded-full border px-2.5 h-7 inline-flex items-center {{ $flat ? 'bg-ink text-white border-ink' : 'border-line' }}">{{ $flat ? 'Đang gộp mọi thư mục con' : 'Gộp mọi thư mục con' }}</a>
            @if($writable)
                <form method="POST" action="{{ route('admin.media.upload') }}" enctype="multipart/form-data" class="ml-auto flex items-center gap-2">@csrf<input type="hidden" name="path" value="{{ $path }}">
                    <input type="file" name="files[]" multiple required class="text-xs w-56"><button class="p-btn-primary h-8">Tải lên{{ $path ? ' vào /'.$path : '' }}</button></form>
                <form method="POST" action="{{ route('admin.media.delete') }}" x-show="sel.length" x-cloak onsubmit="return confirm('Xoá ' + this.querySelectorAll('input[name=\'paths[]\']').length + ' file? Link đang dùng ở nơi khác sẽ hỏng.')">@csrf
                    <template x-for="p in sel" :key="p"><input type="hidden" name="paths[]" :value="p"></template>
                    <button class="p-btn-ghost h-8 text-danger" x-text="'Xoá ' + sel.length + ' file'"></button></form>
            @else<span class="ml-auto text-xs text-muted">Chỉ xem — file của hệ cũ quản lý ở hệ cũ</span>@endif
        </div>
        @if($error)<p class="p-4 text-sm text-danger">Không đọc được kho: {{ $error }}</p>@endif
        <div class="p-3 grid gap-3 grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8">
            @foreach($dirs as $d)
                <a href="{{ $go(['path' => $d, 'page' => null]) }}" class="rounded-xl border border-line hover:border-brand p-3 flex flex-col items-center gap-1 text-center"><span class="text-3xl">📁</span><span class="text-xs truncate w-full" title="{{ basename($d) }}">{{ basename($d) }}</span></a>
            @endforeach
                        @foreach($items as $f)
                <div class="rounded-xl border overflow-hidden text-xs relative group" :class="sel.includes(@js($f['path'])) ? 'border-brand ring-2 ring-brand/30' : 'border-line'">
                    <button type="button" class="block w-full aspect-square bg-gray-100 relative overflow-hidden" data-media="media-page" data-src="{{ $f['url'] }}" data-type="{{ $f['type'] === 'doc' || $f['type'] === 'other' ? 'file' : $f['type'] }}" data-name="{{ $f['name'] }}" data-meta="{{ $f['path'] }} · {{ $kb($f['size']) }}">
                        @if($f['type'] === 'image')<img src="{{ $f['url'] }}" alt="" loading="lazy" class="w-full h-full object-cover" onerror="this.remove()">
                        @elseif($f['type'] === 'video')<video data-lazy-src="{{ $f['url'] }}#t=0.5" class="w-full h-full object-cover" muted preload="none"></video><span class="absolute inset-0 grid place-items-center text-white text-xl bg-black/20">▶</span>
                        @else<span class="absolute inset-0 grid place-items-center text-muted text-2xl">{{ ['audio' => '🎵', 'doc' => '📄'][$f['type']] ?? '📦' }}</span>@endif
                    </button>
                    @if($writable)<input type="checkbox" class="absolute top-2 left-2 w-4 h-4" :checked="sel.includes(@js($f['path']))" @change="$event.target.checked ? sel.push(@js($f['path'])) : sel.splice(sel.indexOf(@js($f['path'])), 1)">@endif
                    <div class="p-1.5"><p class="truncate" title="{{ $f['name'] }}">{{ $f['name'] }}</p>
                        <p class="text-muted flex items-center gap-1"><span>{{ $kb($f['size']) }}</span><button type="button" class="ml-auto text-brand" @click="navigator.clipboard.writeText(@js($f['url'])); copied = @js($f['path']); setTimeout(() => copied = '', 1500)" x-text="copied === @js($f['path']) ? 'Đã copy' : 'Copy link'"></button></p></div>
                </div>
            @endforeach
        </div>
        @if(! $dirs->count() && ! $items->count() && ! $error)<p class="p-8 text-center text-muted text-sm">Thư mục trống.</p>@endif
        @if($pages > 1)<div class="flex flex-wrap gap-2 p-3 text-sm">@for($i = 1; $i <= min($pages, 50); $i++)<a href="{{ $go(['page' => $i]) }}" class="px-2 {{ $page === $i ? 'font-semibold text-brand' : 'text-muted' }}">{{ $i }}</a>@endfor</div>@endif
    </div>

    <div x-show="viewing" x-cloak class="fixed inset-0 z-50 bg-black/80 grid place-items-center p-4" @click="viewing = null" @keydown.escape.window="viewing = null">
        <template x-if="viewing"><div class="max-w-[94vw] grid gap-2 justify-items-center" @click.stop>
            <template x-if="viewing.type === 'image'"><img :src="viewing.url" class="max-h-[80vh] rounded-xl"></template>
            <template x-if="viewing.type === 'video'"><video :src="viewing.url" class="max-h-[80vh] rounded-xl" controls autoplay></video></template>
            <template x-if="viewing.type === 'audio'"><audio :src="viewing.url" controls autoplay></audio></template>
            <div class="flex flex-wrap items-center gap-3 text-white text-sm"><span x-text="viewing.path"></span><a :href="viewing.url" target="_blank" class="underline">Mở tab mới</a><button type="button" class="underline" @click="navigator.clipboard.writeText(viewing.url)">Copy link</button></div>
        </div></template>
    </div>
</div>
<script>
// khung hình video: chỉ tải khi cuộn tới (tránh 120 video tải cùng lúc)
(() => { const io = new IntersectionObserver((es) => es.forEach((e) => { if (!e.isIntersecting) return; const v = e.target; v.preload = 'metadata'; v.src = v.dataset.lazySrc; io.unobserve(v); }), { rootMargin: '300px' });
  document.querySelectorAll('video[data-lazy-src]').forEach((v) => io.observe(v)); })();
</script>
@endsection
