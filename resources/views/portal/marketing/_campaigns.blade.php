{{-- Marketing › Chiến dịch: danh sách (lọc, tìm), tiến độ từng chiến dịch, tạo (AI viết cả loạt bài), sửa tên, nhân bản, lưu trữ, xoá, xem bài + báo cáo --}}
@php use App\Support\Marketing\MarketingUi; @endphp
<form method="GET" class="p-card p-3 mb-3 flex flex-wrap items-center gap-2 text-[13px]">
    <input type="hidden" name="tab" value="campaigns">
    <label class="grow min-w-[200px] relative"><x-portal.icon name="search" class="w-4 h-4 absolute left-2.5 top-2.5 text-muted"/><input name="q" value="{{ request('q') }}" class="p-input h-9 w-full !pl-8" placeholder="Tìm chiến dịch…"></label>
    <select name="status" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi trạng thái</option>@foreach(MarketingUi::CAMPAIGN as $k => $v)@continue($k === 'archived')<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v[0] }}</option>@endforeach</select>
    <select name="archived" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Đang chạy</option><option value="1" @selected(request('archived') === '1')>Đã lưu trữ</option><option value="all" @selected(request('archived') === 'all')>Tất cả</option></select>
    <select name="sort" class="p-input h-9 !w-auto" onchange="this.form.submit()">@foreach(['-created_at' => 'Mới tạo trước', 'starts_on' => 'Bắt đầu sớm trước', '-starts_on' => 'Bắt đầu muộn trước', 'name' => 'Tên A–Z'] as $k => $v)<option value="{{ $k }}" @selected(request('sort', '-created_at') === $k)>{{ $v }}</option>@endforeach</select>
    <button type="button" class="p-btn-primary h-9 ml-auto" @click="newCampaign()"><x-portal.icon name="plus" class="w-4 h-4"/>Tạo chiến dịch</button>
</form>

