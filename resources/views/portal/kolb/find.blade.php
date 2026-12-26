@php use App\Models\Kol\KolCreator; use App\Support\Kol\KolActions; $F = KolActions::SEARCH_FILTERS; $on = fn ($k, $v) => in_array($v, (array) ($filters[$k] ?? []), true); @endphp
@extends('portal.layout', ['title' => 'Tìm KOC trên TikTok', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Tìm KOC' => null], 'portal' => $pr])

{{-- Search Creators in Creator Marketplace (chỉ đọc) — chấm điểm theo trọng số của shop, lưu KOC đã chọn vào shop / nhóm --}}
@section('content')
@include('portal.kolb._nav')
<form method="GET" class="p-card p-4 mb-3 flex flex-wrap items-end gap-3 text-sm">
    <input type="hidden" name="shop" value="{{ $shop }}">
    <label class="flex-1 min-w-[240px]"><span class="text-xs text-muted">Từ khoá (tên, @username, ngành hàng…)</span><input name="keyword" value="{{ request('keyword') }}" class="p-input"></label>
    <label><span class="text-xs text-muted">Follower từ</span><input name="min_followers" type="number" min="0" value="{{ request('min_followers') }}" class="p-input w-36"></label>
    <label><span class="text-xs text-muted">đến</span><input name="max_followers" type="number" min="0" value="{{ request('max_followers') }}" class="p-input w-36"></label>
    <button class="p-btn-primary h-10">Tìm trên TikTok</button>
    <details class="w-full border border-line rounded-lg" @if(array_diff_key($filters, array_flip(['keyword', 'min_followers', 'max_followers', 'gender_pct', 'engagement_type', 'video_type', 'live_type']))) open @endif>
        <summary class="px-3 py-2 cursor-pointer font-medium">Lọc thêm (GMV, số bán, level, người xem, tỉ lệ đăng…)</summary>
        <div class="p-3 grid md:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
            @foreach(['gmv' => 'GMV 30 ngày (USD)', 'units' => 'Số SP bán 30 ngày', 'age' => 'Tuổi follower chính'] as $k => $label)
                <div><span class="text-muted">{{ $label }}</span><div class="flex flex-wrap gap-x-3 gap-y-1 mt-1">
                    @foreach($F[$k] as $v => $t)<label class="inline-flex items-center gap-1"><input type="checkbox" name="{{ $k }}[]" value="{{ $v }}" @checked($on($k, $v))>{{ $t }}</label>@endforeach
                </div></div>
            @endforeach
            @foreach(['creator_level' => 'Level creator', 'language' => 'Ngôn ngữ', 'category_pro' => 'Category Pro'] as $k => $label)@if(! empty($adv[$k]))
                <div><span class="text-muted">{{ $label }}</span><div class="flex flex-wrap gap-x-3 gap-y-1 mt-1">
                    @foreach($adv[$k] as $v)<label class="inline-flex items-center gap-1"><input type="checkbox" name="adv[{{ $k }}][]" value="{{ $v }}" @checked(in_array($v, (array) ($filters['adv'][$k] ?? []), true))>{{ $v }}</label>@endforeach
                </div></div>
            @endif @endforeach
            @if($cats)
                <label class="md:col-span-2 lg:col-span-3"><span class="text-muted">Ngành hàng (chọn ngành gốc, hoặc ngành con cho hẹp hơn; giữ Ctrl / ⌘ để chọn nhiều)</span>
                    <select name="cat[]" multiple size="6" class="p-input mt-1 h-auto">
                        @foreach($cats as $pid => $c)<optgroup label="{{ $c['name'] }}">
                            <option value="{{ $pid }}" @selected(in_array((string) $pid, (array) ($filters['cat'] ?? []), true))>{{ $c['name'] }} — tất cả</option>
                            @foreach($c['children'] as $cid => $cn)<option value="{{ $pid }}:{{ $cid }}" @selected(in_array($pid.':'.$cid, (array) ($filters['cat'] ?? []), true))>&nbsp;&nbsp;{{ $cn }}</option>@endforeach
                        </optgroup>@endforeach
                    </select></label>
            @endif
            <label><span class="text-muted">Follower chủ yếu là</span><span class="flex gap-2 mt-1">
                <select name="gender" class="p-input h-9"><option value="">Không lọc</option>@foreach($F['gender'] as $v => $t)<option value="{{ $v }}" @selected(($filters['gender'] ?? '') === $v)>{{ $t }}</option>@endforeach</select>
                <input name="gender_pct" type="number" min="1" max="100" value="{{ $filters['gender_pct'] ?? 60 }}" class="p-input h-9 w-20" title="ít nhất % follower"><span class="self-center">% trở lên</span></span></label>
            @foreach(['commission' => 'Hoa hồng TB', 'agency' => 'Quản lý', 'post_rate' => 'Tỉ lệ đăng sau khi nhận mẫu'] as $k => $label)
                <label><span class="text-muted">{{ $label }}</span><select name="{{ $k }}" class="p-input h-9 mt-1"><option value="">Tất cả</option>@foreach($F[$k] as $v => $t)<option value="{{ $v }}" @selected(($filters[$k] ?? '') === $v)>{{ $t }}</option>@endforeach</select></label>
            @endforeach
            @foreach(['engagement' => ['Tương tác TB từ (%, 0–20)', 'engagement_type', 20], 'video_views' => ['Lượt xem video TB từ', 'video_type', 100000], 'live_viewers' => ['Người xem LIVE TB từ', 'live_type', 100000]] as $k => [$label, $type, $max])
                <label><span class="text-muted">{{ $label }}</span><span class="flex gap-2 mt-1">
                    <input name="{{ $k }}" type="number" min="0" max="{{ $max }}" value="{{ $filters[$k] ?? '' }}" class="p-input h-9 w-28">
                    <select name="{{ $type }}" class="p-input h-9"><option value="">mọi nội dung</option><option value="shop" @selected(($filters[$type] ?? '') === 'shop')>chỉ nội dung gắn SP</option></select></span></label>
            @endforeach
            <div class="flex flex-col gap-1 justify-end">
                <label class="inline-flex items-center gap-1"><input type="checkbox" name="fast_growing" value="1" @checked(! empty($filters['fast_growing']))>Đang tăng nhanh (top 10% 30 ngày)</label>
                <label class="inline-flex items-center gap-1"><input type="checkbox" name="not_invited" value="1" @checked(! empty($filters['not_invited']))>Chưa mời trong 90 ngày</label>
            </div>
        </div>
    </details>
    <p class="w-full text-xs text-muted">Mỗi lần tìm là 1 lần gọi TikTok (marketplace giới hạn số lần gọi; kết quả giữ 5 phút). Điểm 0–100 = GMV so với nhóm kết quả + tỉ lệ đăng + tương tác (trọng số ở Shop & nhật ký › Cài đặt).</p>
</form>
@if($error)<div class="p-card p-4 mb-3 text-danger text-sm">{{ $error }}</div>@endif
@if($res)
<form method="POST" action="{{ route($pr.'.kolb.find.save') }}" class="p-card" onsubmit="return confirm('Lưu các KOC đã chọn vào shop?')">@csrf
    <input type="hidden" name="shop" value="{{ $shop }}">
    <div class="p-4 flex flex-wrap items-center gap-2 text-sm border-b border-line">
        <span class="flex-1 font-semibold">{{ count($res['creators']) }} KOC</span>
        <select name="group" class="p-input h-9 w-48"><option value="">Không thêm nhóm</option>@foreach($groups as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        <input name="new_group" placeholder="hoặc nhóm mới…" class="p-input h-9 w-48">
        <button class="p-btn-primary h-9">Lưu KOC đã chọn</button>
    </div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th class="w-8"></th><th>KOC</th><th class="text-right">Follower</th><th class="text-right">GMV 30 ngày</th><th class="text-right">GPM</th>
        <th class="text-right">Tỉ lệ đăng</th><th class="text-right">Tương tác</th><th class="text-right">Điểm</th><th>MCN</th><th></th></tr></thead><tbody>
    @forelse($res['creators'] as $c)@php $m = $c['metrics']; $ap = $c['approx']; @endphp
        <tr>
            <td><input type="checkbox" name="ids[]" value="{{ $c['creator_user_id'] }}" @disabled($c['saved'])></td>
            <td><div class="flex items-center gap-2">@include('portal.partials.avatar', ['src' => $c['avatar_url'], 'name' => $c['nickname'] ?? $c['username'], 'size' => 32])
                <span><span class="font-medium">{{ $c['nickname'] ?? $c['username'] }}</span>@if($c['username'])<a href="https://www.tiktok.com/@{{ rawurlencode($c['username']) }}" target="_blank" rel="noopener" class="block text-xs text-muted hover:text-brand">{{ '@'.$c['username'] }} ↗</a>@endif</span></div></td>
            @foreach(['followers', 'gmv30d', 'gpm', 'postRate', 'engagementRate'] as $key)
                <td class="text-right tabular-nums text-xs">{{ KolCreator::formatMetric($key, $m[$key] ?? null) }}{{ in_array($key, $ap, true) ? ' ~' : '' }}</td>
            @endforeach
            <td class="text-right"><span class="p-tag-blue">{{ $c['score'] }}</span></td>
            <td class="text-xs">{{ $c['mcn'] }}</td>
            <td class="text-xs">@if($c['saved'] && $c['id'])<a href="{{ route($pr.'.kolb.creator', $c['id']) }}" class="text-brand hover:underline">Đã lưu</a>@endif</td>
        </tr>
    @empty @include('portal.partials.empty', ['colspan' => 10, 'title' => 'Không có KOC phù hợp'])@endforelse
    </tbody></table></div>
    @if($res['next'])<div class="p-4"><a href="{{ route($pr.'.kolb.find', ['shop' => $shop] + $filters + ['page_token' => $res['next'], 'search_key' => $res['search_key']]) }}" class="p-btn-default">Trang sau</a></div>@endif
    <p class="px-4 pb-4 text-xs text-muted">~ = ước tính (TikTok chỉ cho khoảng, lấy giữa khoảng).</p>
</form>
@endif
@endsection
