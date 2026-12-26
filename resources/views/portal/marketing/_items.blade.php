{{-- Marketing › Nội dung: mọi bài / việc, lọc theo kênh, trạng thái, chiến dịch, hạn; bài chiến dịch viết chung cho nhiều kênh gom 1 dòng (mỗi kênh 1 biến thể) --}}
@php
    use App\Support\Marketing\MarketingUi;
    $cName = collect($campaignList)->pluck('name', 'id');
    $now = now();
@endphp
<form method="GET" class="p-card p-3 mb-3 flex flex-wrap items-end gap-2 text-[13px]">
    <input type="hidden" name="tab" value="items">
    <label class="grow min-w-[200px] relative"><x-portal.icon name="search" class="w-4 h-4 absolute left-2.5 top-2.5 text-muted"/>
        <input name="q" value="{{ $f['q'] ?? '' }}" class="p-input h-9 w-full !pl-8" placeholder="Tìm tiêu đề, nội dung…"></label>
    <select name="platform" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi kênh</option>@foreach(MarketingUi::POST_PLATFORMS as $p)<option value="{{ $p }}" @selected(($f['platform'] ?? '') === $p)>{{ MarketingUi::platform($p)['label'] }}</option>@endforeach</select>
    <select name="state" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi trạng thái</option>@foreach(MarketingUi::LIFECYCLE as $k => $v)@continue($k === 'archived')<option value="{{ $k }}" @selected(($f['state'] ?? '') === $k)>{{ $v[0] }}</option>@endforeach</select>
    <select name="plan" class="p-input h-9 max-w-[220px] !w-auto" onchange="this.form.submit()"><option value="">Mọi chiến dịch / kế hoạch</option>@foreach($campaignList as $c)<option value="{{ $c['id'] }}" @selected((int) ($f['plan'] ?? 0) === $c['id'])>{{ $c['name'] }}</option>@endforeach</select>
    <select name="assignee" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi người</option><option value="none" @selected(($f['assignee'] ?? '') === 'none')>Chưa giao</option></select>
    <label class="grid gap-0.5"><span class="text-[11px] text-muted">Hạn từ</span><input type="date" name="due_from" value="{{ $f['due_from'] ?? '' }}" class="p-input h-9 !w-auto" onchange="this.form.submit()"></label>
    <label class="grid gap-0.5"><span class="text-[11px] text-muted">đến</span><input type="date" name="due_to" value="{{ $f['due_to'] ?? '' }}" class="p-input h-9 !w-auto" onchange="this.form.submit()"></label>
    <select name="archived" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Đang dùng</option><option value="only" @selected(($f['archived'] ?? '') === 'only')>Đã lưu trữ</option></select>
    <button class="p-btn-default h-9">Lọc</button>
    @if(array_diff_key($f, ['archived' => 1]))<a href="{{ route($pr.'.mkt', ['tab' => 'items']) }}" class="p-btn-ghost h-9">Xoá lọc</a>@endif
</form>

