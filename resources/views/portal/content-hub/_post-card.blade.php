{{-- 1 bài (lưới / đã lưu): $p, $tags, $saved --}}
@php $isSaved = isset($saved[$p->id]); @endphp
<article class="p-card overflow-hidden flex flex-col" x-data="{ saved: @js($isSaved) }">
    <a href="{{ $p->url }}" target="_blank" rel="noopener" class="relative block aspect-[3/4] bg-gray-100 overflow-hidden" @if($p->thumb()) data-media="hub-posts" data-src="{{ $p->thumb() }}" data-type="image" data-name="{{ '@'.$p->author }} · {{ \Illuminate\Support\Str::limit($p->caption, 60) }}" data-meta="{{ $p->url }}" @endif>
        @if($p->thumb())<img src="{{ $p->thumb() }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">@endif
        <span class="absolute top-2 left-2 rounded bg-black/70 text-white text-[11px] px-1.5 py-0.5">{!! \App\Support\BrandIcon::img($p->platform, 12) !!} {{ \App\Models\Hub\HubPost::PLATFORMS[$p->platform] ?? $p->platform }}{{ $p->media_type === 'video' ? ' · video' : '' }}</span>
        @if(isset($hot) && $p->views >= $hot)<span class="absolute top-2 right-2 rounded bg-red-600 text-white text-[11px] px-1.5 py-0.5 font-semibold">HOT</span>@endif
    </a>
    <div class="p-2.5 flex-1 flex flex-col gap-1 text-[12px]">
        <div class="flex items-center gap-1"><b class="truncate">{{ '@'.$p->author }}</b><span class="ml-auto text-muted">{{ $p->published_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m') }}</span></div>
        <p class="line-clamp-2 text-muted">{{ $p->caption }}</p>
        <p class="tabular-nums">👁 {{ \App\Support\Hub\Text::compact($p->views) }} · ♥ {{ \App\Support\Hub\Text::compact($p->likes) }} · 💬 {{ \App\Support\Hub\Text::compact($p->comments) }}@if($p->er() !== null) · ER {{ $p->er() }}%@endif</p>
        <div class="mt-auto flex items-center gap-2 pt-1">
            <button type="button" class="text-xs" :class="saved ? 'text-amber-600' : 'text-muted hover:text-ink'"
                    @click="fetch(@js(route($pr.'.hub.save', $p)), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).then(r => r.json()).then(d => saved = d.saved)"
                    x-text="saved ? '★ Đã lưu' : '☆ Lưu'"></button>
            <button type="button" class="text-xs text-muted hover:text-ink" @click="navigator.clipboard.writeText(@js($p->url))">Copy link</button>
            <form method="POST" action="{{ route($pr.'.hub.hide', $p) }}" class="ml-auto">@csrf<input type="hidden" name="hidden" value="{{ $p->excluded_reason ? 0 : 1 }}">
                <button class="text-xs text-muted hover:text-danger">{{ $p->excluded_reason ? 'Hiện lại' : 'Ẩn' }}</button></form>
        </div>
    </div>
</article>
