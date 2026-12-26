@php use App\Models\Kol\{KolShop, KolEvent}; @endphp
@extends('portal.layout', ['title' => 'Shop Booking KOL & nhật ký', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Shop & nhật ký' => null], 'portal' => $pr])

{{-- từng shop — hệ đang chạy thật (hệ thống / hệ cũ), khoá & token (chỉ 4 ký tự cuối), quyền app, đồng bộ, webhook, cài đặt (AI / từ nhạy cảm / liên hệ) + nhật ký --}}
@section('content')
@include('portal.kolb._nav')
<div class="grid lg:grid-cols-2 gap-3 mb-3">
    @foreach($list as $s)
        <div class="p-card p-4 text-sm">
            <div class="flex items-center gap-2 mb-3"><h3 class="font-semibold flex-1">{{ $s->label() }} <span class="text-muted font-normal">· {{ $s->shop_name }}</span></h3>
                @if($s->live)<span class="p-tag-green">Đang chạy thật</span>@else<span class="p-tag-orange">Chưa bật chạy thật</span>@endif
                <span class="p-tag-{{ $s->status === 'connected' ? 'green' : 'gray' }}">{{ KolShop::STATUSES[$s->status] ?? $s->status }}</span></div>
            <dl class="grid grid-cols-[150px_1fr] gap-x-3 gap-y-1.5">
                <dt class="text-muted">Shop id TikTok</dt><dd class="font-mono text-xs">{{ $s->shop_id }}</dd>
                <dt class="text-muted">Kết nối</dt><dd>@if($s->connector)<a href="{{ route('admin.connectors.show', $s->connector_id) }}" class="text-brand hover:underline">{{ $s->connector->name }}</a>@else<span class="text-danger">Chưa có kết nối TikTok cùng shop id</span>@endif</dd>
                <dt class="text-muted">Gian hàng / công ty</dt><dd>@if($s->store)<a href="{{ route('portal.crud.show', ['admin', 'stores', $s->store_id]) }}" class="text-brand hover:underline">{{ $s->store->name }}</a>@else — @endif @if($s->company) · {{ $s->company->name }}@endif</dd>
                <dt class="text-muted">KOC</dt><dd><a href="{{ route($pr.'.kolb.creators', ['shop' => $s->id]) }}" class="text-brand hover:underline">{{ $s->creators_count }}</a></dd>
                <dt class="text-muted">Kết nối lúc</dt><dd>{{ $s->connected_at?->format('H:i d/m/Y') ?? '—' }} @if($s->first_connected_at)<span class="text-xs text-muted">(lần đầu {{ $s->first_connected_at->format('d/m/Y') }})</span>@endif</dd>
                <dt class="text-muted">Webhook</dt><dd>{{ $s->webhook_registered_at?->format('H:i d/m/Y') ?? '—' }}</dd>
                <dt class="text-muted">Tỉ giá USD</dt><dd>{{ $s->usd_vnd_rate ? number_format($s->usd_vnd_rate, 0, ',', '.').' đ' : 'Mặc định' }}</dd>
                <dt class="text-muted">TikTok Ads</dt><dd>@forelse((array) $s->ads_advertisers as $a){{ $a['name'] ?? $a['advertiserId'] ?? '' }} <span class="text-xs text-muted">({{ $a['advertiserId'] ?? '' }}, {{ $a['currency'] ?? '' }})</span>@if(! $loop->last), @endif @empty — @endforelse
                    @if($s->ads_synced_at)<div class="text-xs text-muted">Đồng bộ lần cuối {{ $s->ads_synced_at->format('H:i d/m/Y') }}</div>@endif</dd>
                <dt class="text-muted">Chấm điểm KOC</dt><dd>@foreach((array) $s->scoring as $k => $v)<span class="p-tag-gray mr-1">{{ ['gmv' => 'GMV', 'postRate' => 'Tỉ lệ đăng', 'engagement' => 'Tương tác', 'audienceMatch' => 'Khớp khán giả'][$k] ?? $k }} {{ $v }}%</span>@endforeach</dd>
                <dt class="text-muted">Giới hạn AI</dt><dd class="text-xs">@foreach((array) $s->guardrails as $k => $v){{ ['lateDays' => 'Trễ (ngày)', 'aiPerTurn' => 'AI / lượt', 'lockHours' => 'Khoá (giờ)', 'shopImStop' => 'Dừng khi shop nhắn', 'minGapSeconds' => 'Cách nhau (giây)', 'aiPerCreatorPerDay' => 'AI / KOC / ngày'][$k] ?? $k }}: {{ $v }}@if(! $loop->last) · @endif @endforeach</dd>
                <dt class="text-muted">Từ nhạy cảm</dt><dd>{{ implode(', ', (array) $s->sensitive_words) ?: '—' }}</dd>
                <dt class="text-muted">Liên hệ trong lời mời</dt><dd>{{ collect((array) $s->seller_contact)->filter()->join(' · ') ?: '—' }}</dd>
                <dt class="text-muted">Quyền đã cấp</dt><dd class="text-xs">{{ count((array) $s->granted_scopes) }} scope</dd>
                <dt class="text-muted">Khoá / token</dt><dd class="text-xs">@if($s->hasCredentials())App {{ KolShop::last4($s->app_key) }} · token hết hạn {{ $s->token_expires_at?->format('H:i d/m/Y') ?? '—' }} · làm mới tới {{ $s->refresh_expires_at?->format('d/m/Y') ?? '—' }}
                    @if($s->token_refreshed_at)<span class="text-muted">(làm mới {{ $s->token_refreshed_at->format('H:i d/m') }})</span>@endif @if($s->ads_tokens)· Ads có token @endif @else<span class="text-muted">Chưa có (nạp bằng opg:kol-secrets-import)</span>@endif</dd>
                <dt class="text-muted">Quyền app</dt><dd class="text-xs">@forelse((array) $s->scope_check as $k => $v)<span class="p-tag-{{ $v === 'ok' ? 'green' : ($v === 'missing' ? 'red' : 'orange') }} mr-1">{{ \App\Support\Kol\KolApi::SCOPE_LABELS[$k] ?? $k }}: {{ ['ok' => 'được', 'missing' => 'thiếu', 'error' => 'lỗi / giới hạn'][$v] ?? $v }}</span>@empty — @endforelse
                    @if($s->scope_checked_at)<span class="text-muted">{{ $s->scope_checked_at->format('H:i d/m') }}</span>@endif</dd>
                <dt class="text-muted">Đồng bộ gần nhất</dt><dd class="text-xs space-y-0.5">@foreach(\App\Support\Kol\KolSync::TASKS as $t => $tl)@php $last = cache('kol:last:'.$s->id.':'.$t); @endphp
                    @if($last)<div><span class="{{ $last['ok'] ? '' : 'text-danger' }}">{{ $tl }}</span> · {{ \Illuminate\Support\Carbon::parse($last['at'])->format('H:i d/m') }} · {{ $last['ok'] ? \Illuminate\Support\Str::limit(json_encode($last['result'] ?? [], JSON_UNESCAPED_UNICODE), 80) : \Illuminate\Support\Str::limit($last['error'] ?? '', 100) }}</div>@endif @endforeach</dd>
            </dl>
            @if($canManage)
            <div class="flex flex-wrap gap-2 mt-3">
                @if($s->hasCredentials())<form method="POST" action="{{ route($pr.'.kolb.scopes', $s) }}">@csrf<button class="p-btn-default h-8 text-xs">Kiểm tra quyền app</button></form>
                <form method="POST" action="{{ route($pr.'.kolb.sync', $s) }}" class="flex gap-1">@csrf<select name="task" class="p-input h-8 text-xs w-44">@foreach(\App\Support\Kol\KolSync::TASKS as $t => $tl)@if($t !== 'tokens')<option value="{{ $t }}">{{ $tl }}</option>@endif @endforeach</select><button class="p-btn-default h-8 text-xs">Đồng bộ ngay</button></form>@endif
                @if($s->live && $pr === 'admin')<form method="POST" action="{{ route($pr.'.kolb.webhooks', $s) }}" onsubmit="return confirm('Đăng ký webhook TikTok (tin IM, huỷ uỷ quyền) cho shop này?')">@csrf<button class="p-btn-default h-8 text-xs">Đăng ký webhook</button></form>@endif
            </div>
            <details class="mt-3"><summary class="text-sm text-brand cursor-pointer">Cài đặt (liên hệ trong lời mời, từ nhạy cảm, giới hạn nhắn tin, chấm điểm, tỉ giá)</summary>
                @php $g = \App\Support\Kol\KolRules::guardrails($s->guardrails); $sc = array_merge(\App\Support\Kol\KolRules::SCORING, (array) $s->scoring); @endphp
                <form method="POST" action="{{ route($pr.'.kolb.settings', $s) }}" class="space-y-2 mt-2" onsubmit="return confirm('Lưu cài đặt Booking KOL của shop này?')">@csrf
                    <div class="grid grid-cols-2 gap-2"><label class="text-xs text-muted">Email liên hệ<input name="contact_email" value="{{ $s->seller_contact['email'] ?? '' }}" class="p-input h-8"></label>
                        <label class="text-xs text-muted">SĐT liên hệ<input name="contact_phone" value="{{ $s->seller_contact['phone_number'] ?? '' }}" class="p-input h-8"></label></div>
                    <label class="block text-xs text-muted">Từ nhạy cảm (mỗi dòng / dấu phẩy) — tin có từ này bị chặn<textarea name="sensitive_words" rows="2" class="p-input">{{ implode(', ', (array) $s->sensitive_words) }}</textarea></label>
                    <div class="grid grid-cols-3 gap-2">@foreach(['shopImStop' => 'Dừng khi shop đã gửi (request IM / ngày)', 'lockHours' => 'Khoá gửi khi TikTok chặn (giờ)', 'lateDays' => 'Deal trễ sau (ngày)', 'aiPerCreatorPerDay' => 'AI / KOC / ngày', 'minGapSeconds' => 'Cách nhau (giây)', 'aiPerTurn' => 'AI / lượt'] as $k => $l)
                        <label class="text-xs text-muted">{{ $l }}<input name="guardrails[{{ $k }}]" type="number" min="0" value="{{ $g[$k] }}" class="p-input h-8"></label>@endforeach</div>
                    <div class="grid grid-cols-4 gap-2">@foreach(['gmv' => 'GMV', 'postRate' => 'Tỉ lệ đăng', 'engagement' => 'Tương tác', 'audienceMatch' => 'Khớp khán giả'] as $k => $l)
                        <label class="text-xs text-muted">Điểm: {{ $l }} %<input name="scoring[{{ $k }}]" type="number" min="0" max="100" value="{{ $sc[$k] }}" class="p-input h-8"></label>@endforeach</div>
                    <label class="block text-xs text-muted">Tỉ giá USD (đ)<input name="usd_vnd_rate" type="number" value="{{ $s->usd_vnd_rate }}" class="p-input h-8 w-40"></label>
                    <label class="block text-xs text-muted">Chính sách deal (cho AI soạn nháp)<textarea name="deal_policy" rows="3" class="p-input">{{ $s->deal_policy }}</textarea></label>
                    <div class="flex justify-end"><button class="p-btn-primary">Lưu cài đặt</button></div>
                </form></details>
            @endif
            @if($s->deal_policy)<p class="text-xs text-muted mt-3 mb-1">Chính sách deal (cho AI)</p><p class="text-xs whitespace-pre-line rounded-lg bg-gray-50 p-3 max-h-40 overflow-y-auto">{{ $s->deal_policy }}</p>@endif
        </div>
    @endforeach
</div>
<div class="p-card">
    <form class="px-4 pt-4 pb-2 flex flex-wrap items-center gap-3 text-sm">
        <h3 class="font-semibold flex-1">Nhật ký TikTok</h3>
        @if($shop)<input type="hidden" name="shop" value="{{ $shop }}">@endif
        <select name="kind" class="p-input h-9" onchange="this.form.submit()"><option value="">Mọi loại</option>@foreach($kinds as $k => $n)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ KolEvent::KINDS[$k] ?? $k }} ({{ $n }})</option>@endforeach</select>
        <label class="inline-flex items-center gap-2"><input type="checkbox" name="errors" value="1" @checked(request('errors') === '1') onchange="this.form.submit()"> Chỉ lỗi</label>
    </form>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Lúc</th><th>Shop</th><th>Loại</th><th>Tham chiếu</th><th>Chi tiết</th></tr></thead><tbody>
    @forelse($events as $e)
        <tr><td class="text-xs text-muted whitespace-nowrap">{{ $e->created_at?->format('H:i:s d/m/Y') }}</td><td class="text-xs">{{ $e->shop?->label() }}</td>
            <td><span class="p-tag-{{ in_array($e->kind, KolEvent::ERRORS, true) ? 'red' : 'gray' }}">{{ KolEvent::KINDS[$e->kind] ?? $e->kind }}</span></td>
            <td class="font-mono text-xs">{{ \Illuminate\Support\Str::limit((string) $e->ref, 30) }}</td>
            <td class="text-xs">{{ \Illuminate\Support\Str::limit(collect((array) $e->data)->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->join(' · '), 200) }}</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 5, 'title' => 'Không có nhật ký'])@endforelse
    </tbody></table></div>
    <div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $events])</div>
</div>
@endsection
