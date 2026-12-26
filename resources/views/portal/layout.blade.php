@php
    $portal = $portal ?? request()->segment(1);
    $u = auth()->user();
    $menu = \App\Portal\Menu::for($portal);
    $current = url()->full();
    // mục menu đang chọn: cùng đường dẫn và URL hiện tại chứa đủ tham số của mục (giữ sáng khi đang sort / lọc / phân trang)
    // khớp theo tiền tố chỉ tính mục có đường dẫn dài nhất (vd /seller/marketing không sáng khi đang ở /seller/marketing/content-hub)
    $here = rtrim(url()->current(), '/');
    // cả menu chỉ sáng ĐÚNG 1 mục — điểm: khớp đúng đường dẫn + đủ tham số (1000 + số tham số khớp; vd "SP chờ duyệt" thắng "Tất cả SP")
    // > khớp tiền tố (độ dài đường dẫn, chỉ mục không tham số; vd /seller/marketing chỉ sáng khi không có mục nào khớp đúng /seller/marketing/content-hub)
    $score = function ($href) use ($here, $portal) {
        $path = rtrim(strtok($href, '?'), '/');
        parse_str((string) parse_url($href, PHP_URL_QUERY), $want);
        if ($here === $path) return collect($want)->every(fn ($v, $k) => (string) request()->query($k) === (string) $v) ? 1000 + count($want) : -1;

        return ! $want && $path !== url($portal) && str_starts_with($here, $path.'/') ? strlen($path) : -1;
    };
    $activeHref = collect($menu)->flatMap(fn ($i) => is_array($i[2]) ? collect($i[2])->flatMap(fn ($c) => $c['tabs'] ?? [$c])->pluck(1) : [$i[2]])
        ->map(fn ($h) => [$h, $score($h)])->filter(fn ($x) => $x[1] >= 0)->sortByDesc(fn ($x) => $x[1])->first()[0] ?? null;
    $isActive = fn ($href) => $activeHref !== null && $href === $activeHref;
    // mục gom (có 'tabs') sáng khi đang ở bất kỳ tab nào của nó; $tabGroup = mục gom đang mở → vẽ thanh tab đầu trang
    $childActive = fn ($c) => isset($c['tabs']) ? \App\Portal\Menu::activeTab($c) !== null : $isActive($c[1]);
    $tabGroup = collect($menu)->filter(fn ($i) => is_array($i[2]))->flatMap(fn ($i) => $i[2])->first(fn ($c) => isset($c['tabs']) && empty($c['notabs']) && \App\Portal\Menu::activeTab($c) !== null);
    $unread = $u->unreadNotifications()->count();
    // khu vực đang mở (nhóm chứa mục đang chọn) → màu --mod + icon cho dải tiêu đề; view có thể ép bằng $module
    $activeItem = collect($menu)->first(fn ($i) => is_array($i[2]) ? collect($i[2])->contains($childActive) : $isActive($i[2]));
    $modColor = isset($module) ? (\App\Portal\Menu::MODULE_COLORS[$module] ?? $module) : ($activeItem ? \App\Portal\Menu::color($activeItem[0], $portal) : \App\Portal\Menu::color('Trang chủ', $portal));
    $modIcon = $activeItem[1] ?? 'home';
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Trang chủ' }} · {{ \App\Portal\Menu::roleLabel($portal) }} · {{ config('opg.site.name') }}</title>
    {{-- giao diện tối: đặt trước khi tải CSS để không nháy trắng --}}
    <script>try { if (localStorage.getItem('opg-theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}</script>
@vite(['resources/css/portal.css', 'resources/js/portal.js'])
    {{-- thanh tìm kiếm kiểu Odoo — file tĩnh, nạp trước Alpine --}}
    <link rel="stylesheet" href="{{ asset('css/search-bar.css') }}?v={{ @filemtime(public_path('css/search-bar.css')) }}">
    <script src="{{ asset('js/search-bar.js') }}?v={{ @filemtime(public_path('js/search-bar.js')) }}"></script>
    {{-- tiện ích UX dùng chung — thanh tiến trình, tiêu đề bảng dính, sao chép mã, giữ bộ lọc khi quay lại, phím tắt (?), tải trước khi rê --}}
    <link rel="stylesheet" href="{{ asset('css/portal-ux.css') }}?v={{ @filemtime(public_path('css/portal-ux.css')) }}">
    @include('partials.brand-head')
</head>
<body x-data="{ collapsed: localStorage.getItem('sb') === '1', mobile: false, cmd: false, sbw: Math.min(480, Math.max(200, parseInt(localStorage.getItem('sbw')) || 248)),
    startSb(e) { const x0 = e.clientX, w0 = this.sbw; document.body.classList.add('is-sb-resizing');
        const mv = (ev) => { this.sbw = Math.min(480, Math.max(200, w0 + ev.clientX - x0)); };
        const up = () => { document.removeEventListener('mousemove', mv); document.removeEventListener('mouseup', up); document.body.classList.remove('is-sb-resizing'); localStorage.setItem('sbw', this.sbw); };
        document.addEventListener('mousemove', mv); document.addEventListener('mouseup', up); } }"
      :style="{ '--sbw': (collapsed ? 64 : sbw) + 'px' }" @keydown.window.prevent.meta.k="cmd = true" @keydown.window.prevent.ctrl.k="cmd = true" class="min-h-screen" style="--mod: {{ $modColor }}">
@php
    $cmdIcons = collect($menu)->pluck(1)->unique()->mapWithKeys(fn ($n) => [$n => \Illuminate\Support\Facades\Blade::render('<x-portal.icon :name="$n" class="w-4 h-4"/>', ['n' => $n])]);
    $cmdItems = collect($menu)->flatMap(fn ($i) => is_array($i[2]) ? collect($i[2])->flatMap(fn ($c) => $c['tabs'] ?? [$c])->map(fn ($c) => ['label' => $c[0], 'group' => $i[0], 'href' => $c[1], 'icon' => $cmdIcons[$i[1]] ?? '']) : [['label' => $i[0], 'group' => 'Chung', 'href' => $i[2], 'icon' => $cmdIcons[$i[1]] ?? '']])->unique('href')->values();
    $userName = $u->name;
    // ⌘K "Hành động nhanh": chỉ hiện lệnh có route và (admin) có quyền màn tương ứng
    $ico = fn ($n) => \Illuminate\Support\Facades\Blade::render('<x-portal.icon :name="$n" class="w-4 h-4"/>', ['n' => $n]);
    $canRes = fn ($k) => $u->can(\App\Auth\Permissions::forResource($k));
    $cmdActions = collect([
        $canRes('products') ? ['Thêm sản phẩm', route('portal.crud.create', ['admin', 'products']), 'plus'] : null,
        $u->can('kol.manage') ? ['Tìm KOC', route('admin.kolb.find'), 'search'] : null,
    ])->filter()->map(fn ($a) => ['label' => $a[0], 'group' => 'Lệnh', 'href' => $a[1], 'icon' => $ico($a[2])])
        ->push(['label' => 'Đổi giao diện sáng / tối', 'group' => 'Giao diện', 'href' => '#theme', 'js' => 'theme', 'icon' => $ico('bolt')])->values();
    // phím tắt "g rồi chữ" (public/js/portal-ux.js) — chỉ màn có trong menu của người này (đã lọc quyền), lấy href đúng như menu
    $menuHrefs = collect($cmdItems)->pluck('href');
    $navTo = fn (array $paths) => $menuHrefs->first(fn ($h) => in_array(route_path($h), $paths, true) && ! parse_url($h, PHP_URL_QUERY))
        ?? $menuHrefs->first(fn ($h) => in_array(route_path($h), $paths, true));
    $uxShortcuts = collect([
        ['h', 'Trang chủ', url($portal)],
        ['k', 'Booking KOL', $navTo(["/$portal/kol-tiktok"])],
        ['m', 'Content Hub', $navTo(["/$portal/marketing/content-hub"])],
        ['n', 'Thông báo', route('portal.notifications', $portal)],
    ])->filter(fn ($s) => $s[2])->map(fn ($s) => ['key' => $s[0], 'label' => $s[1], 'href' => $s[2]])->values();
@endphp

{{-- Sidebar tối navy : mỗi nhóm một ô icon màu khu vực, số đếm vàng, mục đang chọn tô xanh hệ thống --}}
<div x-show="mobile" x-cloak @click="mobile = false" class="fixed inset-0 z-30 bg-black/40 lg:hidden"></div>
<aside :class="mobile ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
       class="p-side fixed inset-y-0 left-0 z-40 w-[248px] lg:w-[var(--sbw,248px)] flex flex-col transition-all duration-200">
    {{-- kéo mép phải để giãn thanh bên (200–480px, nhớ trong trình duyệt), nhấp đúp về mặc định --}}
    <div x-show="!collapsed" @mousedown.prevent="startSb($event)" @dblclick="sbw = 248; localStorage.setItem('sbw', 248)" title="Kéo để giãn thanh bên · nhấp đúp để về mặc định"
         class="p-sb-resize hidden lg:block absolute top-0 -right-1 z-50 h-full w-2 cursor-col-resize"></div>
    <a href="{{ url($portal) }}" class="flex items-center gap-2.5 h-14 px-3.5 shrink-0">
        <span class="p-side-logo">{{ config('opg.site.short_name') }}</span>
        <span x-show="!collapsed" class="min-w-0"><span class="block text-[14px] font-bold text-white truncate">{{ config('opg.site.name') }}</span><span class="block text-[11.5px] text-slate-400 truncate">{{ \App\Portal\Menu::roleLabel($portal) }}</span></span>
    </a>
    <div class="px-3 pb-1" x-show="!collapsed">
        <button @click="cmd = true" class="w-full flex items-center gap-2 h-9 px-3 rounded-lg bg-white/[.06] border border-white/[.08] text-slate-400 text-[13.5px] hover:bg-white/[.09] hover:text-white transition"><x-portal.icon name="search" class="w-3.5 h-3.5"/><span class="flex-1 text-left">Tìm nhanh…</span><span class="p-kbd !bg-white/10 !text-side-ink !shadow-none">⌘K</span></button>
    </div>
    <nav class="flex-1 overflow-y-auto px-2 py-3 space-y-0.5 [scrollbar-width:thin] [scrollbar-color:rgba(255,255,255,.14)_transparent]">
        @foreach($menu as $item)
            @php $gc = \App\Portal\Menu::color($item[0], $portal); @endphp
            @if(is_array($item[2]))
                @php $open = collect($item[2])->contains($childActive); @endphp
                <div x-data="{ open: {{ $open ? 'true' : 'false' }} }" style="--g: {{ $gc }}">
                    <button @click="collapsed ? (collapsed = false, open = true) : open = !open" class="p-side-item w-full {{ $open ? 'is-open' : '' }}" title="{{ $item[0] }}">
                        <span class="p-side-ic"><x-portal.icon :name="$item[1]" class="w-4 h-4"/></span><span x-show="!collapsed" class="flex-1 text-left truncate">{{ $item[0] }}</span>
                        @if(!empty($item[3]))<span x-show="!collapsed" class="p-count">{{ $item[3] }}</span>@endif
                        <x-portal.icon name="chevron-right" x-show="!collapsed" ::class="open && 'rotate-90'" class="w-3.5 h-3.5 shrink-0 text-slate-500 transition-transform duration-200"/>
                    </button>
                    <div class="grid transition-[grid-template-rows] duration-200 ease-out {{ $open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]' }}" :class="open && !collapsed ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                        <div class="overflow-hidden">
                            <div class="mt-0.5 mb-1.5 ml-[21px] pl-3 border-l border-white/[.09] space-y-px">
                                @foreach($item[2] as $child)
                                    <a href="{{ $child[1] }}" class="p-side-sub {{ $childActive($child) ? 'is-active' : '' }}"@isset($child['tabs']) title="{{ collect($child['tabs'])->pluck(0)->join(' · ') }}"@endisset>
                                        <x-portal.icon :name="\App\Portal\Menu::subIcon($child[0])" class="p-side-sub-ic w-3.5 h-3.5 shrink-0"/>
                                        <span class="truncate flex-1">{{ $child[0] }}</span>
                                        @if(isset($child[2]) && $child[2] !== null)<span class="{{ $child[2] ? 'p-count' : 'p-count-0' }}">{{ $child[2] }}</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <a href="{{ $item[2] }}" title="{{ $item[0] }}" style="--g: {{ $gc }}" class="p-side-item {{ $isActive($item[2]) ? 'is-active' : '' }}">
                    <span class="p-side-ic"><x-portal.icon :name="$item[1]" class="w-4 h-4"/></span><span x-show="!collapsed" class="flex-1 truncate">{{ $item[0] }}</span>
                    @if(!empty($item[3]))<span x-show="!collapsed" class="p-count">{{ $item[3] }}</span>@endif</a>
            @endif
        @endforeach
    </nav>
    <div class="p-2.5 relative" x-data="{ open: false }" @click.outside="open = false">
        <button @click="open = !open" class="w-full flex items-center gap-2.5 p-1.5 rounded-xl bg-white/[.05] ring-1 ring-inset ring-white/[.07] hover:bg-white/[.09] transition">
            <img src="{{ $u->avatar_url ?: config('opg.site.logo') }}" class="w-8 h-8 rounded-lg object-cover bg-white ring-2 ring-accent/80 shrink-0" alt="">
            <span x-show="!collapsed" class="flex-1 min-w-0 text-left"><span class="block text-[13.5px] font-semibold text-white truncate">{{ $u->name }}</span><span class="block text-[11px] text-slate-400 truncate">{{ $u->email }}</span></span>
            <x-portal.icon name="chevron-down" x-show="!collapsed" ::class="open && 'rotate-180'" class="w-3.5 h-3.5 text-slate-500 mr-1 transition-transform"/>
        </button>
        <div x-show="open" x-cloak x-transition.origin.bottom.duration.120ms class="p-menu bottom-14 left-2.5 w-56 text-ink">
            <a href="{{ route('portal.password', $portal) }}" class="p-menu-item"><x-portal.icon name="shield" class="w-4 h-4 text-muted"/>Đổi mật khẩu</a>
            <button type="button" x-data="{ dark: document.documentElement.dataset.theme === 'dark' }" @click="dark = window.pTheme.toggle()" class="p-menu-item">
                <x-portal.icon name="bolt" class="w-4 h-4 text-muted"/><span class="flex-1" x-text="dark ? 'Giao diện sáng' : 'Giao diện tối'">Giao diện tối</span>
                <span class="relative inline-block w-8 h-[18px] rounded-full transition-colors" :class="dark ? 'bg-brand' : 'bg-zinc-300'"><span class="absolute top-[2px] left-[2px] w-[14px] h-[14px] rounded-full bg-white shadow transition-transform" :class="dark && 'translate-x-[14px]'"></span></span></button>
            <button @click="collapsed = !collapsed; localStorage.setItem('sb', collapsed ? '1' : '0'); open = false" class="p-menu-item hidden lg:flex"><x-portal.icon name="menu" class="w-4 h-4 text-muted"/><span x-text="collapsed ? 'Mở rộng thanh bên' : 'Thu gọn thanh bên'"></span></button>
            <form method="POST" action="{{ route('portal.logout', $portal) }}">@csrf<button class="p-menu-item text-danger"><x-portal.icon name="logout" class="w-4 h-4"/>Đăng xuất</button></form>
        </div>
    </div>
</aside>

{{-- Topbar: breadcrumb + thông báo --}}
<div class="transition-all lg:pl-[var(--sbw,248px)]">
<header class="p-topbar sticky top-0 z-20 h-14 bg-white/95 backdrop-blur border-b border-line flex items-center gap-3 px-4">
    <button class="lg:hidden p-btn-ghost p-btn-sm" @click="mobile = true" aria-label="Mở menu"><x-portal.icon name="menu" class="w-4 h-4"/></button>
    <button class="hidden lg:inline-flex p-btn-ghost p-btn-sm" @click="collapsed = !collapsed; localStorage.setItem('sb', collapsed ? '1' : '0')" title="Thu / mở thanh bên" aria-label="Thu / mở thanh bên"><x-portal.icon name="menu" class="w-4 h-4"/></button>
    <nav class="min-w-0 flex items-center gap-1.5 text-[14px] text-muted">
        <a href="{{ url($portal) }}" class="p-crumb inline-flex items-center gap-1.5 hover:text-brand shrink-0"><x-portal.icon name="home" class="w-3.5 h-3.5"/>Trang chủ</a>
        @foreach(($breadcrumbs ?? []) as $label => $href)
            <x-portal.icon name="chevron-right" class="w-3 h-3 text-black/25 shrink-0"/>@if($href)<a href="{{ $href }}" class="p-crumb hover:text-brand truncate">{{ $label }}</a>@else<span class="text-ink font-medium truncate">{{ $label }}</span>@endif
        @endforeach
    </nav>
    <div class="ml-auto flex items-center gap-1">
        <button @click="cmd = true" class="md:hidden p-btn-ghost p-btn-sm" aria-label="Tìm nhanh"><x-portal.icon name="search" class="w-4 h-4"/></button>
        <button type="button" onclick="document.dispatchEvent(new KeyboardEvent('keydown', { key: '?' }))" class="hidden md:inline-flex p-btn-ghost p-btn-sm !px-2 font-semibold text-muted" title="Phím tắt (?)" aria-label="Phím tắt">?</button>
        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <button @click="open = !open" class="relative p-btn-ghost p-btn-sm" :class="open && 'bg-black/[.05]'" title="Thông báo" aria-label="Thông báo{{ $unread ? ' ('.$unread.' chưa đọc)' : '' }}"><x-portal.icon name="bell" class="w-4 h-4"/>
                @if($unread)<span class="p-count absolute -top-1 -right-1 min-w-[16px] !h-4 !px-1 !text-[10px] grid place-items-center ring-2 ring-white">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</button>
            <div x-show="open" x-cloak x-transition.origin.top.right.duration.120ms class="p-menu right-0 mt-2 w-[360px] max-w-[calc(100vw-24px)] !p-0 overflow-hidden !rounded-2xl">
                <div class="flex justify-between items-center gap-3 px-4 py-3 border-b border-line bg-gradient-to-r from-brand/[.07] to-transparent">
                    <span class="flex items-center gap-2"><b class="text-[14px]">Thông báo</b>@if($unread)<span class="p-count">{{ $unread }} mới</span>@endif</span>
                    @if($unread)<form method="POST" action="{{ route('portal.notifications.read', $portal) }}">@csrf<button class="inline-flex items-center gap-1 text-[12.5px] font-medium text-brand hover:text-brand-dark"><x-portal.icon name="check" class="w-3.5 h-3.5"/>Đánh dấu đã đọc</button></form>@endif</div>
                <div class="max-h-[420px] overflow-y-auto divide-y divide-line [scrollbar-width:thin]">
                    @forelse($u->notifications()->latest()->take(10)->get() as $n)
                        <a href="{{ route('portal.notifications.open', [$portal, $n->id]) }}" class="flex gap-3 px-4 py-3 hover:bg-head transition {{ $n->read_at ? '' : 'bg-brand/[.04]' }}">
                            <span class="grid place-items-center w-8 h-8 rounded-lg shrink-0 {{ $n->read_at ? 'bg-head text-muted' : 'bg-brand/10 text-brand' }}" title="{{ \App\Support\NoticeCategory::LABELS[$nk = \App\Support\NoticeCategory::of($n->data['url'] ?? null, $n->data['category'] ?? null)] }}"><x-portal.icon :name="\App\Support\NoticeCategory::ICONS[$nk]" class="w-4 h-4"/></span>
                            <span class="min-w-0 flex-1"><span class="flex items-start gap-2"><span class="flex-1 font-medium text-[13px] leading-5">{{ $n->data['title'] ?? '' }}</span>@unless($n->read_at)<span class="mt-1.5 w-2 h-2 rounded-full bg-brand shrink-0"></span>@endunless</span>
                                <span class="block text-[12.5px] text-muted mt-0.5 line-clamp-2">{{ $n->data['body'] ?? '' }}</span><span class="block text-[11.5px] text-muted mt-1">{{ $n->created_at->diffForHumans() }}</span></span></a>
                    @empty<div class="p-empty !py-10"><span class="p-empty-icon"><x-portal.icon name="bell" class="w-5 h-5"/></span><p class="font-medium">Chưa có thông báo</p><p class="text-[12.5px] text-muted">Thông báo mới sẽ hiện ở đây.</p></div>@endforelse
                </div>
                <a href="{{ route('portal.notifications', $portal) }}" class="block text-center text-[12.5px] font-medium text-brand hover:underline py-2.5 border-t border-line">Xem tất cả thông báo</a>
            </div>
        </div>
    </div>
</header>

<main class="p-main px-5 py-5 max-w-[1800px]">
    @hasSection('hero')
    @yield('hero')
    @else
    <div class="p-page-head mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <div class="min-w-0 flex items-center gap-3">
            <span class="p-page-ic"><x-portal.icon :name="$modIcon" class="w-5 h-5"/></span>
            <div class="min-w-0">
                <h1 class="text-[22px] leading-8 font-bold tracking-[-.015em] text-ink">{{ $title ?? '' }}@isset($titleCount)<span class="p-title-count" title="Tổng số dòng theo bộ lọc hiện tại" data-countup>{{ number_format($titleCount, 0, ',', '.') }}</span>@endisset</h1>
                @hasSection('subtitle')<p class="p-page-sub">@yield('subtitle')</p>@elseif(!empty($subtitle))<p class="p-page-sub truncate">{{ $subtitle }}</p>@endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">@yield('actions')</div>
    </div>
    @endif
    @if($errors->any() && empty($ownErrors))<div class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-red-800">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    @if($tabGroup)
        @php $tabOn = \App\Portal\Menu::activeTab($tabGroup); @endphp
        <nav class="flex items-center gap-1 mb-4 overflow-x-auto border-b border-line" aria-label="{{ $tabGroup[0] }}">
            @foreach($tabGroup['tabs'] as $i => $t)
                <a href="{{ $t[1] }}" class="p-tab {{ $i === $tabOn ? 'p-tab-active' : '' }}">{{ $t[0] }}@if(!empty($t[2]))<span class="p-count ml-1.5">{{ $t[2] }}</span>@endif</a>
            @endforeach
        </nav>
    @endif
    @yield('content')
</main>
</div>

{{-- ⌘K: tìm nhanh màn hình — 1 dòng / mục, icon theo nhóm, nhóm là huy hiệu bên phải, tô sáng chữ khớp, mục mở gần đây --}}
<div x-show="cmd" x-cloak x-transition.opacity.duration.120ms class="fixed inset-0 z-50 bg-zinc-900/40 backdrop-blur-[2px] flex items-start justify-center pt-[12vh] px-4" @keydown.escape.window="cmd = false"
     x-data="pCmd(@js($cmdItems), @js($cmdActions), @js($portal))" x-effect="cmd && open()">
    <div class="w-full max-w-[560px] bg-white rounded-2xl shadow-flyout ring-1 ring-black/5 overflow-hidden" @click.outside="cmd = false">
        <div class="flex items-center gap-3 px-4 h-14 border-b border-line"><x-portal.icon name="search" class="w-[18px] h-[18px] text-muted shrink-0"/>
            <input x-ref="cq" x-model="q" @input="i = 0" @keydown.down.prevent="nav(1)" @keydown.up.prevent="nav(-1)" @keydown.enter.prevent="go(list[i])" placeholder="Tìm màn hình… (gõ không dấu được)" class="flex-1 min-w-0 text-[15px] focus:outline-none">
            <span class="p-kbd shrink-0">Esc</span></div>
        <div x-ref="cl" class="max-h-[min(420px,60vh)] overflow-y-auto p-1.5 [scrollbar-width:thin]">
            <template x-for="(x, k) in list" :key="x.sec + x.href">
                <div>
                    <p x-show="k === 0 || list[k - 1].sec !== x.sec" class="px-2.5 pt-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wide text-black/40" x-text="x.sec"></p>
                    <a :href="x.href" :data-k="k" @click.prevent="go(x)" @mouseenter="i = k" :class="i === k ? 'bg-brand/[.07] text-brand-dark' : 'text-ink'" class="flex items-center gap-3 h-10 px-2.5 rounded-lg">
                        <span class="grid place-items-center w-7 h-7 shrink-0 rounded-md bg-white shadow-btn" :class="x.sec === 'Hành động nhanh' ? '!bg-accent !text-yellow-950 !shadow-none' : (i === k ? 'text-brand' : 'text-muted')" x-html="x.icon"></span>
                        <span class="flex-1 min-w-0 truncate text-[14px]" x-html="mark(x.label)" :title="x.label"></span>
                        <span class="shrink-0 max-w-[40%] truncate whitespace-nowrap px-2 h-5 leading-5 rounded-full bg-zinc-100 text-[11px] font-medium text-muted" x-text="x.group" :title="x.group"></span>
                    </a>
                </div>
            </template>
            <div x-show="! list.length" class="p-empty !py-10"><span class="p-empty-icon"><x-portal.icon name="search" class="w-5 h-5"/></span><p class="font-medium">Không thấy màn nào khớp “<span x-text="q"></span>”</p><p class="text-[13px] text-muted">Thử từ khoá ngắn hơn, gõ không dấu cũng được.</p></div>
        </div>
        <div class="flex gap-4 px-4 h-10 items-center border-t border-line text-[12px] text-muted bg-head"><span class="inline-flex items-center gap-1"><span class="p-kbd">↑</span><span class="p-kbd">↓</span> chọn</span><span class="inline-flex items-center gap-1"><span class="p-kbd">↵</span> mở</span><span class="hidden sm:inline-flex items-center gap-1"><span class="p-kbd">?</span> phím tắt</span><span class="ml-auto" x-text="q.trim() ? list.length + ' kết quả' : items.length + ' màn hình'"></span></div>
    </div>
</div>

{{-- Toast: thông báo sau thao tác (session status / error + sự kiện "toast": chuỗi hoặc { m, t: ok|error|warn|info }), màu theo loại --}}
<div x-data="{ items: [], push(m, t = 'ok') { if (m && typeof m === 'object') { t = m.t || m.type || t; m = m.m || m.message || ''; } const id = Date.now() + Math.random(); this.items.push({ id, m, t }); setTimeout(() => this.items = this.items.filter(x => x.id !== id), 4000) } }"
     x-init="@if(session('status')) push(@js(session('status'))); @endif @if(session('error')) push(@js(session('error')), 'error'); @endif"
     @toast.window="push($event.detail)" class="fixed bottom-4 right-4 z-[60] space-y-2 w-[340px] max-w-[calc(100vw-32px)]">
    <template x-for="x in items" :key="x.id">
        <div x-transition:enter="transition duration-200" x-transition:enter-start="opacity-0 translate-y-2" x-transition:leave="transition duration-150" x-transition:leave-end="opacity-0" class="p-toast" :class="'p-toast-' + x.t">
            <span class="p-toast-ic" x-text="{ ok: '✓', error: '!', warn: '!', info: 'i' }[x.t] || '✓'"></span>
            <span class="flex-1 pt-0.5" x-text="x.m"></span>
            <button type="button" @click="items = items.filter(y => y.id !== x.id)" class="text-black/30 hover:text-black/60 -mr-1"><x-portal.icon name="x" class="w-4 h-4"/></button>
        </div>
    </template>
</div>
<script>
/* Lọc theo cột: popover danh sách giá trị + số đếm, tìm, chọn nhiều → cf[cột][]=… */
window.colFilter = (url, col, initial) => ({
    open: false, term: '', items: [], sel: [...initial], initial, loading: false, pos: '',
    place(e, w) {
        const r = e.currentTarget.getBoundingClientRect();
        this.pos = `top:${r.bottom + 6}px;left:${Math.max(8, Math.min(r.left - 8, window.innerWidth - w - 8))}px`;
    },
    toggle(e) {
        if (this.open) { this.open = false; return; }
        this.place(e, 288);
        this.sel = [...this.initial]; this.load();
        setTimeout(() => { this.open = true; this.$nextTick(() => this.$refs.term?.focus()); }); // mở sau click hiện tại để click.outside không đóng ngay
    },
    async load() {
        this.loading = true;
        const u = new URL(url, location.origin);
        new URLSearchParams(location.search).forEach((v, k) => u.searchParams.append(k, v));
        u.searchParams.set('col', col); u.searchParams.set('term', this.term);
        try { this.items = await (await fetch(u, { headers: { Accept: 'application/json' } })).json(); } catch (e) { this.items = []; }
        this.loading = false;
    },
    toggleAll() {
        const vis = this.items.map(o => o.v);
        this.sel = vis.every(v => this.sel.includes(v)) ? this.sel.filter(v => !vis.includes(v)) : [...new Set([...this.sel, ...vis])];
    },
    apply() {
        const u = new URL(location.href);
        [...u.searchParams.keys()].filter(k => k.startsWith(`cf[${col}]`)).forEach(k => u.searchParams.delete(k));
        u.searchParams.delete('page');
        this.sel.forEach(v => u.searchParams.append(`cf[${col}][]`, v));
        location.href = u.toString();
    },
});
/* Lọc ngày theo cột: mốc nhanh + từ / đến ngày + xem theo từng ngày → cf[cột][]=from:…&cf[cột][]=to:… */
window.colDateFilter = (url, col, initial) => {
    const pick = (p) => (initial.find(v => v.startsWith(p + ':')) || '').slice(p.length + 1);
    const ymd = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    return Object.assign(window.colFilter(url, col, initial), {
        from: pick('from'), to: pick('to'), cur: null, days: false,
        presets: [['today', 'Hôm nay'], ['yesterday', 'Hôm qua'], ['7d', '7 ngày qua'], ['30d', '30 ngày qua'], ['month', 'Tháng này'], ['lastmonth', 'Tháng trước']],
        toggle(e) {
            if (this.open) { this.open = false; return; }
            this.place(e, 320);
            setTimeout(() => { this.open = true; });
        },
        preset(k) {
            const t = new Date(); const d = (n) => { const x = new Date(t); x.setDate(x.getDate() + n); return x; };
            const m = {
                today: [t, t], yesterday: [d(-1), d(-1)], '7d': [d(-6), t], '30d': [d(-29), t],
                month: [new Date(t.getFullYear(), t.getMonth(), 1), t],
                lastmonth: [new Date(t.getFullYear(), t.getMonth() - 1, 1), new Date(t.getFullYear(), t.getMonth(), 0)],
            }[k];
            this.from = ymd(m[0]); this.to = ymd(m[1]); this.cur = k;
        },
        applyDate() {
            this.sel = [this.from && 'from:' + this.from, this.to && 'to:' + this.to].filter(Boolean);
            this.apply();
        },
    });
};
/* Bảng: ẩn / hiện cột (cột phụ data-optional ẩn mặc định), kéo giãn cột, ô dài cắt "…" + tooltip; nhớ theo màn trong trình duyệt */
window.tableExportCols = (key) => {
    const st = window.__tableState?.[key];
    return st ? st.visibleKeys().map(k => '&cols[]=' + encodeURIComponent(k)).join('') : '';
};
window.tableTools = (key) => ({
    columns: [], state: { hidden: [], shown: [], widths: {} },
    init() {
        try { Object.assign(this.state, JSON.parse(localStorage.getItem('opg-table:' + key) || '{}')); } catch (e) {}
        this.table = this.$el.tagName === 'TABLE' ? this.$el : this.$el.querySelector('table');
        const ths = [...this.table.tHead.rows[0].cells];
        this.columns = ths.map((th, i) => ({ i, th, key: th.dataset.col, label: th.dataset.label || th.innerText.trim() || th.dataset.col, optional: th.hasAttribute('data-optional') }))
            .filter(c => c.key).map(c => ({ ...c, visible: c.optional ? this.state.shown.includes(c.key) : !this.state.hidden.includes(c.key) }));
        (window.__tableState ||= {})[key] = this;
        this.apply();
        ths.forEach((th, i) => th.querySelector('[data-resize]')?.addEventListener('mousedown', e => this.startResize(e, th)));
        ths.forEach(th => th.querySelector('[data-resize]')?.addEventListener('dblclick', e => { e.stopPropagation(); delete this.state.widths[th.dataset.col]; this.save(); this.apply(); }));
        this.table.addEventListener('mouseover', e => {
            const cell = e.target.closest('.p-cell');
            if (cell && !cell.title && cell.scrollWidth > cell.clientWidth) cell.title = cell.innerText.trim();
        });
    },
    visibleKeys() { return this.columns.filter(c => c.visible).map(c => c.key); },
    cellsOf(i) { return [...this.table.querySelectorAll(':scope > tbody > tr')].map(tr => tr.cells[i]).filter(Boolean); },
    apply() {
        this.columns.forEach(c => {
            const w = this.state.widths[c.key];
            c.th.classList.toggle('is-col-hidden', !c.visible);
            c.th.style.width = w ? w + 'px' : ''; c.th.style.minWidth = w ? w + 'px' : '';
            this.cellsOf(c.i).forEach(td => {
                if (td.colSpan > 1) return;
                td.classList.toggle('is-col-hidden', !c.visible);
                const cell = td.querySelector(':scope > .p-cell');
                if (cell) cell.style.setProperty('--cw', w ? (w - 24) + 'px' : '260px');
            });
        });
    },
    toggleCol(k, on) {
        const c = this.columns.find(x => x.key === k); if (!c) return;
        c.visible = on;
        const list = c.optional ? this.state.shown : this.state.hidden;
        const want = c.optional ? on : !on;
        const idx = list.indexOf(k);
        if (want && idx < 0) list.push(k); if (!want && idx >= 0) list.splice(idx, 1);
        this.save(); this.apply();
    },
    resetCols() { this.state = { hidden: [], shown: [], widths: {} }; this.columns.forEach(c => c.visible = !c.optional); this.save(); this.apply(); },
    save() { try { localStorage.setItem('opg-table:' + key, JSON.stringify(this.state)); } catch (e) {} },
    startResize(e, th) {
        e.preventDefault(); e.stopPropagation();
        const startX = e.clientX, startW = th.offsetWidth, handle = e.target;
        handle.classList.add('is-active'); document.body.classList.add('is-col-resizing');
        const move = ev => { this.state.widths[th.dataset.col] = Math.max(60, Math.round(startW + ev.clientX - startX)); this.apply(); };
        const up = () => { handle.classList.remove('is-active'); document.body.classList.remove('is-col-resizing'); document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up); this.save(); };
        document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
    },
});
</script>
@stack('scripts')
<script src="{{ asset('js/media-viewer.js') }}?v={{ @filemtime(public_path('js/media-viewer.js')) }}" defer></script>{{-- bộ xem media dùng chung (data-media="nhóm") --}}
<script src="{{ asset('js/table-auto.js') }}?v={{ @filemtime(public_path('js/table-auto.js')) }}" defer></script>
<script>window.pUx = { portal: @js($portal), shortcuts: @js($uxShortcuts) };</script>
<script src="{{ asset('js/portal-ux.js') }}?v={{ @filemtime(public_path('js/portal-ux.js')) }}" defer></script>
<script src="{{ asset('js/scroll-hint.js') }}?v={{ @filemtime(public_path('js/scroll-hint.js')) }}" defer></script>
<script src="{{ asset('js/popover-fix.js') }}?v={{ @filemtime(public_path('js/popover-fix.js')) }}" defer></script>{{-- menu xổ trong bảng / vùng cuộn không bị khung cắt --}}{{-- dải gradient nhấp nháy khi bảng / vùng còn cuộn ngang được --}}{{-- sắp xếp / lọc / giãn cột cho mọi bảng chưa có tableTools --}}
</body>
</html>