<div class="flex items-center gap-2 mb-2 min-h-9">
    <p class="text-[13px] text-muted"><b class="text-ink">{{ number_format($itemCount, 0, ',', '.') }}</b> bài · {{ $groups->total() }} nhóm</p>
    <div x-show="selected.length" x-cloak class="flex items-center gap-1.5 ml-3 rounded-xl bg-black/[.04] px-2 py-1">
        <span class="text-[13px] font-medium mr-1" x-text="selected.length + ' đã chọn'"></span>
        <button type="button" class="p-btn-sm p-btn-default" @click="bulk('request_approval')">Gửi duyệt</button>
        @if(($f['archived'] ?? '') === 'only')<button type="button" class="p-btn-sm p-btn-default" @click="bulk('unarchive')">Bỏ lưu trữ</button>@else<button type="button" class="p-btn-sm p-btn-default" @click="bulk('archive')">Lưu trữ</button>@endif
        <button type="button" class="p-btn-sm p-btn-danger" @click="bulk('delete')">Xoá</button>
        <button type="button" class="p-btn-sm p-btn-ghost" @click="selected = []">Bỏ chọn</button>
    </div>
    <div class="ml-auto flex items-center gap-2">
        <select class="p-input h-8 text-[13px] !w-auto" onchange="location.href=this.value">
            <option value="{{ $url(array_merge(request()->except('page', 'tab'), ['sort' => 'due'])) }}" @selected(request('sort', 'due') === 'due')>Theo hạn đăng</option>
            <option value="{{ $url(array_merge(request()->except('page', 'tab'), ['sort' => 'new'])) }}" @selected(request('sort') === 'new')>Mới tạo trước</option>
        </select>
        <button type="button" class="p-btn-primary h-8 md:hidden" @click="openNew()"><x-portal.icon name="plus" class="w-4 h-4"/>Soạn</button>
    </div>
</div>

