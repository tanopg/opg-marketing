{{-- Marketing › Kênh: nối kênh mới (phiên nối 1 lần của dịch vụ qua token có quyền social_accounts.connect → quay về hệ thống), kênh đã nối (sức khoẻ, hiệu quả) + Kiểm tra / Làm mới / Gỡ, trạng thái từng nền tảng --}}
@php
    use App\Support\Marketing\MarketingUi;
    $list = $acc['data'] ?? []; $platforms = $acc['platforms'] ?? [];
    // nút "Nối" cho nền tảng đăng nhập kiểu OAuth, đã cấu hình và đang bật trên dịch vụ
    $connectable = collect($platforms)->filter(fn ($p) => ($p['login'] ?? 'oauth') === 'oauth' && ($p['configured'] ?? true) && ($p['enabled'] ?? true));
@endphp
<div class="grid lg:grid-cols-3 gap-3 mb-3">
    <div class="p-card p-5 lg:col-span-2">
        <p class="font-semibold text-[15px]">Nối kênh mới</p>
        <p class="text-[13px] text-muted mt-1 leading-relaxed">Bấm nền tảng → hệ thống mở trang xác nhận của dịch vụ marketing ở tab mới → <b>chủ trang đăng nhập và đồng ý</b> trên Facebook / TikTok… → tự quay về đây, danh sách kênh tải lại. Phiên nối chỉ dùng 1 lần, hết hạn sau ~2 phút.</p>
        <div class="flex flex-wrap gap-2 mt-3">
            @forelse($connectable as $k => $p)
                @php $label = $p['label'] ?? MarketingUi::platform($k)['label']; @endphp
                <button type="button" class="p-btn-default" :disabled="busy" @click="connect(@js($k), @js($label))">{!! $pf($k, 20) !!}<span x-text="doing === 'c{{ $k }}' ? 'Đang mở…' : @js('Nối '.$label)"></span></button>
            @empty
                <p class="text-[13px] text-muted">Chưa nền tảng nào sẵn sàng để nối (xem cột bên phải).</p>
            @endforelse
        </div>
        <div class="mt-3 pt-3 border-t border-line flex flex-wrap items-center gap-2 text-[12.5px] text-muted">
            <span>Nối qua hệ thống cần token có quyền <code class="text-[12px]">social_accounts.connect</code> và khai <code class="text-[12px]">{{ \App\Support\Marketing\MarketingClient::origin() }}</code> ở "Return origins". Chưa có thì nối trên trang dịch vụ:</span>
            <a href="{{ $dash('settings/social-accounts') }}" target="_blank" rel="noopener" class="p-btn-ghost p-btn-sm"><x-portal.icon name="external" class="w-4 h-4"/>Mở trang nối kênh</a>
            <a href="{{ request()->fullUrl() }}" class="p-btn-ghost p-btn-sm">Tải lại</a>
        </div>
    </div>
    <div class="p-card p-5">
        <p class="font-semibold text-[15px] mb-2">Nền tảng trên dịch vụ</p>
        <div class="space-y-2">
            @foreach($platforms as $k => $p)
                <div class="flex items-center gap-2 text-[13px]">{!! $pf($k, 22) !!}<span class="flex-1">{{ $p['label'] ?? MarketingUi::platform($k)['label'] }}</span>
                    @if(! ($p['enabled'] ?? true))<span class="p-tag-gray">Tắt</span>@elseif(! ($p['configured'] ?? true))<span class="p-tag-orange" title="Dịch vụ chưa cấu hình app của nền tảng — chưa nối được">Chưa sẵn sàng</span>@else<span class="p-tag-green">Nối được</span>@endif</div>
            @endforeach
        </div>
        @if(collect($platforms)->contains(fn ($p) => ($p['enabled'] ?? true) && ! ($p['configured'] ?? true)))
            <p class="text-[12px] text-muted mt-3">"Chưa sẵn sàng": dịch vụ chưa cài app của nền tảng đó (hoặc tổ chức chưa gắn app riêng) — cần bên vận hành dịch vụ cấu hình trước khi nối được.</p>
        @endif
    </div>
</div>

