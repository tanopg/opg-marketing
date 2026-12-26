{{-- Marketing › Duyệt: hàng chờ duyệt theo chiến dịch — xem trước như bài thật; Duyệt / Duyệt & lên lịch / Từ chối (lý do) / duyệt hàng loạt (token có quyền marketing.approve; chưa có → hộp hướng dẫn + mở trên dịch vụ); Trả lại kèm lý do luôn dùng được --}}
@php
    use App\Support\Marketing\MarketingUi;
    $cName = collect($campaignList)->pluck('name', 'id');
    $byPlan = collect($approvals)->groupBy(fn ($i) => $i['plan_id'] ?? 0);
@endphp
<div class="p-card p-4 mb-3 flex flex-wrap items-center gap-3 text-[13px]">
    <span class="p-stat-ic shrink-0"><x-portal.icon name="shield" class="w-4 h-4"/></span>
    <div class="flex-1 min-w-[260px]">
        <p class="font-semibold text-[14px]">{{ $meta['total'] ?? count($approvals) }} bài chờ duyệt</p>
        <p class="text-muted">Xem, sửa, <b>Duyệt</b>, <b>Duyệt &amp; lên lịch</b>, <b>Từ chối</b> kèm lý do — ngay tại đây. Duyệt cần token của kết nối có quyền <code class="text-[12px]">marketing.approve</code>; chưa có thì hệ thống chỉ cách cấp, hoặc bấm mở trên trang dịch vụ.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if(count($approvals))<button type="button" class="p-btn-default" @click="toggleSel(@js(collect($approvals)->pluck('id')->values()))" x-text="selected.length === {{ count($approvals) }} ? 'Bỏ chọn' : 'Chọn tất cả'"></button>@endif
        <a href="{{ $dash('marketing/approvals') }}" target="_blank" rel="noopener" class="p-btn-ghost"><x-portal.icon name="external" class="w-4 h-4"/>Mở trên dịch vụ</a>
    </div>
</div>
{{-- thanh duyệt hàng loạt --}}
<div x-show="selected.length" x-cloak x-transition class="sticky top-16 z-20 p-card px-4 py-2.5 mb-3 flex flex-wrap items-center gap-2 text-[13px] border-brand/40 bg-[#EFF8FF]">
    <span class="font-semibold" x-text="'Đã chọn ' + selected.length + ' bài'"></span>
    <button type="button" class="p-btn-primary p-btn-sm ml-auto" :disabled="busy" @click="approveSelected()"><x-portal.icon name="check" class="w-4 h-4"/><span x-text="doing === 'bulk' ? 'Đang duyệt…' : 'Duyệt ' + selected.length + ' bài'"></span></button>
    <button type="button" class="p-btn-ghost p-btn-sm" @click="selected = []">Bỏ chọn</button>
</div>

