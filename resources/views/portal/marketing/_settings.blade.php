{{-- Marketing › Cài đặt: hồ sơ thương hiệu (AI viết theo), luật hộp thư, ngày đặc biệt, giờ vàng, cài đặt đăng bài (công tắc — token có quyền marketing.settings), tự trả lời theo kênh, đội AI + hạn mức --}}
@php
    use App\Support\Marketing\MarketingUi;
    $subs = ['brand' => ['Hồ sơ thương hiệu', 'tag'], 'inbox' => ['Luật hộp thư', 'chat'], 'dates' => ['Ngày đặc biệt', 'clock'], 'golden' => ['Giờ vàng', 'bolt'], 'publish' => ['Đăng bài & duyệt', 'shield'], 'ai' => ['Đội AI & hạn mức', 'users']];
    $su = fn ($s, $q = []) => route($pr.'.mkt', array_merge(['tab' => 'settings', 'sub' => $s], $q));
@endphp
<div class="grid lg:grid-cols-[220px_1fr] gap-3 items-start">
    <nav class="p-card p-1.5 lg:sticky lg:top-20">
        @foreach($subs as $k => [$label, $ic])
            <a href="{{ $su($k, $k === 'brand' && $project ? ['project' => $project] : []) }}" class="flex items-center gap-2 px-3 h-9 rounded-lg text-[13.5px] {{ $sub === $k ? 'bg-black/[.05] font-semibold text-ink' : 'text-muted hover:text-ink hover:bg-black/[.03]' }}"><x-portal.icon :name="$ic" class="w-4 h-4"/>{{ $label }}</a>
        @endforeach
    </nav>
    <div class="min-w-0">
    @if($sub === 'brand')
        <div class="p-card p-5" x-data="mktBrand(@js($brand ?? []), @js($project))">
            <div class="flex flex-wrap items-center gap-2 mb-1"><p class="font-semibold text-[15px] flex-1">Hồ sơ thương hiệu</p>
                @if(count($projects) > 1)<select class="p-input h-9 !w-auto" onchange="location.href=this.value">@foreach($projects as $p)<option value="{{ $su('brand', ['project' => $p['id']]) }}" @selected($project === $p['id'])>{{ $p['name'] }}</option>@endforeach</select>@endif</div>
            <p class="text-[13px] text-muted mb-4">AI viết bài, viết chiến dịch và gợi ý trả lời hộp thư theo giọng văn, từ nên / tránh dùng và các dữ kiện dưới đây.</p>
            @if($brandErr)<p class="text-danger text-[13px] mb-3">{{ $brandErr }}</p>@endif
            <div class="grid gap-4 text-[13px]">
                <label class="grid gap-1"><span class="p-label">Giọng văn</span><textarea x-model="f.tone" rows="3" class="p-input h-auto py-2" placeholder="VD: Sang trọng nhưng gần gũi, câu ngắn, gọi khách là “nàng”…"></textarea></label>
                <div class="grid md:grid-cols-2 gap-3">
                    <label class="grid gap-1"><span class="p-label">Từ nên dùng <span class="text-muted font-normal">(phẩy)</span></span><textarea x-model="f.words_preferred" rows="2" class="p-input h-auto py-2"></textarea></label>
                    <label class="grid gap-1"><span class="p-label">Từ tránh dùng <span class="text-muted font-normal">(phẩy)</span></span><textarea x-model="f.words_avoided" rows="2" class="p-input h-auto py-2"></textarea></label>
                </div>
                <div class="grid md:grid-cols-[1fr_160px] gap-3">
                    <label class="grid gap-1"><span class="p-label">Chữ ký</span><input x-model="f.signature" class="p-input h-9" placeholder="VD: TÊN HÃNG Việt Nam"></label>
                    <label class="grid gap-1"><span class="p-label">Ngôn ngữ</span><select x-model="f.language" class="p-input h-9"><option value="vi">Tiếng Việt</option><option value="en">English</option></select></label>
                </div>
                <div>
                    <div class="flex items-center mb-1.5"><span class="p-label flex-1">Dữ kiện thương hiệu <span class="text-muted font-normal">(AI chỉ nói đúng những điều này: sản phẩm, bảo hành, địa chỉ, giờ mở cửa…)</span></span>
                        <button type="button" class="p-btn-ghost p-btn-sm" @click="addFact()"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm</button></div>
                    <div class="space-y-2">
                        <template x-for="(x, i) in f.facts" :key="i">
                            <div class="flex gap-2 items-start"><input x-model="x.label" class="p-input h-9 w-44 shrink-0" placeholder="Tên (VD: Bảo hành)" maxlength="60">
                                <textarea x-model="x.value" rows="1" class="p-input h-auto py-2 flex-1" placeholder="Nội dung" maxlength="300"></textarea>
                                <span x-show="x.auto_reply" class="p-tag-blue mt-2" title="Dùng cho tự trả lời — đổi ở trang dịch vụ">Tự trả lời</span>
                                <button type="button" class="p-btn-ghost p-btn-sm !px-1.5 mt-0.5 text-danger" @click="f.facts.splice(i, 1)"><x-portal.icon name="trash" class="w-4 h-4"/></button></div>
                        </template>
                        <p x-show="!f.facts.length" class="text-muted text-[12.5px]">Chưa có dữ kiện.</p>
                    </div>
                </div>
                <div class="flex justify-end"><button type="button" class="p-btn-primary" :disabled="busy" @click="act('brand_save', f, { reload: true }).catch(() => {})"><x-portal.icon name="save" class="w-4 h-4"/>Lưu hồ sơ</button></div>
            </div>
        </div>

    @elseif($sub === 'inbox')
        <div class="p-card overflow-hidden mb-3">
            <div class="px-4 py-3 border-b border-line flex items-center"><div class="flex-1"><p class="font-semibold">Luật hộp thư</p><p class="text-[12.5px] text-muted">Tin mới khớp điều kiện → gắn nhãn, đặt ưu tiên. Chạy từ trên xuống.</p></div>
                @unless($rulesErr)<button type="button" class="p-btn-primary p-btn-sm" @click="editRule()"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm luật</button>@endunless</div>
            @if($rulesErr)<p class="px-4 py-6 text-[13px] text-muted">{{ $rulesErr }} Bật Hộp thư trên dịch vụ marketing rồi quay lại.</p>
            @else
            <div class="divide-y divide-line">
                @forelse($rules as $r)
                    <div class="px-4 py-3 flex items-start gap-3 {{ ($r['enabled'] ?? true) ? '' : 'opacity-60' }}">
                        <div class="flex-1 min-w-0"><p class="font-semibold text-[13.5px]">{{ $r['name'] }} @unless($r['enabled'] ?? true)<span class="p-tag-gray">Tắt</span>@endunless</p>
                            <p class="text-[12.5px] text-muted mt-0.5">Khi: {{ collect([implode(', ', $r['conditions']['keywords'] ?? []) ?: null, collect($r['conditions']['categories'] ?? [])->map(fn ($c) => MarketingUi::INBOX_CATEGORY[$c] ?? $c)->implode(', ') ?: null,
                                collect($r['conditions']['kinds'] ?? [])->map(fn ($c) => MarketingUi::INBOX_KIND[$c] ?? $c)->implode(', ') ?: null])->filter()->implode(' · ') ?: 'mọi tin' }}
                                → {{ collect([! empty($r['actions']['label']) ? 'nhãn "'.$r['actions']['label'].'"' : null, ! empty($r['actions']['priority']) ? 'ưu tiên '.(MarketingUi::PRIORITY[$r['actions']['priority']] ?? '') : null, ! empty($r['actions']['stop']) ? 'dừng luật sau' : null])->filter()->implode(', ') ?: '—' }}</p></div>
                        <button type="button" class="p-btn-ghost p-btn-sm" @click="editRule(@js($r))">Sửa</button>
                        <button type="button" class="p-btn-ghost p-btn-sm text-danger" @click="deleteRule(@js(['id' => $r['id'], 'name' => $r['name']]))">Xoá</button>
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-[13px] text-muted">Chưa có luật.</p>
                @endforelse
            </div>
            @endif
        </div>
        <div class="p-card p-4">
            <p class="font-semibold">Tự trả lời theo kênh</p>
            <p class="text-[12.5px] text-muted mt-1">Tự trả lời bình luận / tin nhắn an toàn (khen, cảm ơn, hỏi thông tin) theo mẫu câu hoặc AI. Đổi được tại đây khi token có quyền <code class="text-[12px]">marketing.settings</code>. @if($autoErr)<span class="text-danger">{{ $autoErr }}</span>@endif</p>
            @if(! empty($auto['paused']))<p class="text-[12.5px] mt-2"><span class="p-tag-orange">Đang tạm dừng tự trả lời</span> (mục Đăng bài &amp; duyệt)</p>@endif
            @forelse(($auto['accounts'] ?? []) as $ar)
                @php $aid = (int) ($ar['social_account']['id'] ?? 0); @endphp
                <div class="mt-3 rounded-xl border border-line" x-data="{ open: false }">
                    <button type="button" class="w-full px-3 py-2.5 flex items-center gap-2 text-left text-[13px]" @click="open = !open">{!! $pf($ar['social_account']['platform'] ?? null, 18) !!}<span class="font-medium flex-1">{{ $nm($ar['social_account']['name'] ?? '') }}</span>
                        @if(! ($ar['auto_supported'] ?? true))<span class="p-tag-gray">Nền tảng không cho tự trả lời</span>@else<span class="text-muted">{{ collect($ar['rules'] ?? [])->where('enabled', true)->count() }} luật bật · còn {{ $ar['remaining_today'] ?? '—' }} lượt hôm nay</span>@endif
                        <x-portal.icon name="chevron-down" class="w-4 h-4 text-muted"/></button>
                    <div x-show="open" x-cloak class="border-t border-line divide-y divide-line">
                        @foreach($ar['rules'] ?? [] as $rule)
                            <div class="px-3 py-2.5 text-[13px]" x-data="{ tpl: @js($rule['template'] ?? ''), edit: false }">
                                <div class="flex items-center gap-2">
                                    <label class="inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only" @checked($rule['enabled'] ?? false) :disabled="busy || {{ ($ar['auto_supported'] ?? true) ? 'false' : 'true' }}" @click.prevent="saveAutoRule({{ $aid }}, @js($rule), { enabled: @js(! ($rule['enabled'] ?? false)), template: tpl })"><span class="p-switch"></span></label>
                                    <span class="flex-1">{{ \App\Support\Marketing\MarketingUi::INBOX_CATEGORY[$rule['category']] ?? ($rule['category_label'] ?? $rule['category']) }}</span>
                                    <span class="text-[12px] text-muted">{{ ($rule['mode'] ?? 'template') === 'ai' ? 'AI viết' : 'Mẫu câu' }} · tối đa {{ $rule['daily_cap'] ?? '—' }}/ngày</span>
                                    <button type="button" class="text-brand text-[12px]" x-show="{{ ($rule['mode'] ?? 'template') === 'template' ? 'true' : 'false' }}" @click="edit = !edit">Mẫu câu</button>
                                </div>
                                <div x-show="edit" x-cloak class="mt-2 space-y-1.5"><textarea x-model="tpl" rows="2" maxlength="5000" class="p-input h-auto py-2 w-full" placeholder="VD: Cảm ơn bạn đã ủng hộ {{ config('opg.site.name') }} ạ!"></textarea>
                                    <button type="button" class="p-btn-primary p-btn-sm" :disabled="busy" @click="saveAutoRule({{ $aid }}, @js($rule), { template: tpl })">Lưu mẫu câu</button></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="text-[12.5px] text-muted mt-2">Chưa có kênh đã nối hỗ trợ tự trả lời.</p>
            @endforelse
            <a href="{{ $dash('marketing/inbox') }}" target="_blank" rel="noopener" class="p-btn-ghost p-btn-sm mt-3"><x-portal.icon name="external" class="w-4 h-4"/>Mở trên dịch vụ</a>
        </div>

    @elseif($sub === 'dates')
        <div class="p-card overflow-hidden mb-3">
            <div class="px-4 py-3 border-b border-line flex items-center"><div class="flex-1"><p class="font-semibold">Ngày riêng của tổ chức</p><p class="text-[12.5px] text-muted">Ngày ra mắt, sinh nhật thương hiệu, ngày nghỉ (không đăng)… hiện trên lịch và nhắc chuẩn bị trước.</p></div>
                <button type="button" class="p-btn-primary p-btn-sm" @click="dateForm = { id: null, kind: 'date', name: '', date: '', ends_on: '', yearly: false, lead_days: 7 }"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm ngày</button></div>
            <div class="divide-y divide-line">
                @forelse($dates as $d)
                    <div class="px-4 py-3 flex items-center gap-3">
                        <span class="p-stat-ic !w-9 !h-9 shrink-0 text-[11px] font-bold">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m') }}</span>
                        <div class="flex-1"><p class="font-semibold text-[13.5px]">{{ $d['name'] }} @if(($d['kind'] ?? '') === 'blackout')<span class="p-tag-red">Không đăng</span>@endif @if($d['yearly'] ?? false)<span class="p-tag-gray">Hằng năm</span>@endif</p>
                            <p class="text-[12px] text-muted">{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y') }}{{ ! empty($d['ends_on']) ? ' – '.\Illuminate\Support\Carbon::parse($d['ends_on'])->format('d/m/Y') : '' }} · chuẩn bị trước {{ $d['lead_days'] ?? 0 }} ngày</p></div>
                        <button type="button" class="p-btn-ghost p-btn-sm" @click="dateForm = @js(['id' => $d['id'], 'kind' => $d['kind'] ?? 'date', 'name' => $d['name'], 'date' => $d['date'], 'ends_on' => $d['ends_on'] ?? '', 'yearly' => (bool) ($d['yearly'] ?? false), 'lead_days' => $d['lead_days'] ?? 7])">Sửa</button>
                        <button type="button" class="p-btn-ghost p-btn-sm text-danger" @click="deleteDate(@js(['id' => $d['id'], 'name' => $d['name']]))">Xoá</button>
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-[13px] text-muted">Chưa có ngày riêng.</p>
                @endforelse
            </div>
        </div>
        <div class="p-card p-4"><p class="font-semibold mb-2">Mùa / ngày lễ có sẵn</p>
            <div class="flex flex-wrap gap-1.5">@foreach($seasonList as $s)<span class="p-tag-gray" title="Chuẩn bị trước {{ $s['lead_days'] ?? '' }} ngày">{{ $s['name'] }}</span>@endforeach</div></div>

    @elseif($sub === 'golden')
        @php $cells = collect($golden['heatmap']['cells'] ?? []); $max = max(0.0001, (float) $cells->max('score')); $wd = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN']; @endphp
        <div class="p-card p-5">
            <div class="flex flex-wrap items-center gap-2 mb-1"><p class="font-semibold text-[15px] flex-1">Giờ vàng đăng bài</p>
                <div class="inline-flex rounded-xl bg-black/[.04] p-0.5">@foreach(['facebook_page', 'instagram', 'tiktok', 'youtube', 'threads'] as $p)<a href="{{ $su('golden', ['platform' => $p]) }}" class="px-2.5 h-8 inline-flex items-center gap-1.5 rounded-[10px] text-[12.5px] {{ $golden['platform'] === $p ? 'bg-white shadow-btn font-semibold' : 'text-muted' }}">{!! $pf($p, 16) !!}{{ MarketingUi::platform($p)['label'] }}</a>@endforeach</div></div>
            <p class="text-[12.5px] text-muted mb-3">Giờ gợi ý 7 ngày tới (hiện trong ô chọn giờ khi soạn bài). Bản đồ nhiệt tính từ tương tác của bài đã đăng trên kênh của bạn — chưa có bài thì dùng số liệu chung của ngành.</p>
            <div class="grid grid-cols-7 gap-2 mb-5">
                @foreach($golden['week'] as $d)
                    <div class="rounded-xl border border-line p-2 text-center"><p class="text-[11.5px] text-muted">{{ \Illuminate\Support\Carbon::parse($d['date'])->locale('vi')->isoFormat('dd D/M') }}</p>
                        @foreach($d['times'] ?? [] as $t)<p class="text-[13px] font-semibold text-brand">{{ $t }}</p>@endforeach</div>
                @endforeach
            </div>
            <div class="overflow-x-auto"><div class="min-w-[640px]">
                <div class="grid gap-[3px]" style="grid-template-columns: 28px repeat(24, 1fr)">
                    <span></span>@for($h = 0; $h < 24; $h++)<span class="text-[10px] text-muted text-center">{{ $h }}</span>@endfor
                    @foreach($wd as $w => $wl)
                        <span class="text-[11px] text-muted self-center">{{ $wl }}</span>
                        @for($h = 0; $h < 24; $h++)
                            @php $c = $cells->first(fn ($x) => $x['weekday'] == $w && $x['hour'] == $h); $s = $c['score'] ?? null; @endphp
                            <span class="h-6 rounded-[4px] {{ $s === null ? 'bg-black/[.04]' : '' }}" @if($s !== null) style="background: rgba(16,112,182,{{ round(.12 + .88 * $s / $max, 2) }})" @endif title="{{ $wl }} {{ $h }}h · {{ $c['posts'] ?? 0 }} bài{{ $s !== null ? ' · điểm '.round($s, 2) : '' }}"></span>
                        @endfor
                    @endforeach
                </div>
            </div></div>
            @if($cells->whereNotNull('score')->isEmpty())<p class="text-[12px] text-muted mt-2">Chưa có bài đã đăng trên kênh này nên bản đồ nhiệt còn trống.</p>@endif
        </div>

    @elseif($sub === 'publish')
        @php $s = $settings; $sw = ['two_person_approval' => ['Duyệt 2 người', 'Người gửi duyệt không được tự duyệt bài của mình.'], 'publishing_paused' => ['Tạm dừng đăng bài', 'Bật khi có sự cố: mọi bài đã lên lịch giữ lại, không đăng.'],
            'auto_reply_paused' => ['Tạm dừng tự trả lời', 'Dừng mọi trả lời tự động ở hộp thư.'], 'weekly_suggestions_enabled' => ['Gợi ý hằng tuần', 'AI đề xuất bài mỗi tuần từ xu hướng.']]; @endphp
        <div class="p-card p-5">
            <p class="font-semibold text-[15px]">Đăng bài &amp; duyệt</p>
            <p class="text-[12.5px] text-muted mb-2">Công tắc an toàn của cả tổ chức. Đổi được ngay tại đây khi token của kết nối có quyền <code class="text-[12px]">marketing.settings</code> (và thành viên sở hữu token là chủ / quản trị); chưa có thì hệ thống chỉ cách cấp.</p>
            @if(! empty($s['publishing_paused']))<div class="rounded-xl border border-amber-200 bg-[#FFFAEB] px-3 py-2 text-[13px] mb-2"><b>Đang tạm dừng đăng bài</b>{{ ! empty($s['publishing_paused_at']) ? ' từ '.$dt($s['publishing_paused_at'], 'H:i d/m') : '' }}{{ ! empty($s['publishing_paused_by']['name']) ? ' · '.$nm($s['publishing_paused_by']['name']) : '' }} — bài đã lên lịch đang được giữ lại.</div>@endif
            <div class="divide-y divide-line">
                @foreach($sw as $k => [$label, $hint])
                    <div class="flex items-start gap-3 py-3">
                        <label class="inline-flex items-center cursor-pointer mt-0.5" title="{{ ! empty($s[$k]) ? 'Bấm để tắt' : 'Bấm để bật' }}"><input type="checkbox" class="sr-only" @checked(! empty($s[$k])) :disabled="busy" @click.prevent="setSwitch(@js($k), @js(empty($s[$k])), @js($label))"><span class="p-switch"></span></label>
                        <div class="flex-1"><p class="font-medium text-[13.5px]">{{ $label }} <span x-show="doing === 's{{ $k }}'" class="text-[12px] text-muted font-normal">· đang lưu…</span></p><p class="text-[12.5px] text-muted">{{ $hint }}</p></div>
                        <span class="{{ ! empty($s[$k]) ? 'p-tag-green' : 'p-tag-gray' }} shrink-0">{{ ! empty($s[$k]) ? 'Bật' : 'Tắt' }}</span>
                    </div>
                @endforeach
                <div class="py-3 text-[13px]"><span class="text-muted">Nhãn nội dung AI:</span> {{ $s['ai_label_line'] ?? '—' }}</div>
                <div class="py-3 text-[13px]"><span class="text-muted">Giới hạn liên hệ cùng 1 người:</span> {{ $s['contact_cap']['max_touches'] ?? '—' }} lần / {{ $s['contact_cap']['window_days'] ?? '—' }} ngày</div>
            </div>
            <a href="{{ $dash('marketing') }}" target="_blank" rel="noopener" class="p-btn-ghost p-btn-sm mt-2"><x-portal.icon name="external" class="w-4 h-4"/>Mở trên dịch vụ</a>
        </div>

    @else
        <div class="p-card overflow-hidden mb-3"><div class="px-4 py-3 border-b border-line"><p class="font-semibold">Đội AI</p><p class="text-[12.5px] text-muted">Trợ lý AI nhận việc như một thành viên (giao bài cho "Nội dung" để AI viết).</p></div>
            <div class="divide-y divide-line">@foreach($team as $t)
                <div class="px-4 py-3 flex items-center gap-3"><span class="p-avatar !w-9 !h-9 !bg-[#ede9fe] !text-[#6D28D9]">AI</span>
                    <div class="flex-1"><p class="font-semibold text-[13.5px]">{{ MarketingUi::TEAMMATES[$t['role']] ?? $t['name'] }}</p>@if($t['instructions'])<p class="text-[12px] text-muted line-clamp-1">{{ $t['instructions'] }}</p>@endif</div>
                    <span class="text-[12px] text-muted">còn {{ $t['remaining_today'] }}/{{ $t['daily_cap'] }} lượt hôm nay</span>{!! ($t['enabled'] ?? false) ? '<span class="p-tag-green">Bật</span>' : '<span class="p-tag-gray">Tắt</span>' !!}</div>
            @endforeach</div></div>
        <div class="p-card p-4"><p class="font-semibold mb-3">Hạn mức tháng này</p>
            @foreach(array_merge($quotas['marketing'] ?? [], isset($quotas['ai_money']) ? [$quotas['ai_money']] : []) as $q)
                @php $money = $q['key'] === 'ai_monthly_micro_usd'; $fmt = fn ($v) => $money ? '$'.number_format($v / 1e6, 2) : number_format($v, 0, ',', '.'); @endphp
                <div class="flex justify-between text-[13px] py-1.5 border-b border-line last:border-0"><span>{{ ['marketing_ai_posts_monthly' => 'Bài AI viết', 'ai_images_monthly' => 'Ảnh AI', 'ai_video_seconds_monthly' => 'Giây video AI', 'ai_monthly_micro_usd' => 'Chi phí AI'][$q['key']] ?? $q['key'] }}</span>
                    <span class="tabular-nums">{{ $fmt($q['used']) }} / {{ $q['limit'] === null ? 'không giới hạn' : $fmt($q['limit']) }}</span></div>
            @endforeach</div>
    @endif
    </div>
</div>

<template x-teleport="body"><div>
{{-- ngăn sửa luật hộp thư --}}
<div x-show="rule" x-cloak class="fixed inset-0 z-50 bg-black/40 grid place-items-center p-4" @keydown.escape.window="rule = null">
    <div class="p-card w-full max-w-lg p-5 text-[13px] space-y-3" @click.outside="rule = null" x-show="rule" x-transition>
        <p class="font-semibold text-[15px]" x-text="rule && rule.id ? 'Sửa luật' : 'Thêm luật hộp thư'"></p>
        <template x-if="rule"><div class="space-y-3">
            <label class="grid gap-1"><span class="p-label">Tên luật</span><input x-model="rule.name" class="p-input h-9" placeholder="VD: Khiếu nại → ưu tiên cao"></label>
            <label class="grid gap-1"><span class="p-label">Từ khoá <span class="text-muted font-normal">(phẩy; trống = không xét)</span></span><input x-model="rule.keywords" class="p-input h-9" placeholder="bảo hành, đổi trả, lỗi"></label>
            <div><span class="p-label">Chủ đề</span><div class="flex flex-wrap gap-1.5 mt-1">@foreach(MarketingUi::INBOX_CATEGORY as $k => $v)<label class="inline-flex items-center gap-1 rounded-full border border-line px-2 h-7 text-[12px] cursor-pointer"><input type="checkbox" value="{{ $k }}" x-model="rule.categories">{{ $v }}</label>@endforeach</div></div>
            <div class="flex flex-wrap gap-4">
                <div><span class="p-label">Loại</span><div class="flex gap-2 mt-1">@foreach(MarketingUi::INBOX_KIND as $k => $v)<label class="inline-flex items-center gap-1"><input type="checkbox" value="{{ $k }}" x-model="rule.kinds">{{ $v }}</label>@endforeach</div></div>
                <div><span class="p-label">Cảm xúc</span><div class="flex gap-2 mt-1">@foreach(MarketingUi::SENTIMENT as $k => $v)<label class="inline-flex items-center gap-1"><input type="checkbox" value="{{ $k }}" x-model="rule.sentiments">{{ $v[0] }}</label>@endforeach</div></div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <label class="grid gap-1"><span class="p-label">Gắn nhãn</span><input x-model="rule.label" maxlength="40" class="p-input h-9" placeholder="VD: khiếu nại"></label>
                <label class="grid gap-1"><span class="p-label">Ưu tiên</span><select x-model="rule.priority" class="p-input h-9"><option value="">Giữ nguyên</option>@foreach(MarketingUi::PRIORITY as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
            </div>
            <label class="flex items-center gap-2"><input type="checkbox" x-model="rule.stop"> Khớp luật này thì không xét các luật sau</label>
            <label class="flex items-center gap-2"><input type="checkbox" x-model="rule.enabled"> Đang bật</label>
        </div></template>
        <div class="flex justify-end gap-2 pt-1"><button type="button" class="p-btn-ghost" @click="rule = null">Huỷ</button><button type="button" class="p-btn-primary" :disabled="busy || !rule || !rule.name" @click="saveRule()">Lưu luật</button></div>
    </div>
</div>
{{-- ngăn sửa ngày --}}
<div x-show="dateForm" x-cloak class="fixed inset-0 z-50 bg-black/40 grid place-items-center p-4" @keydown.escape.window="dateForm = null">
    <div class="p-card w-full max-w-md p-5 text-[13px] space-y-3" @click.outside="dateForm = null">
        <p class="font-semibold text-[15px]" x-text="dateForm && dateForm.id ? 'Sửa ngày' : 'Thêm ngày riêng'"></p>
        <template x-if="dateForm"><div class="space-y-3">
            <div class="inline-flex rounded-xl bg-black/[.04] p-0.5" x-show="!dateForm.id"><button type="button" class="px-3 h-8 rounded-[10px]" :class="dateForm.kind === 'date' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="dateForm.kind = 'date'">Ngày sự kiện</button><button type="button" class="px-3 h-8 rounded-[10px]" :class="dateForm.kind === 'blackout' ? 'bg-white shadow-btn font-semibold' : 'text-muted'" @click="dateForm.kind = 'blackout'">Ngày không đăng</button></div>
            <label class="grid gap-1"><span class="p-label">Tên</span><input x-model="dateForm.name" class="p-input h-9" placeholder="VD: Sinh nhật TÊN HÃNG"></label>
            <div class="grid grid-cols-2 gap-3"><label class="grid gap-1"><span class="p-label">Từ ngày</span><input type="date" x-model="dateForm.date" class="p-input h-9"></label><label class="grid gap-1"><span class="p-label">Đến ngày <span class="text-muted font-normal">(tuỳ chọn)</span></span><input type="date" x-model="dateForm.ends_on" class="p-input h-9"></label></div>
            <div class="grid grid-cols-2 gap-3 items-end"><label class="grid gap-1"><span class="p-label">Chuẩn bị trước (ngày)</span><input type="number" min="0" max="120" x-model.number="dateForm.lead_days" class="p-input h-9"></label><label class="flex items-center gap-2 h-9"><input type="checkbox" x-model="dateForm.yearly"> Lặp hằng năm</label></div>
        </div></template>
        <div class="flex justify-end gap-2"><button type="button" class="p-btn-ghost" @click="dateForm = null">Huỷ</button><button type="button" class="p-btn-primary" :disabled="busy || !dateForm || !dateForm.name || !dateForm.date" @click="saveDate()">Lưu</button></div>
    </div>
</div>
</div></template>