<div class="p-card overflow-hidden">
    <div class="px-4 py-3 border-b border-line font-semibold">Kênh đã nối ({{ count($list) }})</div>
    @if($list)
    <div class="overflow-x-auto"><table class="p-table">
        <thead><tr><th>Kênh</th><th>Trạng thái</th><th class="text-right">Điểm sức khoẻ</th><th>Qua app</th><th>Nối lại trước</th><th>Kiểm tra lúc</th><th class="text-right">Thao tác</th></tr></thead>
        <tbody>
        @foreach($list as $a)
            @php $h = $health[$a['id']] ?? null; $score = $h['score'] ?? null; @endphp
            <tr>
                <td><div class="flex items-center gap-2.5">
                    <div class="relative">@if(! empty($a['avatar_url']))<img src="{{ $hide($a['avatar_url']) }}" class="w-9 h-9 rounded-full object-cover" alt="">@else<span class="p-avatar !w-9 !h-9">{{ mb_substr($a['name'] ?? '?', 0, 1) }}</span>@endif<span class="absolute -bottom-1 -right-1">{!! $pf($a['platform'], 16) !!}</span></div>
                    <div><p class="font-semibold text-[13.5px]">{{ $nm($a['name'] ?? '') }}</p><p class="text-[12px] text-muted">{{ $a['username'] ? '@'.$a['username'] : MarketingUi::platform($a['platform'])['label'] }}</p></div></div></td>
                <td>{!! $tag(MarketingUi::ACCOUNT_STATUS, $a['status'] ?? null) !!}</td>
                <td class="text-right">@if($score !== null)<span class="font-semibold tabular-nums {{ $score >= 70 ? 'text-[#16a34a]' : ($score >= 40 ? 'text-[#B54708]' : 'text-danger') }}">{{ round($score) }}</span><span class="text-muted">/100</span>@else<span class="text-muted">—</span>@endif</td>
                <td class="text-[12.5px]">{{ $a['app']['label'] ?? '—' }}@if(! empty($a['app']['own'])) <span class="p-tag-blue">App riêng</span>@endif</td>
                <td class="text-[12.5px]">{{ $dt($a['app']['reconnect_due_at'] ?? null, 'd/m/Y') }}</td>
                <td class="text-[12.5px] text-muted">{{ $dt($a['last_checked_at'] ?? null) }}</td>
                @php $ja = ['id' => $a['id'], 'name' => $nm($a['name'] ?? '')]; @endphp
                <td class="text-right whitespace-nowrap">
                    <button type="button" class="p-btn-ghost p-btn-sm" :disabled="busy" title="Hỏi nền tảng xem kênh còn hoạt động" @click="accountDo('account_check', @js($ja))"><span x-text="doing === 'account_check{{ $a['id'] }}' ? 'Đang kiểm tra…' : 'Kiểm tra'"></span></button>
                    <button type="button" class="p-btn-ghost p-btn-sm" :disabled="busy" title="Gia hạn quyền truy cập (token của nền tảng)" @click="accountDo('account_refresh', @js($ja))"><span x-text="doing === 'account_refresh{{ $a['id'] }}' ? 'Đang làm mới…' : 'Làm mới'"></span></button>
                    <button type="button" class="p-btn-ghost p-btn-sm text-danger" :disabled="busy" @click="accountDo('account_disconnect', @js($ja))"><span x-text="doing === 'account_disconnect{{ $a['id'] }}' ? 'Đang gỡ…' : 'Gỡ kênh'"></span></button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @else
        @include('portal.partials.empty', ['title' => 'Chưa nối kênh nào', 'hint' => 'Chưa nối kênh thì vẫn soạn, duyệt, lên kế hoạch được; đăng tự động, hộp thư và số liệu tương tác cần kênh đã nối.'])
    @endif
</div>

@if(! empty($perf['accounts']))
<div class="p-card mt-3 overflow-hidden"><div class="px-4 py-3 border-b border-line font-semibold">Hiệu quả 4 tuần ({{ \Illuminate\Support\Carbon::parse($perf['from'])->format('d/m') }} – {{ \Illuminate\Support\Carbon::parse($perf['to'])->format('d/m') }})</div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Kênh</th><th class="text-right">Người theo dõi</th><th class="text-right">Bài</th><th class="text-right">Tương tác</th><th class="text-right">Tiếp cận</th></tr></thead><tbody>
    @foreach($perf['accounts'] as $a)
        <tr><td><span class="inline-flex items-center gap-2">{!! $pf($a['platform'] ?? null) !!}{{ $nm($a['name'] ?? '') }}</span></td>
            @foreach(['followers', 'posts', 'engagement', 'reach'] as $k)@php $v = $a['numbers'][$k] ?? $a[$k] ?? null; $cur = is_array($v) ? ($v['value'] ?? $v['current'] ?? null) : $v; @endphp<td class="text-right tabular-nums">{{ $cur === null ? '—' : number_format($cur, 0, ',', '.') }}</td>@endforeach</tr>
    @endforeach
    </tbody></table></div></div>
@endif
