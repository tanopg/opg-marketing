{{-- Ô KOC gọn: ảnh + tên + @username, bấm mở trang KOC. Biến: $c (KolCreator|null), $fallback (mảng nickname/username/avatarUrl khi chưa có KOC) --}}
@php $fb = $fallback ?? []; $nm = $c ? $c->name() : ($fb['nickname'] ?? (isset($fb['username']) ? '@'.$fb['username'] : '—')); $un = $c?->username ?? ($fb['username'] ?? null); $av = $c?->avatar_url ?? ($fb['avatarUrl'] ?? null); @endphp
<span class="inline-flex items-center gap-2 min-w-0">
    @include('portal.partials.avatar', ['src' => $av, 'name' => $nm, 'size' => $size ?? 28])
    <span class="min-w-0 leading-tight">
        @if($c)<a href="{{ route($pr.'.kolb.creator', $c) }}" class="font-medium hover:text-brand truncate block">{{ $nm }}</a>@else<span class="font-medium truncate block">{{ $nm }}</span>@endif
        @if($un)<span class="text-xs text-muted truncate block">{{ '@'.$un }}</span>@endif
    </span>
</span>
