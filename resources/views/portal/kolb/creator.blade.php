@php
    use App\Models\Kol\{KolCreator, KolDeal, KolInvitation, KolSample, KolProduct, KolContentStat};
    $c = $creator; $k = request()->only('shop');
    $tabs = ['profile' => 'Hồ sơ & chỉ số', 'deals' => 'Deal', 'invitations' => 'Lời mời', 'samples' => 'Mẫu', 'conversations' => 'Hội thoại', 'performance' => 'Nội dung & hiệu quả'];
@endphp
@extends('portal.layout', ['title' => $c->name(), 'breadcrumbs' => ['Booking KOL (TikTok)' => route($pr.'.kolb'), 'KOC' => route($pr.'.kolb.creators'), $c->name() => null], 'portal' => $pr])

{{-- trang KOC — hồ sơ marketplace, deal, lời mời, mẫu TikTok, hội thoại, hiệu quả; liên kết creator hệ thống / Danh bạ KOL --}}
@section('content')
@include('portal.kolb._nav')
<div class="p-card p-4 mb-3 flex flex-wrap items-center gap-4">
    @include('portal.partials.avatar', ['src' => $c->avatar_url, 'name' => $c->name(), 'size' => 64])
    <div class="flex-1 min-w-[240px]">
        <h1 class="text-lg font-bold">{{ $c->name() }}</h1>
        <p class="text-sm text-muted">@if($c->username)<a href="{{ $c->profileUrl() }}" target="_blank" rel="noopener" class="hover:text-brand">{{ '@'.$c->username }} ↗</a> · @endif open id <span class="font-mono text-xs">{{ $c->creator_user_id }}</span> · {{ $c->shop?->label() }}</p>
        <div class="flex flex-wrap gap-1.5 mt-2">
            @if($c->score !== null)<span class="p-tag-blue">Điểm {{ $c->score }}</span>@endif
            @if($c->eligibility)<span class="p-tag-{{ $c->eligibility === 'ok' ? 'green' : 'gray' }}">{{ KolCreator::ELIGIBILITY[$c->eligibility] ?? $c->eligibility }}</span>@endif
            @if($c->saved_at)<span class="p-tag-green">Đã lưu {{ $c->saved_at->format('d/m/Y') }}</span>@endif
            @foreach($c->groups() as $g)<span class="p-tag-purple">{{ $g->name }}</span>@endforeach
            @if($c->partner)<span class="p-tag-orange">Đối tác: {{ $c->partner->name }}</span>@elseif($c->mcn_name)<span class="p-tag-orange">MCN: {{ $c->mcn_name }}</span>@endif
        </div>
    </div>
    <div class="grid grid-cols-3 gap-4 text-center">
        <div><p class="text-xs text-muted">Follower</p><p class="font-bold tabular-nums">{{ number_format($c->followers, 0, ',', '.') }}</p></div>
        <div><p class="text-xs text-muted">GMV 30 ngày</p><p class="font-bold tabular-nums">{{ $c->gmv30d ? vnd($c->gmv30d) : '—' }}</p></div>
        <div><p class="text-xs text-muted">GMV affiliate cho shop</p><p class="font-bold tabular-nums">{{ $perf && $perf->g ? vnd((int) $perf->g) : '—' }}</p></div>
    </div>
