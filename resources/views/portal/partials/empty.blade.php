{{-- Trạng thái trống: hình minh hoạ theo màu khu vực (--mod) + 1 dòng gợi ý + nút chính. Biến: $title, $hint? (HTML), $href?, $cta?, $compact?, $colspan? (bọc trong <tr><td>) --}}
@php $compact = $compact ?? false; @endphp
@isset($colspan)<tr class="p-empty-row"><td colspan="{{ $colspan }}" class="!p-0">@endisset
<div class="p-empty {{ $compact ? '!py-6' : '' }}">
    @if($compact)
        <span class="p-empty-icon !w-10 !h-10"><x-portal.icon name="box" class="w-5 h-5"/></span>
    @else
        <svg class="p-empty-art" viewBox="0 0 132 96" fill="none" aria-hidden="true">
            <ellipse cx="66" cy="88" rx="46" ry="5" fill="currentColor" opacity=".08"/>
            <path d="M28 38 66 22l38 16v34L66 88 28 72z" fill="currentColor" opacity=".10"/>
            <path d="M28 38 66 54l38-16M66 54v34" stroke="currentColor" stroke-width="2" stroke-linejoin="round" opacity=".5"/>
            <path d="M28 38 66 22l38 16v34L66 88 28 72z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
            <path d="M28 38 16 50l38 16 12-12M104 38l12 12-38 16-12-12" fill="white" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
            <circle cx="104" cy="14" r="4" fill="#F5B301"/>
            <path d="M24 10v8M20 14h8" stroke="#F5B301" stroke-width="2" stroke-linecap="round"/>
            <circle cx="117" cy="30" r="2.5" fill="currentColor" opacity=".35"/>
        </svg>
    @endif
    <p class="p-empty-title">{{ $title ?? 'Chưa có dữ liệu' }}</p>
    @if(!empty($hint))<p class="p-empty-hint">{!! $hint !!}</p>@endif
    @if(!empty($href) && !empty($cta))<a href="{{ $href }}" class="p-btn-primary mt-2"><x-portal.icon name="{{ $ctaIcon ?? 'plus' }}" class="w-4 h-4"/>{{ $cta }}</a>@endif
</div>
@isset($colspan)</td></tr>@endisset