@forelse($byPlan as $plan => $list)
    <div class="mb-4">
        <div class="flex items-center gap-2 mb-2">
            <p class="font-semibold text-[14px]">{{ $plan ? ($cName[$plan] ?? 'Kế hoạch #'.$plan) : 'Bài lẻ' }}</p><span class="p-count">{{ $list->count() }}</span>
            @if($plan)<button type="button" class="text-[12px] text-brand hover:underline" @click="openCampaign({{ $plan }})">Xem chiến dịch</button>@endif
        </div>
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach($list as $i)
                @php $b = $i['body'] ?? []; $p = MarketingUi::platform($b['platform'] ?? null); @endphp
                <div class="p-card flex flex-col transition" :class="selected.includes({{ $i['id'] }}) ? 'ring-2 ring-brand/60' : ''" x-data="{ more: false }">
                    <div class="px-4 pt-3 pb-2 flex items-center gap-2 border-b border-line">
                        <input type="checkbox" class="shrink-0" title="Chọn để duyệt hàng loạt" :checked="selected.includes({{ $i['id'] }})" @change="toggleSel([{{ $i['id'] }}])">
                        {!! $pf($b['platform'] ?? null, 26) !!}
                        <div class="min-w-0 flex-1"><p class="text-[12px] font-semibold">{{ $p['label'] }}</p><p class="text-[11.5px] text-muted">{{ $i['due_at'] ? 'Dự kiến '.$dt($i['due_at'], 'H:i d/m/Y') : 'Chưa có giờ đăng' }}</p></div>
                        {!! $tag(MarketingUi::LIFECYCLE, $i['lifecycle']['state'] ?? 'pending') !!}
                    </div>
                    <div class="px-4 py-3 flex-1">
                        <p class="font-semibold text-[13.5px] mb-1">{{ $i['title'] }}</p>
                        <p class="text-[13px] whitespace-pre-line leading-relaxed" :class="more ? '' : 'line-clamp-5'">{{ $b['text'] ?? 'Bài chưa có nội dung.' }}</p>
                        @if(mb_strlen($b['text'] ?? '') > 260)<button type="button" class="text-[12px] text-brand" @click="more = !more" x-text="more ? 'Thu gọn' : 'Xem thêm'"></button>@endif
                        @if(! empty($b['hashtags']))<p class="text-[12.5px] text-brand mt-1.5">{{ collect($b['hashtags'])->map(fn ($h) => '#'.$h)->implode(' ') }}</p>@endif
                        @if(! empty($b['cta']))<p class="text-[12px] mt-1.5"><span class="text-muted">Kêu gọi:</span> {{ $b['cta'] }}</p>@endif
                        <div class="flex flex-wrap gap-3 mt-2 text-[11.5px] text-muted">
                            @if(count($b['media_ids'] ?? []))<span class="inline-flex items-center gap-1"><x-portal.icon name="image" class="w-3.5 h-3.5"/>{{ count($b['media_ids']) }} media</span>@endif
                            @if($p['limit'] && mb_strlen($b['text'] ?? '') > $p['limit'])<span class="text-danger">Quá {{ number_format($p['limit']) }} ký tự</span>@endif
                            @if($i['approval_requested_at'])<span>Gửi duyệt {{ $dt($i['approval_requested_at']) }}{{ ! empty($i['approval_requested_by']['name']) ? ' · '.$nm($i['approval_requested_by']['name']) : '' }}</span>@endif
                        </div>
                    </div>
                    <div class="px-3 py-2.5 border-t border-line flex flex-wrap items-center gap-1.5">
                        <button type="button" class="p-btn-primary p-btn-sm" :disabled="busy" @click="approveItem({{ $i['id'] }}, @js($i['updated_at'] ?? null), @js($i['title']))"><x-portal.icon name="check" class="w-4 h-4"/><span x-text="doing === 'a{{ $i['id'] }}' ? 'Đang duyệt…' : 'Duyệt'"></span></button>
                        <button type="button" class="p-btn-default p-btn-sm" title="Duyệt rồi chọn kênh + giờ đăng (hoặc đăng ngay)" @click="approveAndSchedule({{ $i['id'] }})">Duyệt &amp; lên lịch</button>
                        <button type="button" class="p-btn-default p-btn-sm text-danger" :disabled="busy" @click="rejectItem({{ $i['id'] }}, @js($i['updated_at'] ?? null), @js($i['title']))"><span x-text="doing === 'r{{ $i['id'] }}' ? 'Đang gửi…' : 'Từ chối'"></span></button>
                        <div class="ml-auto flex items-center gap-0.5">
                            <button type="button" class="p-btn-ghost p-btn-sm !px-1.5" title="Trả lại kèm lý do (ghi vào trao đổi, chuyển về Đang làm)" @click="returnItem({{ $i['id'] }}, @js($i['title']))"><x-portal.icon name="clock-back" class="w-4 h-4"/></button>
                            <a href="{{ $dash('marketing/items/'.$i['id']) }}" target="_blank" rel="noopener" class="p-btn-ghost p-btn-sm !px-1.5" title="Mở bài trên trang dịch vụ"><x-portal.icon name="external" class="w-4 h-4"/></a>
                            <button type="button" class="p-btn-ghost p-btn-sm" @click="openItem({{ $i['id'] }})"><x-portal.icon name="edit" class="w-4 h-4"/>Xem &amp; sửa</button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="p-card">@include('portal.partials.empty', ['title' => 'Không còn bài chờ duyệt', 'hint' => 'Bài gửi duyệt (từ tab Nội dung hoặc AI viết xong chiến dịch) sẽ hiện ở đây.'])</div>
@endforelse
@if(($meta['last_page'] ?? 1) > 1)
    <div class="flex justify-center gap-2 mt-2">
        @for($p = 1; $p <= $meta['last_page']; $p++)<a href="{{ $url(['page' => $p]) }}" class="p-btn-sm {{ ($meta['current_page'] ?? 1) === $p ? 'p-btn-primary' : 'p-btn-default' }}">{{ $p }}</a>@endfor
    </div>
@endif
