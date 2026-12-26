{{-- Marketing › Link theo dõi: link rút gọn có UTM, đếm lượt bấm / người bấm, thống kê theo ngày · nguồn · quốc gia; tạo từ SP hệ thống hoặc URL bất kỳ; tắt / bật link --}}
@php $pname = collect($projects)->pluck('name', 'id'); $totalClicks = collect($links)->sum('clicks'); @endphp
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'Link đang có', 'value' => number_format($meta['total'] ?? count($links), 0, ',', '.'), 'icon' => 'link', 'color' => '#1070B6'])
    @include('portal.partials.stat', ['label' => 'Tổng lượt bấm', 'value' => number_format($totalClicks, 0, ',', '.'), 'icon' => 'bolt', 'color' => '#8b5cf6'])
    @include('portal.partials.stat', ['label' => 'Người bấm (không trùng)', 'value' => number_format(collect($links)->sum('unique_clicks'), 0, ',', '.'), 'icon' => 'users', 'color' => '#16a34a'])
    @include('portal.partials.stat', ['label' => 'Đang tắt', 'value' => collect($links)->where('enabled', false)->count(), 'icon' => 'x', 'color' => '#94a3b8'])
</div>
<form method="GET" class="p-card p-3 mb-3 flex flex-wrap items-center gap-2 text-[13px]">
    <input type="hidden" name="tab" value="links">
    <label class="grow min-w-[200px] relative"><x-portal.icon name="search" class="w-4 h-4 absolute left-2.5 top-2.5 text-muted"/><input name="q" value="{{ request('q') }}" class="p-input h-9 w-full !pl-8" placeholder="Tìm nhãn, link, UTM…"></label>
    @if(count($projects) > 1)<select name="project" class="p-input h-9 !w-auto" onchange="this.form.submit()"><option value="">Mọi thương hiệu</option>@foreach($projects as $p)<option value="{{ $p['id'] }}" @selected(request('project') === $p['id'])>{{ $p['name'] }}</option>@endforeach</select>@endif
    <button type="button" class="p-btn-primary h-9 ml-auto" @click="newLink()"><x-portal.icon name="plus" class="w-4 h-4"/>Tạo link theo dõi</button>
</form>
<div class="p-card overflow-hidden">
    <div class="overflow-x-auto"><table class="p-table">
        <thead><tr><th>Link</th><th>UTM</th><th class="text-right">Lượt bấm</th><th class="text-right">Người bấm</th><th>Bật</th><th>Tạo lúc</th><th></th></tr></thead>
        <tbody>
        @forelse($links as $l)
            <tr class="{{ $l['enabled'] ? '' : 'opacity-60' }}">
                <td class="max-w-[420px]">
                    <p class="font-semibold text-[13.5px] truncate">{{ $l['label'] ?: 'Link #'.$l['id'] }}</p>
                    <div class="flex items-center gap-1.5 mt-0.5"><a href="{{ $l['short_url'] }}" target="_blank" rel="noopener" class="text-brand text-[12.5px] hover:underline">{{ preg_replace('#^https?://#', '', $l['short_url']) }}</a>
                        <button type="button" title="Sao chép" class="text-muted hover:text-brand" @click="copy(@js($l['short_url']))"><x-portal.icon name="copy" class="w-3.5 h-3.5"/></button></div>
                    <p class="text-[11.5px] text-muted truncate" title="{{ $l['destination'] }}">→ {{ $l['destination'] }}</p>
                    @if(count($projects) > 1)<p class="text-[11px] text-muted">{{ $pname[$l['project_id']] ?? '' }}</p>@endif
                </td>
                <td><div class="flex flex-wrap gap-1 max-w-[220px]">@foreach(array_filter((array) $l['utm']) as $k => $v)<span class="p-tag-gray" title="utm_{{ $k }}">{{ $k }}: {{ $v }}</span>@endforeach</div></td>
                <td class="text-right font-semibold tabular-nums">{{ number_format($l['clicks'], 0, ',', '.') }}</td>
                <td class="text-right tabular-nums">{{ number_format($l['unique_clicks'], 0, ',', '.') }}</td>
                <td><label class="inline-flex items-center cursor-pointer"><input type="checkbox" class="sr-only" @checked($l['enabled']) @click.prevent="toggleLink(@js(['id' => $l['id'], 'enabled' => $l['enabled'], 'short_url' => $l['short_url']]))"><span class="p-switch"></span></label></td>
                <td class="text-[12.5px] text-muted whitespace-nowrap">{{ $dt($l['created_at'], 'd/m/Y') }}</td>
                <td class="text-right"><button type="button" class="p-btn-default p-btn-sm" @click="openLink({{ $l['id'] }})"><x-portal.icon name="chart" class="w-4 h-4"/>Thống kê</button></td>
            </tr>
        @empty
            @include('portal.partials.empty', ['colspan' => 7, 'title' => 'Chưa có link theo dõi', 'hint' => 'Link theo dõi = link rút gọn gắn UTM: dán vào bài / bio / tin nhắn, mỗi lượt bấm được đếm theo ngày, nguồn (Facebook, TikTok…) và quốc gia.'])
        @endforelse
        </tbody>
    </table></div>
</div>
<p class="text-[12px] text-muted mt-2">Link đã tạo không sửa đích được (người đã bấm / đã in vẫn dùng) — muốn đổi thì tắt link cũ và tạo link mới.</p>
