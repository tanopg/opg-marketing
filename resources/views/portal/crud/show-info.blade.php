{{-- Tab "Thông tin": trường dễ hiểu gom thẻ (App\Portal\Humanize), ẩn trường trống. Biến: $fields (Collection từ Humanize::fields), $hasSections --}}
@php
    $order = array_keys(\App\Portal\Humanize::GROUPS);
    $rank = fn ($f) => match (true) { $f['type'] === 'enum' && (bool) preg_match('/(^|_)(status|state)$/', (string) $f['key']) => 0, $f['type'] === 'enum' => 1, $f['type'] === 'bool' => 3, default => 2 };
    $cards = $fields->reject(fn ($f) => $f['tech'] || $f['empty'])->groupBy('group')
        ->sortBy(fn ($x, $g) => ($i = array_search($g, $order, true)) === false ? 99 : $i)
        ->map(fn ($list, $g) => $g === 'Thông tin chính' ? $list->sortBy($rank)->values() : $list->values());
    // thẻ rộng (nhiều trường, văn bản dài, ảnh) chiếm cả dòng; thẻ nhỏ xếp 2 cột kiểu masonry cho khỏi hở
    $isWide = fn ($list, $g) => $list->count() > 6 || in_array($g, ['Nội dung', 'Hình ảnh'], true) || $list->contains(fn ($f) => in_array($f['type'], ['longtext', 'images', 'tags'], true));
    // giữ thứ tự thẻ; các thẻ nhỏ liền nhau gom vào 1 khối 2 cột (khối chỉ 1 thẻ nhỏ thì để cả dòng)
    $blocks = [];
    foreach ($cards as $g => $l) {
        $w = $isWide($l, $g);
        if (! $w && $blocks && ! end($blocks)[1]) { $blocks[array_key_last($blocks)][0][$g] = $l; continue; }
        $blocks[] = [[$g => $l], $w];
    }
    $blocks = array_map(fn ($b) => [collect($b[0]), $b[1] || count($b[0]) === 1], $blocks);
    // thẻ chỉ có tiền → "Tiền"; chỉ có số lượng → "Số lượng"
    $title = fn ($list, $g) => $g !== 'Tiền & số lượng' ? $g : ($list->every(fn ($f) => $f['type'] === 'money') ? 'Tiền' : ($list->every(fn ($f) => $f['type'] === 'number') ? 'Số lượng' : $g));
@endphp
@if($cards->isNotEmpty())
    @foreach($blocks as [$set, $isWideSet])
        <div class="{{ $isWideSet ? 'space-y-4' : 'md:columns-2 gap-4 [&>*]:break-inside-avoid [&>*]:mb-4' }}">
            @foreach($set as $group => $list)
                @php
                    $twoCol = $isWideSet && $list->count() > 6 && ! $list->contains(fn ($f) => $f['type'] === 'longtext');
                    $chunks = $twoCol ? $list->chunk((int) ceil($list->count() / 2)) : collect([$list]);
                @endphp
                <div class="p-section">
                    <div class="p-section-head">
                        <p class="p-section-title flex items-center gap-2">
                            <span class="w-7 h-7 rounded-lg grid place-items-center bg-brand/10 text-brand"><x-portal.icon :name="\App\Portal\Humanize::GROUPS[$group] ?? 'info'" class="w-4 h-4"/></span>{{ $title($list, $group) }}
                        </p>
                    </div>
                    <dl class="{{ $twoCol ? 'grid md:grid-cols-2 md:divide-x divide-line' : '' }}">
                        @foreach($chunks as $chunk)
                            <div class="divide-y divide-line">
                                @foreach($chunk as $f)
                                    @if(in_array($f['type'], ['longtext', 'images'], true))
                                        <div class="px-5 py-3"><dt class="text-muted text-[13px] mb-1">{{ $f['label'] }}</dt><dd class="min-w-0 break-words">{!! $f['html'] !!}</dd></div>
                                    @else
                                        <div class="grid grid-cols-[minmax(110px,40%)_1fr] gap-3 px-5 py-2.5 items-center"><dt class="text-muted">{{ $f['label'] }}</dt><dd class="min-w-0 break-words">{!! $f['html'] !!}</dd></div>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    @endforeach
@elseif(empty($hasSections))
    <div class="p-section"><p class="px-5 py-10 text-center text-muted">Chưa có thông tin để hiển thị — xem tab "Kỹ thuật" để thấy dữ liệu gốc.</p></div>
@endif
