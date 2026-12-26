@php use App\Models\Kol\{KolMessage, KolProduct}; $k = array_filter(request()->only('shop', 'q', 'f')); $filters = ['' => 'Tất cả', 'reply' => 'Cần trả lời', 'unread' => 'Chưa đọc', 'escalated' => 'Chuyển người', 'starred' => 'Gắn sao', 'archived' => 'Lưu trữ']; @endphp
@extends('portal.layout', ['title' => 'Hội thoại KOC', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Hội thoại' => null], 'portal' => $pr])

{{-- hộp thư IM shop ↔ KOC trên TikTok. Bước 2: người gửi tin / thẻ, AI chỉ soạn nháp (người duyệt rồi gửi), đánh dấu đọc / sao / lưu trữ khi shop đã chuyển sang hệ thống --}}
@section('content')
@include('portal.kolb._nav')
<div class="grid lg:grid-cols-[360px_1fr] gap-3">
    <div class="p-card flex flex-col min-h-[560px]">
        <form class="p-3 border-b border-line space-y-2">
            @if($shop)<input type="hidden" name="shop" value="{{ $shop }}">@endif
            <input name="q" value="{{ request('q') }}" class="p-input" placeholder="Tìm KOC / nội dung…">
            <div class="flex flex-wrap gap-1">@foreach($filters as $f => $label)
                <a href="{{ route($pr.'.kolb.inbox', array_filter(['shop' => $shop, 'q' => request('q'), 'f' => $f])) }}" class="px-2 h-7 inline-flex items-center rounded-full text-xs border {{ (string) request('f') === $f ? 'bg-brand text-white border-brand' : 'border-line text-muted hover:text-ink' }}">{{ $label }}</a>
            @endforeach</div>
        </form>
        <div class="flex-1 overflow-y-auto divide-y divide-line">
            @forelse($convs as $cv)
                <a href="{{ route($pr.'.kolb.inbox', $k + ['c' => $cv->id, 'page' => request('page')]) }}" class="flex gap-2.5 p-3 hover:bg-gray-50 {{ $current && $current->id === $cv->id ? 'bg-brand/5' : '' }}">
                    @include('portal.partials.avatar', ['src' => $cv->creator?->avatar_url ?? $cv->avatar_url, 'name' => $cv->name(), 'size' => 36])
                    <span class="flex-1 min-w-0">
                        <span class="flex items-center gap-1.5"><span class="font-medium truncate flex-1 text-sm">{{ $cv->name() }}</span><span class="text-[11px] text-muted shrink-0">{{ $cv->last_message_at?->format('d/m H:i') }}</span></span>
                        <span class="block text-xs text-muted truncate">{{ $cv->last_message_preview }}</span>
                        <span class="flex flex-wrap gap-1 mt-1">
                            @if($cv->needs_reply)<span class="p-tag-red">Cần trả lời</span>@endif @if($cv->escalated)<span class="p-tag-orange">Chuyển người</span>@endif
                            @if($cv->unread)<span class="p-tag-blue">{{ $cv->unread }}</span>@endif @if($cv->starred)<span class="text-amber-500 text-xs">★</span>@endif
                            @unless($shop)<span class="text-[11px] text-muted">{{ $cv->shop?->label() }}</span>@endunless
                        </span>
                    </span>
                </a>
            @empty<p class="p-4 text-sm text-muted">Không có hội thoại.</p>@endforelse
        </div>
        <div class="px-3 py-2 border-t border-line">@include('portal.partials.pagination', ['paginator' => $convs])</div>
    </div>
    <div class="p-card flex flex-col min-h-[560px]">
        @if($current)
            <div class="p-3 border-b border-line flex flex-wrap items-center gap-3">
                @include('portal.kolb._koc', ['c' => $current->creator, 'fallback' => ['username' => $current->username, 'avatarUrl' => $current->avatar_url], 'size' => 36])
                <span class="flex-1"></span>
                <span class="text-xs text-muted">{{ $current->shop?->label() }} · AI {{ $current->ai_enabled ? 'bật' : 'tắt' }}@if($current->escalation_reason) · Chuyển người: {{ $current->escalation_reason }}@endif</span>
            </div>
            <div class="flex-1 overflow-y-auto p-4 space-y-3 bg-gray-50 max-h-[70vh]" id="kolb-thread">
                @forelse($messages as $m)@php $out = $m->direction === 'out'; $ct = (array) $m->content; @endphp
                    @if($m->msg_type === 'NOTIFICATION')
                        <p class="text-center text-xs text-muted">{{ $m->text() }} · {{ $m->sent_at->format('H:i d/m') }}</p>
                    @else
                    <div class="flex {{ $out ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[75%] rounded-2xl px-3 py-2 text-sm {{ $out ? 'bg-brand text-white rounded-br-sm' : 'bg-white border border-line rounded-bl-sm' }}">
                            @if($m->msg_type === 'TEXT')<p class="whitespace-pre-line break-words">{{ $m->text() }}</p>
                            @elseif($m->msg_type === 'IMAGE' && ! empty($ct['url']))<button type="button" data-media="kolb-chat-{{ $current->id }}" data-src="{{ $ct['url'] }}" data-type="image" data-name="Ảnh trong hội thoại"><img src="{{ $ct['url'] }}" alt="" loading="lazy" class="max-w-[220px] max-h-[220px] rounded-lg"></button>
                            @elseif($m->msg_type === 'PRODUCT_CARD')@php $p = $products[$ct['product_id'] ?? ''] ?? null; @endphp
                                <div class="flex items-center gap-2">@if($p?->image_url)<img src="{{ $p->image_url }}" alt="" class="w-10 h-10 rounded object-cover">@endif
                                    <span><span class="text-xs opacity-80 block">Thẻ sản phẩm</span>{{ $p ? \Illuminate\Support\Str::limit($p->name, 60) : ($ct['product_id'] ?? '') }}</span></div>
                            @else<p class="italic opacity-90">{{ KolMessage::TYPES[$m->msg_type] ?? $m->msg_type }}@foreach($ct as $key => $v)@if(is_scalar($v)) · {{ $v }}@endif @endforeach</p>@endif
                            <p class="text-[10px] mt-1 {{ $out ? 'text-white/75 text-right' : 'text-muted' }}">{{ KolMessage::SENDERS[$m->sent_by] ?? $m->sent_by }} · {{ $m->sent_at->format('H:i d/m/Y') }}</p>
                        </div>
                    </div>
                    @endif
                @empty<p class="text-sm text-muted">Chưa có tin nhắn.</p>@endforelse
            </div>
            @php $live = in_array($current->kol_shop_id, $liveShops); $draft = session('kol_draft'); @endphp
            @if($live && $canManage)
                <div class="px-3 pt-2 flex flex-wrap gap-2 text-xs">
                    @if($current->unread)<form method="POST" action="{{ route($pr.'.kolb.read', $current) }}">@csrf<button class="p-btn-default h-8">Đánh dấu đã đọc</button></form>@endif
                    <form method="POST" action="{{ route($pr.'.kolb.status', $current) }}">@csrf<input type="hidden" name="starred" value="{{ $current->starred ? 0 : 1 }}"><button class="p-btn-default h-8">{{ $current->starred ? 'Bỏ sao' : '★ Gắn sao' }}</button></form>
                    @unless($current->archived)<form method="POST" action="{{ route($pr.'.kolb.status', $current) }}" onsubmit="return confirm('Lưu trữ hội thoại này trên TikTok?')">@csrf<input type="hidden" name="archived" value="1"><button class="p-btn-default h-8">Lưu trữ</button></form>
                    @else<form method="POST" action="{{ route($pr.'.kolb.status', $current) }}">@csrf<input type="hidden" name="archived" value="0"><button class="p-btn-default h-8">Bỏ lưu trữ</button></form>@endunless
                    <form method="POST" action="{{ route($pr.'.kolb.status', $current) }}">@csrf<input type="hidden" name="escalated" value="{{ $current->escalated ? 0 : 1 }}"><button class="p-btn-default h-8">{{ $current->escalated ? 'Bỏ chuyển người' : 'Chuyển người xử lý' }}</button></form>
                    <form method="POST" action="{{ route($pr.'.kolb.draft', $current) }}">@csrf<button class="p-btn-default h-8">✦ AI soạn nháp</button></form>
                </div>
                @if($draft && ! empty($draft['warnings']))<div class="mx-3 mt-2 p-2 rounded-lg bg-amber-50 text-amber-800 text-xs">@foreach($draft['warnings'] as $w)<p>⚠ {{ $w }}</p>@endforeach</div>@endif
                <form method="POST" action="{{ route($pr.'.kolb.send', $current) }}" class="p-3 flex flex-col gap-2" onsubmit="return confirm('Gửi tin này cho KOC trên TikTok?')">@csrf
                    <div class="flex gap-2">
                        <select name="type" class="p-input h-9 w-48"><option value="TEXT">Tin nhắn</option><option value="PRODUCT_CARD">Thẻ SP (mã SP TikTok)</option><option value="TARGET_COLLABORATION_CARD">Thẻ lời mời (mã lời mời)</option></select>
                        <span class="text-xs text-muted self-center">Tối đa 2.000 ký tự · không SĐT / email / link / kênh ngoài TikTok</span>
                    </div>
                    <textarea name="value" rows="3" maxlength="2000" required class="p-input" placeholder="Nhập tin nhắn…">{{ old('value', $draft['text'] ?? '') }}</textarea>
                    <div class="flex justify-end"><button class="p-btn-primary">Gửi</button></div>
                </form>
            @else
                <div class="p-3 border-t border-line text-xs text-muted">{{ $live ? 'Bạn chỉ có quyền xem.' : 'Shop chưa bật chạy thật — chỉ xem. Bật bằng opg:kol-live sau khi nạp khoá TikTok.' }}</div>
            @endif
        @else
            <p class="p-6 text-muted">Chọn một hội thoại.</p>
        @endif
    </div>
</div>
<script>document.getElementById('kolb-thread')?.scrollTo(0, 1e9);</script>
@endsection
