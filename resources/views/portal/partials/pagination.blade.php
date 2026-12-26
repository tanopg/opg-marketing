{{-- Chân bảng dùng chung: "1–50 / tổng" + chọn số dòng mỗi trang (App\Support\PerPage, mặc định 50) + số trang. Giữ mọi tham số URL (lọc, sắp xếp). Biến: $paginator --}}
@php
    $paginator->appends(request()->except('page'));
    $cur = $paginator->currentPage(); $last = $paginator->lastPage();
    $pages = collect([1, $cur - 1, $cur, $cur + 1, $last])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
    $perNow = $paginator->perPage();
    $perOpts = collect(\App\Support\PerPage::OPTIONS)->push($perNow)->unique()->sort()->values();
@endphp
@if($paginator->total() > 0)
<div class="flex flex-wrap items-center justify-between gap-2 text-[13px] text-muted w-full" data-sb-pager>
    <div class="flex items-center gap-2">
        <span class="tabular-nums">{{ number_format($paginator->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($paginator->lastItem() ?? 0, 0, ',', '.') }} / {{ number_format($paginator->total(), 0, ',', '.') }}</span>
        {{-- window.URL: trong onchange inline, "URL" là document.URL (chuỗi) → new URL() lỗi, chọn số dòng không tải lại. autocomplete=off: Back / bfcache không giữ giá trị cũ --}}
        <select class="h-7 rounded-md bg-white border border-line px-1.5 text-[13px]" title="Số dòng mỗi trang" autocomplete="off"
            onchange="const u = new window.URL(window.location.href); u.searchParams.set('per_page', this.value); u.searchParams.delete('page'); location.href = u.toString()">
            @foreach($perOpts as $n)<option value="{{ $n }}" @selected($perNow == $n)>{{ $n }} / trang</option>@endforeach
        </select>
    </div>
    @if($last > 1)
    <nav class="flex items-center gap-1 text-ink" aria-label="Phân trang">
        <a href="{{ $paginator->previousPageUrl() ?? '#' }}" rel="prev" aria-label="Trang trước ([)" title="Trang trước ([)" class="w-8 h-8 grid place-items-center rounded-full border border-line {{ $paginator->onFirstPage() ? 'opacity-40 pointer-events-none' : '' }}">‹</a>
        @foreach($pages as $i => $p)
            @if($i > 0 && $p - $pages[$i - 1] > 1)<span class="px-1">…</span>@endif
            <a href="{{ $paginator->url($p) }}" @if($p == $cur) aria-current="page" @endif class="w-8 h-8 grid place-items-center rounded-full {{ $p == $cur ? 'bg-navy text-white' : 'hover:bg-head' }}">{{ $p }}</a>
        @endforeach
        <a href="{{ $paginator->nextPageUrl() ?? '#' }}" rel="next" aria-label="Trang sau (])" title="Trang sau (])" class="w-8 h-8 grid place-items-center rounded-full border border-line {{ $paginator->hasMorePages() ? '' : 'opacity-40 pointer-events-none' }}">›</a>
    </nav>
    @endif
</div>
@endif
