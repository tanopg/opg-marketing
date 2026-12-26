{{-- Tất cả thông báo của tôi: chuông chỉ hiện 10 cái mới nhất; ở đây lọc chưa đọc / đã đọc / theo loại (data.category — App\Support\NoticeCategory), tìm chữ,
     bấm dòng = đánh dấu đã đọc rồi mở; nút đánh dấu đọc / chưa đọc, xoá 1 cái, xoá mọi thông báo đã đọc. --}}
@php $C = \App\Support\NoticeCategory::class; @endphp
@extends('portal.layout', ['title' => 'Thông báo', 'titleCount' => $total, 'breadcrumbs' => ['Thông báo' => null], 'portal' => $portal])

@section('actions')
    @if($readCount)<form method="POST" action="{{ route('portal.notifications.delete', [$portal, 'read']) }}" onsubmit="return confirm('Xoá {{ $readCount }} thông báo đã đọc?')">@csrf @method('DELETE')<button class="p-btn-default"><x-portal.icon name="trash" class="w-4 h-4"/>Xoá thông báo đã đọc ({{ $readCount }})</button></form>@endif
    @if($unread)<form method="POST" action="{{ route('portal.notifications.read', $portal) }}">@csrf<button class="p-btn-default"><x-portal.icon name="check" class="w-4 h-4"/>Đánh dấu đã đọc tất cả ({{ $unread }})</button></form>@endif
@endsection

@section('content')
<form class="p-card px-4 py-3 mb-3 flex flex-wrap items-center gap-3 text-[13px]">
    <div class="flex rounded-md border border-line overflow-hidden">
        @foreach(['' => 'Tất cả', 'unread' => 'Chưa đọc ('.$unread.')', 'read' => 'Đã đọc'] as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['f' => $k ?: null, 'page' => null]) }}" class="px-3 h-8 grid place-items-center {{ (string) request('f') === $k ? 'bg-brand text-white' : 'hover:bg-head' }}">{{ $l }}</a>
        @endforeach
    </div>
    @if(request('f'))<input type="hidden" name="f" value="{{ request('f') }}">@endif
    @if($cat)<input type="hidden" name="cat" value="{{ $cat }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Tìm trong tiêu đề / nội dung" class="p-input h-8 w-64">
    <button class="p-btn-primary h-8">Tìm</button>
    @if($counts->count() > 1)
        <div class="w-full flex flex-wrap gap-1.5">
            <a href="{{ request()->fullUrlWithQuery(['cat' => null, 'page' => null]) }}" class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-full border {{ $cat ? 'border-line hover:bg-head' : 'bg-brand text-white border-brand' }}">Mọi loại</a>
            @foreach($counts as $k => $n)
                <a href="{{ request()->fullUrlWithQuery(['cat' => $k, 'page' => null]) }}" class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-full border {{ $cat === $k ? 'bg-brand text-white border-brand' : 'border-line hover:bg-head' }}"><x-portal.icon :name="$C::ICONS[$k]" class="w-3.5 h-3.5"/>{{ $C::LABELS[$k] }} <span class="opacity-60">{{ $n }}</span></a>
            @endforeach
        </div>
    @endif
</form>
<div class="p-card">
    <div class="divide-y divide-line">
        @forelse($items as $n)
            @php $k = $C::of($n->data['url'] ?? null, $n->data['category'] ?? null); @endphp
            <div class="group flex gap-3 px-4 py-3 hover:bg-head {{ $n->read_at ? '' : 'bg-brand/[.04]' }}">
                <a href="{{ route('portal.notifications.open', [$portal, $n->id]) }}" class="flex gap-3 min-w-0 flex-1">
                    <span class="grid place-items-center w-8 h-8 rounded-lg shrink-0 {{ $n->read_at ? 'bg-head text-muted' : 'bg-brand/10 text-brand' }}"><x-portal.icon :name="$C::ICONS[$k]" class="w-4 h-4"/></span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-start gap-2"><span class="flex-1 font-medium text-[13.5px]">{{ $n->data['title'] ?? '' }}</span>
                            <span class="p-tag-{{ $C::COLORS[$k] }} shrink-0">{{ $C::LABELS[$k] }}</span>
                            <span class="text-xs text-muted whitespace-nowrap" title="{{ $n->created_at->format('d/m/Y H:i') }}">{{ $n->created_at->format('d/m/Y H:i') }} · {{ $n->created_at->diffForHumans() }}</span>
                            @unless($n->read_at)<span class="mt-1.5 w-2 h-2 rounded-full bg-brand shrink-0"></span>@endunless</span>
                        @if(! empty($n->data['body']))<span class="block text-[13px] text-muted mt-0.5 whitespace-pre-line">{{ $n->data['body'] }}</span>@endif
                        @if($n->read_at)<span class="block text-[11.5px] text-muted mt-1">Đã đọc {{ $n->read_at->format('d/m/Y H:i') }}</span>@endif
                    </span>
                </a>
                <span class="flex items-start gap-1 shrink-0 opacity-60 group-hover:opacity-100">
                    <form method="POST" action="{{ route('portal.notifications.toggle', [$portal, $n->id]) }}">@csrf<button class="p-btn-ghost p-btn-sm" title="{{ $n->read_at ? 'Đánh dấu chưa đọc' : 'Đánh dấu đã đọc' }}"><x-portal.icon :name="$n->read_at ? 'bell' : 'check'" class="w-3.5 h-3.5"/></button></form>
                    <form method="POST" action="{{ route('portal.notifications.delete', [$portal, $n->id]) }}" onsubmit="return confirm('Xoá thông báo này?')">@csrf @method('DELETE')<button class="p-btn-ghost p-btn-sm" title="Xoá"><x-portal.icon name="trash" class="w-3.5 h-3.5"/></button></form>
                </span>
            </div>
        @empty
            <div class="p-empty !py-10"><span class="p-empty-icon"><x-portal.icon name="bell" class="w-5 h-5"/></span><p class="font-medium">Không có thông báo</p></div>
        @endforelse
    </div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $items])</div>
</div>
@endsection
