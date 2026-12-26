{{-- Thẻ "Tóm tắt" cột phải: trạng thái, số tiền chính, gian hàng / người, ngày chính; mã bản ghi là chip sao chép. Biến: $fields, $record, $res, $portal --}}
@php $sum = \App\Portal\Humanize::summary($fields->all()); @endphp
<div class="p-section">
    <div class="p-section-head">
        <p class="p-section-title">Tóm tắt</p>
        <button type="button" onclick="copyText(@js((string) $record->getKey()))" class="inline-flex items-center gap-1 h-6 px-2 rounded-full border border-line text-[12px] text-muted hover:text-ink" title="Sao chép mã">Mã: #{{ $record->getKey() }}<x-portal.icon name="copy" class="w-3 h-3"/></button>
    </div>
    @if($sum)
        <dl class="divide-y divide-line">
            @foreach($sum as $f)
                <div class="flex justify-between items-center gap-3 px-5 py-2.5"><dt class="text-muted shrink-0">{{ $f['label'] }}</dt><dd class="text-right min-w-0 break-words">{!! in_array($f['type'], ['datetime'], true) ? \App\Portal\Humanize::format($f['value'], 'datetime') : $f['html'] !!}</dd></div>
            @endforeach
        </dl>
    @endif
    <div class="px-5 py-3 bg-head rounded-b-lg flex flex-wrap gap-2">
        @if($res->canEdit)<a href="{{ $res->editLink($record) }}" class="p-btn-primary"><x-portal.icon name="edit" class="w-4 h-4"/>Sửa</a>@endif
        <a href="{{ route('portal.crud.index', [$portal, $res->key]) }}" class="p-btn-default" data-list-back>Về danh sách</a>
    </div>
</div>