<div class="p-card overflow-hidden">
    <div class="overflow-x-auto"><table class="p-table">
        <thead><tr><th class="w-8"></th><th>Bài</th><th>Kênh &amp; trạng thái</th><th>Hạn đăng</th><th>Chiến dịch</th><th>Phụ trách</th><th class="w-10"></th></tr></thead>
        <tbody>
        @forelse($groups as $g)
            @php $i = $g[0]; $ids = $g->pluck('id')->all(); $due = $i['due_at'] ? \Illuminate\Support\Carbon::parse($i['due_at']) : null;
                $late = $due && $due->lt($now) && ! in_array($i['lifecycle']['state'] ?? '', ['sent', 'posted_manually', 'cancelled'], true) && $i['status'] !== 'done';
                $media = count($i['body']['media_ids'] ?? []); @endphp
            <tr class="group align-top">
                <td class="!pt-3.5"><input type="checkbox" :checked="@js($ids).every((x) => selected.includes(x))" @change="toggleSel(@js($ids))" class="rounded"></td>
                <td class="max-w-[460px]">
                    <button type="button" @click="openItem({{ $i['id'] }})" class="text-left block">
                        <span class="font-semibold text-[13.5px] hover:text-brand">{{ $i['title'] }}</span>
                        @if($i['type'] !== 'post')<span class="p-tag-gray ml-1">{{ MarketingUi::TYPES[$i['type']] ?? $i['type'] }}</span>@endif
                        @if(! empty($i['body']['text']) || ! empty($i['body']['notes']))<span class="block text-[12.5px] text-muted line-clamp-2 mt-0.5">{{ \Illuminate\Support\Str::limit($i['body']['text'] ?? $i['body']['notes'], 220) }}</span>@endif
                    </button>
                    <div class="flex flex-wrap gap-2 mt-1 text-[11.5px] text-muted">
                        @if($media)<span class="inline-flex items-center gap-1"><x-portal.icon name="image" class="w-3.5 h-3.5"/>{{ $media }} media</span>@endif
                        @foreach(array_slice($i['body']['hashtags'] ?? [], 0, 4) as $h)<span>#{{ $h }}</span>@endforeach
                        @if($i['archived_at'])<span class="p-tag-gray">Lưu trữ</span>@endif
                    </div>
                </td>
                <td>
                    <div class="flex flex-col gap-1.5">
                        @foreach($g as $v)
                            <button type="button" @click="openItem({{ $v['id'] }})" class="inline-flex items-center gap-2 rounded-lg hover:bg-black/[.04] px-1 -mx-1 py-0.5 text-left">
                                {!! $pf($v['body']['platform'] ?? null) !!}
                                {!! isset($v['lifecycle']['state']) ? $tag(MarketingUi::LIFECYCLE, $v['lifecycle']['state']) : $tag(MarketingUi::STATUS, $v['status'] ?? null) !!}
                                @if(($v['publish_summary']['next_publish_at'] ?? null))<span class="text-[11px] text-muted">{{ $dt($v['publish_summary']['next_publish_at']) }}</span>@endif
                            </button>
                        @endforeach
                    </div>
                </td>
                <td class="whitespace-nowrap {{ $late ? 'text-danger' : '' }}">@if($due){{ $due->timezone($tz)->format('H:i') }}<br><span class="text-[12px] {{ $late ? '' : 'text-muted' }}">{{ $due->timezone($tz)->format('d/m/Y') }}{{ $late ? ' · trễ' : '' }}</span>@else<span class="text-muted">—</span>@endif</td>
                <td class="max-w-[200px] text-[12.5px]">@if($i['plan_id'])<button type="button" @click="openCampaign({{ $i['plan_id'] }})" class="text-left hover:text-brand line-clamp-2">{{ $cName[$i['plan_id']] ?? 'Kế hoạch #'.$i['plan_id'] }}</button>@else<span class="text-muted">—</span>@endif</td>
                <td class="text-[12.5px] whitespace-nowrap">@if($i['assignee'])<span class="inline-flex items-center gap-1.5"><span class="p-avatar !w-6 !h-6 !text-[10px]">{{ mb_substr($nm($i['assignee']['name'] ?? '?'), 0, 1) }}</span>{{ $nm($i['assignee']['name'] ?? '') }}</span>@else<span class="text-muted">Chưa giao</span>@endif</td>
                <td class="text-right" x-data="{ m: false }">
                    <div class="relative inline-block"><button type="button" @click="m = !m" @click.outside="m = false" class="p-btn-ghost p-btn-sm !px-1.5"><x-portal.icon name="dots" class="w-4 h-4"/></button>
                        <div x-show="m" x-cloak class="p-menu right-0 mt-1 w-48 text-left">
                            <button type="button" class="p-menu-item" @click="m = false; openItem({{ $i['id'] }})"><x-portal.icon name="edit" class="w-4 h-4"/>Sửa</button>
                            <button type="button" class="p-menu-item" @click="m = false; act('item_duplicate', { id: {{ $i['id'] }} }, { reload: true }).catch(() => {})"><x-portal.icon name="copy" class="w-4 h-4"/>Nhân bản</button>
                            @if(($i['lifecycle']['state'] ?? '') === 'draft' || ($i['lifecycle']['state'] ?? '') === 'rejected')<button type="button" class="p-menu-item" @click="m = false; act('items_bulk', { bulk: 'request_approval', ids: @js($ids) }, { reload: true }).catch(() => {})"><x-portal.icon name="check" class="w-4 h-4"/>Gửi duyệt</button>@endif
                            <button type="button" class="p-menu-item" @click="m = false; act('items_bulk', { bulk: '{{ $i['archived_at'] ? 'unarchive' : 'archive' }}', ids: @js($ids) }, { reload: true }).catch(() => {})"><x-portal.icon name="folder" class="w-4 h-4"/>{{ $i['archived_at'] ? 'Bỏ lưu trữ' : 'Lưu trữ' }}</button>
                            <button type="button" class="p-menu-item text-danger" @click="m = false; deleteItem({{ $i['id'] }}, @js($i['title']))"><x-portal.icon name="trash" class="w-4 h-4"/>Xoá</button>
                        </div></div>
                </td>
            </tr>
        @empty
            @include('portal.partials.empty', ['colspan' => 7, 'title' => $f ? 'Không có bài khớp bộ lọc' : 'Chưa có bài nào', 'hint' => 'Bấm <b>Soạn bài</b> để viết bài cho Facebook, Instagram, TikTok… hoặc tạo <b>chiến dịch</b> để AI viết cả loạt bài.'])
        @endforelse
        </tbody>
    </table></div>
    @if($groups->hasPages())<div class="px-4 py-3 border-t border-line">@include('portal.partials.pagination', ['paginator' => $groups])</div>@endif
</div>
