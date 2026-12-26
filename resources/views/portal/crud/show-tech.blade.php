{{-- Tab "Kỹ thuật": mã định danh / tham chiếu, khoá ngoại thô, mã gốc của trạng thái, JSON (bảng + bản gốc + sao chép), trường trống. Biến: $fields, $record --}}
@php
    $H = \App\Portal\Humanize::class;
    $ids = collect([['ID', '#'.$record->getKey(), (string) $record->getKey()]]);
    foreach ($fields as $f) {
        if ($f['key'] === 'id' || ($f['key'] === null && $f['label'] === 'ID')) continue;
        if ($f['tech'] && $f['type'] !== 'json' && ! in_array($f['type'], ['tags', 'images'], true)) {
            $plain = $f['empty'] ? null : ($f['fk'] ? $f['fk']['id'] : ($f['code'] ?? (is_scalar($f['value']) ? (string) $f['value'] : null)));
            $ids->push([$f['label'], $f['fk'] || $f['code'] || $plain === null || in_array($f['type'], ['bool', 'datetime', 'date', 'money'], true) ? $f['html'] : e($plain), $plain, $f['key']]);
        } elseif ($f['fk']) {
            $ids->push([$f['label'].' (ID)', e($f['fk']['id']), (string) $f['fk']['id'], $f['key']]);
        } elseif ($f['code'] !== null) {
            $ids->push([$f['label'].' (mã gốc)', e($f['code']), $f['code'], $f['key']]);
        } elseif ($f['tech'] && in_array($f['type'], ['tags', 'images'], true)) {
            $ids->push([$f['label'], $f['html'], $f['empty'] ? null : json_encode($f['value'], JSON_UNESCAPED_UNICODE), $f['key']]);
        }
    }
    $jsons = $fields->filter(fn ($f) => $f['tech'] && $f['type'] === 'json');
    $empties = $fields->filter(fn ($f) => ! $f['tech'] && $f['empty']);
@endphp
<p class="text-muted text-[13px] px-1">Dữ liệu dành cho kỹ thuật / đối soát: mã định danh, mã tham chiếu với TikTok / dịch vụ marketing và dữ liệu gốc hệ thống lưu. Không cần xem khi làm việc hằng ngày.</p>

<div class="p-section">
    <div class="p-section-head"><p class="p-section-title flex items-center gap-2"><span class="w-7 h-7 rounded-lg grid place-items-center bg-black/[.05] text-muted"><x-portal.icon name="tag" class="w-4 h-4"/></span>Mã định danh &amp; tham chiếu</p><span class="text-muted text-[13px]">{{ $ids->count() }} mục</span></div>
    <dl class="divide-y divide-line">
        @foreach($ids as $row)
            <div class="grid grid-cols-[minmax(130px,38%)_1fr_auto] gap-3 px-5 py-2.5 items-center">
                <dt class="text-muted">{{ $row[0] }}@if(!empty($row[3]))<span class="block font-mono text-[11px] opacity-70">{{ $row[3] }}</span>@endif</dt>
                <dd class="min-w-0 break-all font-mono text-[13px]">{!! $row[1] !!}</dd>
                <dd>@if($row[2] !== null && $row[2] !== '')<button type="button" onclick="copyText(@js($row[2]))" class="p-btn-ghost p-btn-sm" title="Sao chép"><x-portal.icon name="copy" class="w-3.5 h-3.5"/></button>@endif</dd>
            </div>
        @endforeach
    </dl>
</div>

@foreach($jsons as $f)
    @php $rows = $f['empty'] ? [] : $H::jsonRows($f['value']); $pretty = json_encode($f['value'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); @endphp
    <div class="p-section" x-data="{ raw: false }">
        <div class="p-section-head">
            <p class="p-section-title flex items-center gap-2"><span class="w-7 h-7 rounded-lg grid place-items-center bg-black/[.05] text-muted"><x-portal.icon name="file" class="w-4 h-4"/></span>{{ $f['label'] }}@if($f['key'])<span class="font-mono text-[11px] text-muted font-normal">{{ $f['key'] }}</span>@endif</p>
            @unless($f['empty'])
                <div class="flex items-center gap-1.5">
                    <div class="inline-flex rounded-lg border border-line p-0.5 text-[12.5px]">
                        <button type="button" @click="raw = false" :class="!raw && 'bg-black/[.06] font-semibold'" class="px-2 h-7 rounded-md">Bảng</button>
                        <button type="button" @click="raw = true" :class="raw && 'bg-black/[.06] font-semibold'" class="px-2 h-7 rounded-md">JSON gốc</button>
                    </div>
                    <button type="button" onclick="copyText(@js($pretty))" class="p-btn-default p-btn-sm"><x-portal.icon name="copy" class="w-3.5 h-3.5"/>Sao chép</button>
                </div>
            @endunless
        </div>
        @if($f['empty'])
            <p class="px-5 py-4 text-muted">—</p>
        @else
            <div x-show="!raw" class="divide-y divide-line">
                @foreach($rows as [$path, $label, $val])
                    <div class="grid grid-cols-[minmax(130px,38%)_1fr] gap-3 px-5 py-2"><dt class="text-muted">{{ $label }}<span class="block font-mono text-[11px] opacity-70 break-all">{{ $path }}</span></dt><dd class="min-w-0 break-all">{{ $val }}</dd></div>
                @endforeach
                @if(count($rows) >= 200)<p class="px-5 py-2 text-muted text-[12.5px]">Chỉ hiện 200 dòng đầu — xem đủ ở "JSON gốc".</p>@endif
            </div>
            <pre x-show="raw" x-cloak class="m-0 px-5 py-3 text-xs whitespace-pre-wrap break-all bg-black/[.03] max-h-96 overflow-auto rounded-b-[14px]">{{ $pretty }}</pre>
        @endif
    </div>
@endforeach

@if($empties->isNotEmpty())
    <div class="p-section">
        <div class="p-section-head"><p class="p-section-title">Trường chưa có dữ liệu</p><span class="text-muted text-[13px]">{{ $empties->count() }} trường — ẩn ở tab "Thông tin"</span></div>
        <dl class="grid md:grid-cols-2">
            @foreach($empties as $f)
                <div class="grid grid-cols-[minmax(110px,50%)_1fr] gap-3 px-5 py-2 border-b border-line"><dt class="text-muted">{{ $f['label'] }}</dt><dd class="text-muted">—</dd></div>
            @endforeach
        </dl>
    </div>
@endif
