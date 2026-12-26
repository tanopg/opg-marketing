{{-- Marketing › Hộp thư: bình luận / tin nhắn / đánh giá từ các kênh đã nối — lọc, mở luồng, soạn trả lời (gửi duyệt), AI gợi ý, đổi trạng thái --}}
@php use App\Support\Marketing\MarketingUi; @endphp
@if($inboxOff)
    <div class="p-card p-8 text-center max-w-2xl mx-auto">
        <span class="p-empty-icon mx-auto mb-3"><x-portal.icon name="chat" class="w-6 h-6"/></span>
        <p class="font-semibold text-[16px]">Hộp thư chưa được bật</p>
        <p class="text-[13.5px] text-muted mt-1 leading-relaxed">Hộp thư gom bình luận, tin nhắn và đánh giá từ Facebook Page, Instagram, TikTok… về một chỗ để trả lời. Tính năng này cần (1) bật Hộp thư cho tổ chức trên dịch vụ marketing và (2) có kênh đã nối ở tab <a class="text-brand" href="{{ route($pr.'.mkt', ['tab' => 'accounts']) }}">Kênh</a>. Bật xong, tin mới tự hiện ở đây.</p>
        @if(! count($acc['data'] ?? []))<p class="text-[12.5px] mt-3"><span class="p-tag-orange">Chưa có kênh nào được nối</span></p>@endif
    </div>
@else
<form method="GET" class="p-card p-3 mb-3 flex flex-wrap items-center gap-2 text-[13px]">
    <input type="hidden" name="tab" value="inbox">
    <div class="inline-flex rounded-xl bg-black/[.04] p-0.5">
        @foreach(['open' => 'Mới', 'replied' => 'Đã trả lời', 'done' => 'Xong', 'ignored' => 'Bỏ qua', 'all' => 'Tất cả'] as $k => $v)
            <a href="{{ $url(array_merge(request()->except(['tab', 'cursor']), ['status' => $k])) }}" class="px-3 h-8 inline-flex items-center rounded-[10px] {{ request('status', 'open') === $k ? 'bg-white shadow-btn font-semibold' : 'text-muted' }}">{{ $v }}</a>
        @endforeach
    </div>
    <input type="hidden" name="status" value="{{ request('status', 'open') }}">
    <select name="kind" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi loại</option>@foreach(MarketingUi::INBOX_KIND as $k => $v)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $v }}</option>@endforeach</select>
    <select name="category" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi chủ đề</option>@foreach(MarketingUi::INBOX_CATEGORY as $k => $v)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $v }}</option>@endforeach</select>
    <label class="grow min-w-[180px] relative"><x-portal.icon name="search" class="w-4 h-4 absolute left-2.5 top-2.5 text-muted"/><input name="q" value="{{ request('q') }}" class="p-input h-9 w-full !pl-8" placeholder="Tìm trong nội dung…"></label>
    @if(($meta['pending_reply_count'] ?? 0) > 0)<span class="p-tag-orange">{{ $meta['pending_reply_count'] }} trả lời chờ duyệt</span>@endif
</form>
<div class="p-card divide-y divide-line">
    @forelse($inbox as $m)
        <button type="button" @click="openInbox({{ $m['id'] }})" class="w-full text-left px-4 py-3 flex items-start gap-3 hover:bg-black/[.02]">
            <div class="relative shrink-0"><span class="p-avatar !w-9 !h-9">{{ mb_strtoupper(mb_substr($m['author_name'] ?? '?', 0, 1)) }}</span><span class="absolute -bottom-1 -right-1">{!! $pf($m['platform'] ?? null, 16) !!}</span></div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-[13.5px]">{{ $m['author_name'] ?? 'Ẩn danh' }}</span>
                    <span class="text-[11.5px] text-muted">{{ MarketingUi::INBOX_KIND[$m['kind']] ?? $m['kind'] }} · {{ $m['social_account']['name'] ?? $m['platform_label'] ?? '' }}</span>
                    @if($m['rating'])<span class="text-[12px] text-[#B54708]">{{ str_repeat('★', (int) $m['rating']) }}</span>@endif
                    @if(($m['priority'] ?? 'normal') === 'high')<span class="p-tag-red">Ưu tiên</span>@endif
                </div>
                <p class="text-[13px] mt-0.5 line-clamp-2">{{ $m['body'] }}</p>
                <div class="flex flex-wrap gap-1.5 mt-1.5">
                    {!! $tag(MarketingUi::INBOX_STATUS, $m['status']) !!}
                    @if($m['category'])<span class="p-tag-gray">{{ MarketingUi::INBOX_CATEGORY[$m['category']] ?? $m['category'] }}</span>@endif
                    @if($m['sentiment']){!! $tag(MarketingUi::SENTIMENT, $m['sentiment']) !!}@endif
                    @foreach($m['labels'] ?? [] as $lb)<span class="p-tag-blue">{{ $lb }}</span>@endforeach
                    @if(! empty($m['assigned_to']['name']))<span class="text-[11.5px] text-muted">→ {{ $nm($m['assigned_to']['name']) }}</span>@endif
                </div>
            </div>
            <span class="text-[11.5px] text-muted whitespace-nowrap">{{ $dt($m['platform_created_at'] ?? $m['created_at']) }}</span>
        </button>
    @empty
        @include('portal.partials.empty', ['title' => 'Không có tin nào', 'hint' => 'Tin mới từ các kênh đã nối sẽ hiện ở đây.'])
    @endforelse
</div>
@if(! empty($meta['next_cursor']))<div class="text-center mt-3"><a href="{{ $url(array_merge(request()->except('tab'), ['cursor' => $meta['next_cursor']])) }}" class="p-btn-default">Xem tiếp</a></div>@endif
@endif