</div>
@if($canManage)
@php $live = in_array($c->kol_shop_id, $liveShops); @endphp
<div class="p-card p-4 mb-3 text-sm space-y-2">
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="font-semibold flex-1">Thao tác</h3>
        <form method="POST" action="{{ route($pr.'.kolb.eligibility', $c) }}">@csrf<button class="p-btn-default h-8">Kiểm tra đủ điều kiện mời</button></form>
        @unless($live)<span class="text-xs text-muted">Shop chưa bật chạy thật: chưa nhắn / mời được</span>@endunless
    </div>
    @if($live)
    <details class="border border-line rounded-lg"><summary class="px-3 py-2 cursor-pointer font-medium">Nhắn tin cho KOC</summary>
        <form method="POST" action="{{ route($pr.'.kolb.message', $c) }}" class="p-3 space-y-2" onsubmit="return confirm('Gửi tin này cho KOC trên TikTok?')">@csrf
            <textarea name="text" rows="3" maxlength="2000" required class="p-input" placeholder="Không SĐT / email / link / kênh ngoài TikTok">{{ old('text') }}</textarea>
            <div class="flex justify-end"><button class="p-btn-primary">Gửi tin</button></div></form>
    </details>
    <details class="border border-line rounded-lg"><summary class="px-3 py-2 cursor-pointer font-medium">Gửi lời mời hợp tác (target collaboration)</summary>
        <form method="POST" action="{{ route($pr.'.kolb.invite', $c) }}" class="p-3 space-y-3" onsubmit="return confirm('Gửi lời mời hợp tác cho KOC này trên TikTok? Hoa hồng là cam kết tiền với KOC.')">@csrf
            <div class="grid md:grid-cols-3 gap-3">
                <label class="block"><span class="text-xs text-muted">Tên lời mời (TikTok rút ≤ 30 ký tự kèm @username)</span><input name="name" value="{{ old('name') }}" required maxlength="100" class="p-input"></label>
                <label class="block"><span class="text-xs text-muted">Hạn lời mời</span><input type="date" name="expires" value="{{ old('expires', now()->addDays(30)->toDateString()) }}" required class="p-input"></label>
                <div class="flex flex-col gap-1 pt-4"><label class="inline-flex items-center gap-2"><input type="checkbox" name="free_sample" value="1" @checked(old('free_sample'))> Tặng mẫu miễn phí</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="sample_exempt" value="1" @checked(old('sample_exempt'))> Mẫu không cần duyệt</label></div>
            </div>
            <div><p class="text-xs text-muted mb-1">Sản phẩm + % hoa hồng (để trống = không mời SP đó; mặc định / sàn / trần ở tab SP affiliate)</p>
                <div class="max-h-60 overflow-y-auto border border-line rounded-lg divide-y divide-line">
                    @forelse($shopProducts as $p)<label class="flex items-center gap-2 px-2 py-1.5">@if($p->image_url)<img src="{{ $p->image_url }}" alt="" class="w-8 h-8 rounded object-cover">@endif
                        <span class="flex-1 text-xs">{{ \Illuminate\Support\Str::limit($p->name, 80) }} <span class="text-muted">· sàn {{ KolProduct::rate($p->min_rate) }} · trần {{ KolProduct::rate($p->max_rate) }}</span></span>
                        <input name="products[{{ $p->tiktok_product_id }}]" value="{{ old('products.'.$p->tiktok_product_id) }}" placeholder="{{ $p->default_rate ? $p->default_rate / 100 : '%' }}" class="p-input h-8 w-20 text-right" inputmode="decimal"><span class="text-xs">%</span></label>
                    @empty<p class="p-2 text-xs text-muted">Chưa có SP affiliate đang bán.</p>@endforelse
                </div></div>
            <label class="block"><span class="text-xs text-muted">Lời nhắn kèm (≤ 500 ký tự, cũng gửi vào hộp thư)</span><textarea name="message" rows="2" maxlength="500" class="p-input">{{ old('message') }}</textarea></label>
            <div class="grid md:grid-cols-6 gap-2 items-end"><span class="md:col-span-6 text-xs text-muted">Deal đi kèm (tuỳ chọn)</span>
                <select name="deal[type]" class="p-input h-9"><option value="">Không tạo deal</option>@foreach(KolDeal::TYPES as $k2 => $v)<option value="{{ $k2 }}">{{ $v }}</option>@endforeach</select>
                <input name="deal[title]" placeholder="Tên deal" class="p-input h-9 md:col-span-2"><input name="deal[videos]" type="number" min="0" placeholder="Số video" class="p-input h-9">
                <input name="deal[sessions]" type="number" min="0" placeholder="Số phiên live" class="p-input h-9"><input name="deal[cast]" type="number" min="0" placeholder="Cát-xê (đ)" class="p-input h-9">
            </div>
            <div class="flex justify-end"><button class="p-btn-primary">Gửi lời mời</button></div>
        </form>
    </details>
    @endif
    <details class="border border-line rounded-lg"><summary class="px-3 py-2 cursor-pointer font-medium">Tạo deal</summary>
        <form method="POST" action="{{ route($pr.'.kolb.deals.create', $c) }}" class="p-3 grid md:grid-cols-4 gap-2 items-end" onsubmit="return confirm('Tạo deal cho KOC này?')">@csrf
            <input name="title" required placeholder="Tên deal" class="p-input h-9 md:col-span-2"><select name="type" class="p-input h-9">@foreach(KolDeal::TYPES as $k2 => $v)<option value="{{ $k2 }}">{{ $v }}</option>@endforeach</select>
            <input type="date" name="due_date" class="p-input h-9" title="Hạn"><input name="videos" type="number" min="0" placeholder="Số video" class="p-input h-9"><input name="sessions" type="number" min="0" placeholder="Số phiên live" class="p-input h-9">
            <input name="cast_amount" type="number" min="0" placeholder="Cát-xê (đ)" class="p-input h-9"><button class="p-btn-primary h-9">Tạo deal</button></form>
    </details>
    <details class="border border-line rounded-lg"><summary class="px-3 py-2 cursor-pointer font-medium">Đối tác, nhóm, lưu KOC</summary>
        <form method="POST" action="{{ route($pr.'.kolb.assign', $c) }}" class="p-3 grid md:grid-cols-3 gap-3 items-end">@csrf
            <label class="block"><span class="text-xs text-muted">Đối tác (agency / MCN)</span><select name="partner" class="p-input h-9"><option value="">—</option>@foreach($shopPartners as $id => $n)<option value="{{ $id }}" @selected($c->kol_partner_id == $id)>{{ $n }}</option>@endforeach</select></label>
            <div><span class="text-xs text-muted">Nhóm</span><div class="flex flex-wrap gap-2">@forelse($shopGroups as $id => $n)<label class="inline-flex items-center gap-1"><input type="checkbox" name="groups[]" value="{{ $id }}" @checked(in_array($id, (array) $c->group_ids))> {{ $n }}</label>@empty<span class="text-xs text-muted">Chưa có nhóm (tạo ở Đối tác & nhóm)</span>@endforelse</div></div>
            <div class="flex items-center gap-3"><label class="inline-flex items-center gap-2"><input type="checkbox" name="saved" value="1" @checked($c->saved_at)> Đã lưu</label><button class="p-btn-default h-9">Lưu</button></div>
        </form>
    </details>