<div class="grid gap-3">
@forelse($campaigns as $c)
    @php $pg = $c['progress'] ?? []; $tot = max(1, (int) ($pg['total'] ?? 0)); $plats = $c['form']['platforms'] ?? [];
        $seg = [['sent', '#16a34a', 'Đã đăng'], ['scheduled', '#8b5cf6', 'Đã lên lịch'], ['approved', '#3b82f6', 'Đã duyệt'], ['pending', '#f59e0b', 'Chờ duyệt'], ['rejected', '#e11d48', 'Bị trả lại'], ['draft', '#94a3b8', 'Nháp'], ['writing', '#c4b5fd', 'AI đang viết']]; @endphp
    <div class="p-card p-4 flex flex-wrap lg:flex-nowrap items-start gap-4 {{ $c['archived_at'] ? 'opacity-70' : '' }}">
        <div class="w-16 h-16 rounded-xl overflow-hidden bg-black/[.04] grid place-items-center shrink-0">
            @if(! empty($c['thumbnails'][0]['url']))<img src="{{ $hide($c['thumbnails'][0]['url']) }}" class="w-full h-full object-cover" alt="" onerror="this.remove()">@else<x-portal.icon name="bolt" class="w-6 h-6 text-muted"/>@endif
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="openCampaign({{ $c['id'] }})" class="font-semibold text-[15px] hover:text-brand text-left">{{ $c['title'] }}</button>
                {!! $tag(MarketingUi::CAMPAIGN, $c['archived_at'] ? 'archived' : ($c['campaign_status'] ?? null)) !!}
            </div>
            <p class="text-[12.5px] text-muted mt-0.5">{{ $c['project']['name'] ?? '' }} · {{ \Illuminate\Support\Carbon::parse($c['starts_on'])->format('d/m') }} – {{ \Illuminate\Support\Carbon::parse($c['ends_on'])->format('d/m/Y') }} · {{ $c['post_count'] }} bài × {{ count($plats) ?: 1 }} kênh
                @if(! empty($c['creator']['name'])) · tạo bởi {{ $nm($c['creator']['name']) }}@endif</p>
            @if(! empty($c['form']['brief']))<p class="text-[13px] mt-1.5 line-clamp-2">{{ $c['form']['brief'] }}</p>@endif
            <div class="mt-2.5 flex items-center gap-3">
                <div class="flex-1 max-w-[520px] h-2 rounded-full bg-black/[.06] overflow-hidden flex">
                    @foreach($seg as [$k, $col, $lb])@if(($pg[$k] ?? 0) > 0)<div title="{{ $lb }}: {{ $pg[$k] }}" style="width: {{ 100 * $pg[$k] / $tot }}%; background: {{ $col }}"></div>@endif @endforeach
                </div>
                <span class="text-[12px] text-muted whitespace-nowrap">{{ $pg['sent'] ?? 0 }}/{{ $pg['total'] ?? 0 }} đã đăng @if($pg['pending'] ?? 0)· <span class="text-[#B54708]">{{ $pg['pending'] }} chờ duyệt</span>@endif</span>
            </div>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            <div class="flex -space-x-1 mr-2">@foreach($plats as $p){!! $pf($p, 24) !!}@endforeach</div>
            <button type="button" class="p-btn-default p-btn-sm" @click="openCampaign({{ $c['id'] }})">Xem bài</button>
            <div class="relative" x-data="{ m: false }"><button type="button" @click="m = !m" @click.outside="m = false" class="p-btn-ghost p-btn-sm !px-1.5"><x-portal.icon name="dots" class="w-4 h-4"/></button>
                <div x-show="m" x-cloak class="p-menu right-0 mt-1 w-52">
                    <button type="button" class="p-menu-item" @click="m = false; duplicateCampaign({{ $c['id'] }})"><x-portal.icon name="copy" class="w-4 h-4"/>Nhân bản</button>
                    <a class="p-menu-item" href="{{ route($pr.'.mkt', ['tab' => 'items', 'plan' => $c['id']]) }}"><x-portal.icon name="list" class="w-4 h-4"/>Bài trong tab Nội dung</a>
                    <a class="p-menu-item" href="{{ route($pr.'.mkt', ['tab' => 'calendar', 'campaign' => $c['id'], 'month' => substr($c['starts_on'], 0, 7)]) }}"><x-portal.icon name="clock" class="w-4 h-4"/>Xem trên lịch</a>
                    <button type="button" class="p-menu-item" @click="m = false; campaignDo('{{ $c['archived_at'] ? 'campaign_unarchive' : 'campaign_archive' }}', @js(['id' => $c['id'], 'title' => $c['title']]))"><x-portal.icon name="folder" class="w-4 h-4"/>{{ $c['archived_at'] ? 'Khôi phục' : 'Lưu trữ' }}</button>
                    <button type="button" class="p-menu-item text-danger" @click="m = false; campaignDo('campaign_delete', @js(['id' => $c['id'], 'title' => $c['title']]))"><x-portal.icon name="trash" class="w-4 h-4"/>Xoá</button>
                </div></div>
        </div>
    </div>
@empty
    <div class="p-card">@include('portal.partials.empty', ['title' => request()->hasAny(['q', 'status']) ? 'Không có chiến dịch khớp bộ lọc' : 'Chưa có chiến dịch', 'hint' => 'Tạo chiến dịch: nhập mục tiêu, kênh, số bài và thời gian — AI viết cả loạt bài theo giọng thương hiệu, bạn duyệt rồi lên lịch.'])</div>
@endforelse
</div>
@if(($meta['last_page'] ?? 1) > 1)
    <div class="flex justify-center gap-2 mt-3">@for($p = 1; $p <= $meta['last_page']; $p++)<a href="{{ $url(array_merge(request()->except('tab'), ['page' => $p])) }}" class="p-btn-sm {{ ($meta['current_page'] ?? 1) === $p ? 'p-btn-primary' : 'p-btn-default' }}">{{ $p }}</a>@endfor</div>
@endif
