{{-- Ảnh đại diện: $src (ảnh) hoặc chữ cái đầu của $name trên nền màu cố định theo tên; $size (px, mặc định 32), $square (ảnh SP / logo bo góc vuông) --}}
@php
    $sz = $size ?? 32;
    $nm = trim((string) ($name ?? ''));
    $nmIni = ltrim($nm, '@#. ') ?: $nm; // "@username" → chữ cái đầu của username, không phải "@" 
    $words = preg_split('/[\s._]+/u', $nmIni, -1, PREG_SPLIT_NO_EMPTY);
    $ini = $words ? mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : '')) : '?';
    $pal = ['#1070B6', '#7c3aed', '#db2777', '#0d9488', '#ea580c', '#16a34a', '#ca8a04', '#0891b2', '#e11d48', '#475569'];
    $bg = $pal[crc32($nm) % count($pal)];
    $rad = ! empty($square) ? 'rounded-[9px]' : 'rounded-full';
@endphp
@php $initials = '<span class="p-avatar '.$rad.' grid place-items-center font-bold text-white select-none shrink-0" style="width: '.$sz.'px; height: '.$sz.'px; font-size: '.round($sz * .38).'px; background: linear-gradient(135deg, '.$bg.', color-mix(in srgb, '.$bg.' 65%, white))">'.e($ini).'</span>'; @endphp
@if(! empty($src))
    {{-- ảnh hỏng / hết hạn (vd ảnh TikTok CDN) → tự chuyển sang chữ cái đầu --}}
    <img src="{{ $src }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="p-avatar {{ $rad }} object-cover shrink-0" style="width: {{ $sz }}px; height: {{ $sz }}px"
         onerror="this.outerHTML = this.dataset.fallback" data-fallback="{{ $initials }}">
@else
    {!! $initials !!}
@endif