</div>
@endif
<div class="flex flex-wrap gap-1 mb-3 border-b border-line">
    @foreach($tabs as $key => $label)
        <a href="{{ route($pr.'.kolb.creator', [$c] + $k + ['tab' => $key]) }}" class="px-3 h-10 inline-flex items-center gap-1.5 text-sm border-b-2 -mb-px {{ $tab === $key ? 'border-brand text-brand font-medium' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}
            @if(isset($counts[$key]) && $counts[$key])<span class="text-xs rounded-full bg-gray-100 px-1.5">{{ $counts[$key] }}</span>@endif</a>
    @endforeach
</div>

@if($tab === 'profile')
<div class="grid lg:grid-cols-3 gap-3">
    <div class="p-card p-4 lg:col-span-2">
        <h3 class="font-semibold mb-3">Chỉ số marketplace @if(! empty($c->metrics['__approx']))<span class="text-xs text-muted font-normal">(ước tính)</span>@endif</h3>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-x-6 gap-y-2 text-sm">
            @foreach(KolCreator::METRICS as $key => [$label, $type])
                @if(array_key_exists($key, (array) $c->metrics))<div class="flex justify-between gap-3 border-b border-line py-1"><span class="text-muted">{{ $label }}</span><span class="tabular-nums font-medium">{{ KolCreator::formatMetric($key, $c->metrics[$key]) }}</span></div>@endif
            @endforeach
        </div>
        @if($stats->isNotEmpty())
            <h3 class="font-semibold mt-5 mb-2">Đơn affiliate theo ngày </h3>
            <table class="p-table"><thead><tr><th>Ngày</th><th class="text-right">Video</th><th class="text-right">Live</th><th class="text-right">Đơn</th><th class="text-right">GMV</th><th class="text-right">Hoa hồng</th></tr></thead><tbody>
                @foreach($stats as $s)<tr><td class="text-xs">{{ preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$3/$2/$1', $s->end_day) }}</td><td class="text-right tabular-nums">{{ $s->videos }}</td><td class="text-right tabular-nums">{{ $s->lives }}</td>
                    <td class="text-right tabular-nums">{{ $s->orders }}</td><td class="text-right tabular-nums">{{ vnd($s->gmv) }}</td><td class="text-right tabular-nums">{{ vnd($s->commission) }}</td></tr>@endforeach
            </tbody></table>
        @endif
    </div>
    <div class="space-y-3">
        <div class="p-card p-4 text-sm">
            <h3 class="font-semibold mb-2">Liên kết</h3>
            <dl class="space-y-2">
                <div><dt class="text-muted text-xs">Danh bạ KOL</dt><dd>@if($c->directory)<a href="{{ route('portal.crud.show', [$pr, 'kol-directory', $c->kol_directory_id]) }}" class="text-brand hover:underline">{{ $c->directory->name }}</a>@else<span class="text-muted">Chưa có trong danh bạ</span>@endif</dd></div>
                @if($c->partner)<div><dt class="text-muted text-xs">Đối tác</dt><dd><a href="{{ route($pr.'.kolb.partners', $k) }}" class="text-brand hover:underline">{{ $c->partner->name }}</a></dd></div>@endif
                @foreach($others as $o)<div><dt class="text-muted text-xs">Cùng KOC ở shop khác</dt><dd><a href="{{ route($pr.'.kolb.creator', $o) }}" class="text-brand hover:underline">{{ $o->shop?->label() }}</a></dd></div>@endforeach
            </dl>
        </div>
        <div class="p-card p-4 text-sm">
            <h3 class="font-semibold mb-2">Mốc thời gian</h3>
            <dl class="space-y-1.5">
                <div class="flex justify-between"><dt class="text-muted">Kiểm tra hợp lệ</dt><dd>{{ $c->eligibility_at?->format('H:i d/m/Y') ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Thêm lúc</dt><dd>{{ $c->created_at?->format('H:i d/m/Y') }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">Cập nhật</dt><dd>{{ $c->updated_at?->format('H:i d/m/Y') }}</dd></div>
                @if($perf && $perf->d1)<div class="flex justify-between"><dt class="text-muted">Đơn affiliate</dt><dd>{{ number_format($perf->o, 0, ',', '.') }} đơn · {{ \Illuminate\Support\Carbon::parse($perf->d1)->format('d/m') }}–{{ \Illuminate\Support\Carbon::parse($perf->d2)->format('d/m/Y') }}</dd></div>@endif
            </dl>
        </div>
    </div>
</div>

@elseif($tab === 'deals')
<div class="p-card overflow-x-auto"><table class="p-table"><thead><tr><th>Deal</th><th>Loại</th><th>Giai đoạn</th><th>Cam kết</th><th class="text-right">Đã giao</th><th class="text-right">Cát-xê</th><th>Thanh toán</th><th>Gói</th><th>Hạn</th></tr></thead><tbody>
    @forelse($deals as $d)
        <tr><td><a href="{{ route($pr.'.kolb.deal', $d) }}" class="font-medium hover:text-brand">{{ $d->title }}</a></td><td>{{ KolDeal::TYPES[$d->type] ?? $d->type }}</td>
            <td>@include('portal.kolb._tag', ['value' => $d->stage, 'map' => KolDeal::STAGES, 'colors' => KolDeal::COLORS])</td><td class="text-xs">{{ $d->commitmentLabel() }}</td>
            <td class="text-right tabular-nums">{{ $d->delivered }}/{{ $d->target() }}</td><td class="text-right tabular-nums">{{ $d->cast_amount ? vnd($d->cast_amount) : '—' }}</td>
            <td class="text-xs">{{ KolDeal::PAYMENT[$d->payment['status'] ?? ''] ?? '' }}</td><td class="text-xs">{{ $d->package?->name }}</td><td class="text-xs">{{ $d->due_date?->format('d/m/Y') }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 9, 'title' => 'Chưa có deal'])@endforelse
</tbody></table></div>

@elseif($tab === 'invitations')
<div class="p-card overflow-x-auto"><table class="p-table"><thead><tr><th>Lời mời</th><th>Trạng thái</th><th>Nguồn</th><th>Sản phẩm · hoa hồng</th><th>Mẫu miễn phí</th><th class="text-right">Lên showcase</th><th>Gửi lúc</th></tr></thead><tbody>
    @forelse($invitations as $i)
        <tr><td>{{ $i->name ?: '—' }}@if($i->link)<a href="{{ $i->link }}" target="_blank" rel="noopener" class="text-xs text-brand ml-1">link ↗</a>@endif @if($i->error)<div class="text-xs text-danger">{{ \Illuminate\Support\Str::limit($i->error, 120) }}</div>@endif</td>
            <td>@include('portal.kolb._tag', ['value' => $i->status, 'map' => KolInvitation::STATUSES, 'colors' => KolInvitation::COLORS])</td><td class="text-xs">{{ KolInvitation::SOURCES[$i->source] ?? $i->source }}</td>
            <td class="text-xs">@foreach(array_slice((array) $i->products, 0, 4) as $p)<div>{{ \Illuminate\Support\Str::limit($productNames[$p['productId'] ?? ''] ?? ($p['productId'] ?? ''), 40) }} · {{ KolProduct::rate($p['rate'] ?? null) }}</div>@endforeach
                @if(count((array) $i->products) > 4)<div class="text-muted">+{{ count($i->products) - 4 }} SP</div>@endif</td>
            <td>{{ $i->free_sample ? 'Có' : 'Không' }}</td><td class="text-right tabular-nums">{{ $i->showcase_count ?? '—' }}</td><td class="text-xs text-muted">{{ $i->created_at?->format('H:i d/m/Y') }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 7, 'title' => 'Chưa có lời mời'])@endforelse
</tbody></table></div>

@elseif($tab === 'samples')
<div class="p-card mb-3"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Mẫu xin qua TikTok</h3></div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Mã đơn mẫu</th><th>Sản phẩm</th><th>SP hệ thống</th><th>Trạng thái</th><th>Nhận hàng</th><th>Xin lúc</th></tr></thead><tbody>
    @forelse($samples as $s)
        <tr><td class="font-mono text-xs">{{ $s->application_id }}</td><td class="text-xs">{{ \Illuminate\Support\Str::limit($s->productTitle(), 60) }}</td>
            <td class="text-xs">@if($s->product?->product)<a href="{{ route('portal.crud.show', ['admin', 'products', $s->product->product_id]) }}" class="text-brand hover:underline">{{ $s->product->product->code ?? 'Mở SP' }}</a>@endif</td>
            <td>@include('portal.kolb._tag', ['value' => $s->status, 'map' => KolSample::STATUSES, 'colors' => KolSample::COLORS])</td><td class="text-xs">{{ $s->received_at?->format('d/m/Y') }}</td><td class="text-xs text-muted">{{ $s->created_at?->format('d/m/Y') }}</td></tr>
    @empty<tr><td colspan="6" class="text-muted">Chưa có đơn mẫu TikTok.</td></tr>@endforelse
    </tbody></table></div></div>

@elseif($tab === 'conversations')
<div class="p-card overflow-x-auto"><table class="p-table"><thead><tr><th>Hội thoại</th><th>Tin cuối</th><th>Trạng thái</th><th>Lúc</th></tr></thead><tbody>
    @forelse($conversations as $cv)
        <tr class="cursor-pointer hover:bg-gray-50" onclick="location.href=@js(route($pr.'.kolb.inbox', $k + ['c' => $cv->id]))"><td class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($cv->conversation_id, 24) }}</td>
            <td class="text-xs">{{ \Illuminate\Support\Str::limit($cv->last_message_preview, 90) }}</td>
            <td>@if($cv->needs_reply)<span class="p-tag-red">Cần trả lời</span>@endif @if($cv->unread)<span class="p-tag-blue">{{ $cv->unread }} chưa đọc</span>@endif</td><td class="text-xs text-muted">{{ $cv->last_message_at?->format('H:i d/m/Y') }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 4, 'title' => 'Chưa có hội thoại'])@endforelse
</tbody></table></div>

@else
<div class="p-card">
    @if(! $contents)<p class="p-4 text-muted text-sm">KOC chưa có username nên không ghép được đơn affiliate.</p>@else
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Nội dung</th><th>Loại</th><th class="text-right">Đơn</th><th class="text-right">GMV</th><th class="text-right">Hoa hồng</th><th class="text-right">Chi phí Ads</th><th class="text-right">ROI</th><th>Ngày</th></tr></thead><tbody>
        @forelse($contents as $row)@php $cost = $row->commission + $row->ads_cost; @endphp
            <tr><td class="font-mono text-xs">@if($row->content_id && $c->username && $row->content_type === 'VIDEO')<a href="{{ 'https://www.tiktok.com/@'.$c->username.'/video/'.$row->content_id }}" target="_blank" rel="noopener" class="text-brand hover:underline">{{ $row->content_id }} ↗</a>@else{{ $row->content_id ?: '—' }}@endif</td>
                <td class="text-xs">{{ KolContentStat::CONTENT_TYPES[$row->content_type] ?? $row->content_type }}</td><td class="text-right tabular-nums">{{ $row->orders }}</td><td class="text-right tabular-nums">{{ vnd((int) $row->gmv) }}</td>
                <td class="text-right tabular-nums">{{ vnd((int) $row->commission) }}</td><td class="text-right tabular-nums">{{ $row->ads_cost ? vnd((int) $row->ads_cost) : '—' }}</td>
                <td class="text-right tabular-nums">{{ $cost > 0 ? number_format($row->gmv / $cost, 1, ',', '.').'×' : '—' }}</td>
                <td class="text-xs text-muted">{{ \Illuminate\Support\Carbon::parse($row->first_day)->format('d/m') }}–{{ \Illuminate\Support\Carbon::parse($row->last_day)->format('d/m/Y') }}</td></tr>
        @empty @include('portal.partials.empty', ['colspan' => 8, 'title' => 'Chưa có đơn affiliate'])@endforelse
    </tbody></table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $contents])</div>@endif
</div>
@endif
@endsection
