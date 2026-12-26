@extends('portal.layout', ['title' => $res->title, 'titleCount' => $rows->total(), 'breadcrumbs' => [$res->title => null], 'portal' => $portal])

@section('actions')
    @foreach((method_exists($res, 'headerActions') ? $res->headerActions() : []) as $k => $a)
        @if(!empty($a['prompt']))
            <div x-data="{ open: false }" class="inline">
                <button type="button" @click="open = true" class="{{ ($a[1] ?? '') === 'primary' ? 'p-btn-primary' : 'p-btn-default' }}">{{ $a[0] }}</button>
                <div x-show="open" x-cloak class="fixed inset-0 z-50 bg-black/40 grid place-items-center p-4 text-left">
                    <form method="POST" action="{{ route('portal.crud.bulk', [$portal, $res->key, $k]) }}" class="p-card p-5 w-full max-w-md space-y-3" @click.outside="open = false">@csrf
                        <p class="font-semibold">{{ $a[0] }}</p>
                        @foreach($a['prompt'] as $pf)
                            <label class="p-label">{{ $pf[1] }}</label>
                            @if(($pf[2] ?? 'text') === 'textarea')<textarea name="{{ $pf[0] }}" rows="3" class="p-input h-auto py-2">{{ old($pf[0]) }}</textarea>
                            @elseif(($pf[2] ?? 'text') === 'select')<select name="{{ $pf[0] }}" class="p-input">@foreach($pf['options'] ?? [] as $ov => $ol)<option value="{{ $ov }}" @selected((string) old($pf[0]) === (string) $ov)>{{ $ol }}</option>@endforeach</select>
                            @else<input name="{{ $pf[0] }}" value="{{ old($pf[0]) }}" class="p-input">@endif
                        @endforeach
                        <div class="flex justify-end gap-2"><button type="button" @click="open = false" class="p-btn-ghost">Huỷ</button><button class="p-btn-primary">Xác nhận</button></div>
                    </form>
                </div>
            </div>
        @else
            <form method="POST" action="{{ route('portal.crud.bulk', [$portal, $res->key, $k]) }}" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf<button class="p-btn-default">{{ $a[0] }}</button></form>
        @endif
    @endforeach
    @foreach((method_exists($res, 'headerLinks') ? $res->headerLinks() : []) as [$label, $href])<a href="{{ $href }}" class="p-btn-default">{{ $label }}</a>@endforeach
    @if($res->canExport)<a href="{{ route('portal.crud.export', [$portal, $res->key]) }}{{ request()->getQueryString() ? '?'.request()->getQueryString() : '' }}" class="p-btn-default">Xuất CSV</a>@endif
    @if($res->canCreate)<a href="{{ route('portal.crud.create', [$portal, $res->key]) }}" class="p-btn-primary"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm mới</a>@endif
@endsection

@section('content')
@php
    $filters = $res->filters();
    $search = collect($filters)->firstWhere('type', 'search');
    $others = collect($filters)->reject(fn ($f) => $search && $f['key'] === $search['key'])->values();
    $chips = $others->flatMap(function ($f) {
        if ($f['type'] === 'date_range') {
            $a = request($f['key'].'_from'); $b = request($f['key'].'_to');
            return $a || $b ? [[$f['label'], trim(($a ?: '…').' → '.($b ?: '…')), [$f['key'].'_from', $f['key'].'_to']]] : [];
        }
        $v = request($f['key']);
        if ($v === null || $v === '') return [];
        return [[$f['label'], $f['type'] === 'select' ? ($f['options'][$v] ?? $v) : $v, [$f['key']]]];
    });
    $colChips = $res->columnFilterChips(request());
    $bulk = $res->allBulkActions();
    $cols = $res->allColumns();
    $rowActions = $res->actions(); // dựng 1 lần cho cả trang (lệnh có ô chọn nạp từ DB — trước gọi 3 lần mỗi dòng)
    $mainBulk = collect($bulk)->reject(fn ($a, $k) => ! empty($a['group']) || $k === 'mass_update' || $k === 'delete');
    $groupBulk = collect($bulk)->filter(fn ($a) => ! empty($a['group']))->groupBy(fn ($a) => $a['group'], true);
    $mass = $bulk['mass_update'] ?? null;
    $bulkLinks = method_exists($res, 'bulkLinks') ? $res->bulkLinks() : []; // link mở tab mới với ids[] đã chọn (in phiếu, Excel)
    $btn = fn ($style) => ($style === 'danger' ? 'text-danger' : '');
    // mỗi trang ~2.000 ô (50 dòng × mọi cột, kể cả cột "thêm" đang ẩn) — gọi thẳng engine của portal.crud.cell thay vì
    // @include (mỗi lần dựng View + gom mọi biến + sự kiện); icon trong dòng dựng 1 lần / loại rồi dùng lại. HTML ra y hệt.
    $crudCellPath = $__env->getFinder()->find('portal.crud.cell');
    $crudCellEngine = $__env->getEngineFromPath($crudCellPath);
    $crudCell = fn ($row, $col) => $crudCellEngine->get($crudCellPath, ['__env' => $__env, 'res' => $res, 'row' => $row, 'col' => $col]);
    $crudIconHtml = [];
    $crudIcon = function ($name, $class) use (&$crudIconHtml) { return $crudIconHtml[$name.'|'.$class] ??= \Illuminate\Support\Facades\Blade::render('<x-portal.icon :name="$n" :class="$c"/>', ['n' => $name, 'c' => $class]); };
    // ảnh đại diện ở cột tên (người dùng: chữ cái đầu màu cố định; gian hàng / SP: logo / ảnh) — bỏ qua khi màn đã có cột ảnh riêng
    $avatarCol = collect($cols)->contains(fn ($c) => ($c[2] ?? '') === 'image' && empty($c['optional'])) ? null
        : (collect($cols)->first(fn ($c) => empty($c['optional']) && empty($c['map']) && in_array($c[0], ['name', 'title', 'full_name', 'store_name', 'partner_name', 'customer_name', 'user.name', 'store.name'], true))[0] ?? null);
    $avatarSquare = in_array($res->key, ['products', 'stores', 'brands', 'categories', 'erp-products', 'live-rooms'], true) || $avatarCol === 'store.name';
    $avatarSrc = function ($row) use ($avatarCol) {
        $m = $avatarCol && str_contains($avatarCol, '.') ? data_get($row, explode('.', $avatarCol)[0]) : $row;
        if (! $m instanceof \Illuminate\Database\Eloquent\Model) return null;
        foreach (['avatar_url', 'thumbnail', 'logo', 'logo_url', 'image'] as $k) {
            $x = $m->getAttributes()[$k] ?? null;
            if (is_string($x) && $x !== '') return $m->{$k};
        }
        return null;
    };
@endphp
@if($stats = $res->cachedStats())
    @php
        // ô đang sáng: tham số của link ô trùng tham số URL hiện tại
        $statActive = function ($href) {
            if (! $href) return false;
            parse_str((string) parse_url($href, PHP_URL_QUERY), $want);
            return $want && collect($want)->every(fn ($v, $k) => request()->query($k) == $v);
        };
    @endphp
    <div class="mb-4 grid gap-3 grid-cols-1 {{ [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-2 xl:grid-cols-4'][min(count($stats), 4)] }}">
        @foreach($stats as $st)
            @if(isset($st['label']))
                @include('portal.partials.stat', ['label' => $st['label'], 'value' => $st['value'], 'color' => $st['color'], 'icon' => $st['icon'], 'spark' => $st['spark'], 'delta' => $st['delta'], 'today' => $st['today'],
                    'href' => $st['href'], 'active' => $statActive($st['href']), 'sub' => $st['sub'] ? e($st['sub']) : null, 'invert' => $st['invert'], 'money' => $st['money']])
            @else
                @include('portal.partials.stat', ['label' => $st[0], 'value' => $st[1], 'accent' => $st[2] ?? null, 'sub' => isset($st[3]) ? e($st[3]) : null])
            @endif
        @endforeach
    </div>
@endif

<div class="p-section" x-data="{ sel: [], all: false, prompt: null, bprompt: null, ids: @js($rows->pluck('id')), total: {{ $rows->total() }}, massField: '', more: false }" @keydown.escape.window="if (!prompt && !bprompt) { sel = []; all = false }">
    {{-- Thanh công cụ: tab, tìm, bộ lọc, số dòng --}}
    <div class="px-4 py-3 flex flex-wrap items-center gap-2">
        @if($tabs = $res->tabs())
            <div class="flex items-center gap-1 overflow-x-auto mr-2 -my-1.5">
                <a href="{{ request()->fullUrlWithQuery(['tab' => null, 'page' => null]) }}" class="p-tab {{ request('tab') ? '' : 'p-tab-active' }}">Tất cả</a>
                @foreach($tabs as $k => [$label])<a href="{{ request()->fullUrlWithQuery(['tab' => $k, 'page' => null]) }}" class="p-tab {{ request('tab') === $k ? 'p-tab-active' : '' }}">{{ $label }}</a>@endforeach
            </div>
        @endif
        <p class="text-muted mr-2">{{ number_format($rows->total(), 0, ',', '.') }} {{ mb_strtolower($res->singular) }}</p>
    </div>
    {{-- thanh tìm kiếm kiểu Odoo thay ô tìm + menu Bộ lọc + dòng chip cũ (tham số cũ vẫn chạy, hiện thành chip) --}}
    @include('portal.partials.search-bar', ['t' => $res])

    <div class="overflow-x-auto" x-data="tableTools(@js($portal.'/'.$res->key))">
        <table class="p-table p-table-tools">
            <thead><tr>
                @if($bulk || $bulkLinks)<th class="w-10 !pr-0" data-fixed><input type="checkbox" class="accent-zinc-900" :checked="sel.length && sel.length === ids.length" @change="sel = $event.target.checked ? [...ids] : []; all = false"></th>@endif
                @php $facetUrl = route('portal.crud.facet', [$portal, $res->key]); @endphp
                @foreach($cols as $col)
                    @include('portal.partials.col-head', ['t' => $res, 'col' => $col, 'facetUrl' => $facetUrl])
                @endforeach
                <th class="text-right !pr-2" data-fixed>
                    <span class="inline-flex items-center gap-1">Thao tác
                        <span class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" @click="open = !open" class="w-7 h-7 grid place-items-center rounded-md hover:bg-black/5 text-muted" title="Chọn cột hiển thị"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg></button>
                            <div x-show="open" x-cloak class="p-menu right-0 mt-1 w-72 max-h-[70vh] overflow-y-auto !p-2 text-left font-normal normal-case">
                                <div class="flex items-center justify-between px-1 pb-2 mb-1 border-b border-line"><span class="font-semibold text-[13px]">Cột hiển thị</span><button type="button" @click="resetCols()" class="text-brand text-[12px] hover:underline">Mặc định</button></div>
                                <template x-for="c in columns" :key="c.key">
                                    <label class="flex items-center gap-2 px-1 h-7 rounded hover:bg-zinc-100 cursor-pointer text-[13px]"><input type="checkbox" class="accent-blue-600" :checked="c.visible" @change="toggleCol(c.key, $event.target.checked)"><span class="truncate" x-text="c.label"></span><span x-show="c.optional" class="ml-auto text-[11px] text-muted">thêm</span></label>
                                </template>
                            </div>
                        </span>
                    </span>
                </th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php $show = $res->canView ? route('portal.crud.show', [$portal, $res->key, $row->id]) : ($res->canEdit ? $res->editLink($row) : null); @endphp
                <tr class="{{ method_exists($res, 'rowClass') ? $res->rowClass($row) : '' }} {{ $show ? 'cursor-pointer' : '' }}" @if($show) @click="if (!$event.target.closest('a,button,input,form,select,label')) location.href = @js($show)" @endif :class="sel.includes({{ $row->id }}) && 'is-row-selected'">
                    @if($bulk || $bulkLinks)<td class="!pr-0" data-fixed><input type="checkbox" class="accent-zinc-900" value="{{ $row->id }}" x-model.number="sel" @change="all = false"></td>@endif
                    @foreach($cols as $col)
                        <td data-col="{{ $col[0] }}" class="{{ in_array($col[2] ?? '', ['money', 'percent', 'number']) ? 'text-right' : '' }}"><div class="p-cell">
                            @if($col[0] === $avatarCol)
                                <span class="inline-flex items-center gap-2.5 max-w-full align-middle">@include('portal.partials.avatar', ['name' => $res->display($row, $col), 'src' => $avatarSrc($row), 'size' => 30, 'square' => $avatarSquare])<span class="truncate font-medium">{!! $crudCell($row, $col) !!}</span></span>
                            @else
                                {!! $crudCell($row, $col) !!}
                            @endif
                        </div></td>
                    @endforeach
                    <td class="text-right whitespace-nowrap space-x-1" data-fixed>
                        @if($row->is_demo ?? false)<span class="p-tag-orange" title="Dữ liệu demo — ẩn được ở Thiết lập sàn › Dữ liệu demo; không tính vào tiền thật">DEMO</span>@endif
                        @if($res->canView)<a href="{{ $show }}" class="p-btn-default p-btn-sm">{!! $crudIcon('eye', 'w-4 h-4') !!}Xem</a>@endif
                        @if($res->canEdit)<a href="{{ $res->editLink($row) }}" class="p-btn-default p-btn-sm">{!! $crudIcon('edit', 'w-4 h-4') !!}Sửa</a>@endif
                        @php $more = collect($rowActions)->filter(fn ($a) => ! isset($a['visible']) || ($a['visible'])($row))->count() + ($res->canDelete ? 1 : 0) + ($res->rowLink($row) ? 1 : 0); @endphp
                        @if($more)
                        <div class="relative inline-block" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" @click="open = !open" class="p-btn-default p-btn-sm" title="Thao tác khác">Khác{!! $crudIcon('chevron-down', 'w-3.5 h-3.5') !!}</button>
                            <div x-show="open" x-cloak class="p-menu right-0 mt-1 text-left">
                                @if($link = $res->rowLink($row))<a href="{{ $link }}" target="_blank" class="p-menu-item">{!! $crudIcon('external', 'w-3.5 h-3.5') !!}Mở trang</a>@endif
                                @foreach($rowActions as $k => $a)
                                    @continue(isset($a['visible']) && ! ($a['visible'])($row))
                                    @if(!empty($a['prompt']))
                                        <button type="button" @click="prompt = '{{ $row->id }}:{{ $k }}'; open = false" class="p-menu-item {{ $btn($a[1] ?? '') }}">{{ $a[0] }}</button>
                                    @else
                                        <form method="POST" action="{{ route('portal.crud.action', [$portal, $res->key, $row->id, $k]) }}" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf<button class="p-menu-item {{ $btn($a[1] ?? '') }}">{{ $a[0] }}</button></form>
                                    @endif
                                @endforeach
                                @if($res->canDelete)<form method="POST" action="{{ route('portal.crud.destroy', [$portal, $res->key, $row->id]) }}" onsubmit="return confirm('Xoá bản ghi này?')">@csrf @method('DELETE')<button class="p-menu-item text-danger"><x-portal.icon name="trash" class="w-3.5 h-3.5"/>Xoá</button></form>@endif
                            </div>
                        </div>
                        @endif
                        @foreach($rowActions as $k => $a)
                            @continue(empty($a['prompt']) || (isset($a['visible']) && ! ($a['visible'])($row)))
                            <div x-show="prompt === '{{ $row->id }}:{{ $k }}'" x-cloak class="fixed inset-0 z-50 bg-black/30 grid place-items-center p-4 text-left whitespace-normal">
                                <form method="POST" action="{{ route('portal.crud.action', [$portal, $res->key, $row->id, $k]) }}" class="bg-white rounded-xl shadow-flyout p-5 w-full max-w-md space-y-3" @click.outside="prompt = null">@csrf
                                    <p class="text-[15px] font-semibold">{{ $a[0] }}</p>
                                    @foreach($a['prompt'] as $pf)
                                        @php $dv = is_callable($pf['default'] ?? null) ? $pf['default']($row) : ''; @endphp
                                        <div><label class="p-label">{{ $pf[1] }}</label>
                                        @if(($pf[2] ?? 'text') === 'textarea')<textarea name="{{ $pf[0] }}" rows="3" class="p-input">{{ $dv }}</textarea>
                                        @elseif(($pf[2] ?? 'text') === 'select')<select name="{{ $pf[0] }}" class="p-input">@foreach($pf['options'] ?? [] as $ov => $ol)<option value="{{ $ov }}" @selected((string) $dv === (string) $ov)>{{ $ol }}</option>@endforeach</select>
                                        @else<input name="{{ $pf[0] }}" value="{{ $dv }}" class="p-input">@endif</div>
                                    @endforeach
                                    <div class="flex justify-end gap-2 pt-1"><button type="button" @click="prompt = null" class="p-btn-default">Huỷ</button><button class="p-btn-primary">Xác nhận</button></div>
                                </form>
                            </div>
                        @endforeach
                    </td>
                </tr>
            @empty
                @if(request()->hasAny(['s', 'fl', 'adv', 'gx', 'cf']) || $chips->isNotEmpty() || ($search && request($search['key'])))
                    <tr class="p-empty-row"><td colspan="99" class="!p-0"><div class="p-empty">
                        <span class="p-empty-icon"><x-portal.icon name="search" class="w-5 h-5"/></span>
                        <p class="p-empty-title">Không có kết quả</p><p class="p-empty-hint">Không có {{ mb_strtolower($res->singular) }} nào khớp bộ lọc hiện tại. Thử bỏ bớt bộ lọc.</p>
                        <a href="{{ route('portal.crud.index', [$portal, $res->key]) }}" class="p-btn-default mt-2"><x-portal.icon name="x" class="w-4 h-4"/>Xoá bộ lọc</a>
                    </div></td></tr>
                @else
                    @include('portal.partials.empty', ['colspan' => 99, 'title' => 'Chưa có '.mb_strtolower($res->singular).' nào',
                        'hint' => $res->canCreate ? 'Bấm nút bên dưới để thêm '.e(mb_strtolower($res->singular)).' đầu tiên.' : 'Khi có dữ liệu mới, danh sách sẽ hiện ở đây.',
                        'href' => $res->canCreate ? route('portal.crud.create', [$portal, $res->key]) : null, 'cta' => 'Thêm '.mb_strtolower($res->singular)])
                @endif
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-2.5">
        @include('portal.partials.pagination', ['paginator' => $rows])
    </div>

    {{-- Thanh lệnh nổi cho các dòng đã chọn: chọn tất cả theo bộ lọc, sửa hàng loạt, xuất CSV, thao tác của dòng cho mọi dòng chọn, bật / tắt, xoá --}}
    @if($bulk || $bulkLinks)
        <div x-show="sel.length" x-cloak x-transition class="fixed bottom-6 left-1/2 -translate-x-1/2 z-40 flex items-center rounded-xl bg-navy text-white shadow-flyout text-[13px] divide-x divide-white/15 max-w-[calc(100vw-2rem)]">
            <span class="px-4 h-10 flex items-center gap-2 whitespace-nowrap"><b x-text="all ? total.toLocaleString('vi-VN') : sel.length"></b> đã chọn
                <button type="button" x-show="!all && sel.length === ids.length && total > ids.length" @click="all = true" class="underline underline-offset-2 text-blue-300 hover:text-white">Chọn tất cả {{ number_format($rows->total(), 0, ',', '.') }} kết quả</button>
                <button type="button" x-show="all" @click="all = false" class="underline underline-offset-2 text-blue-300 hover:text-white">Chỉ trang này</button></span>
            @if($mass)<button type="button" @click="bprompt = 'mass_update'" class="px-4 h-10 hover:bg-white/10 whitespace-nowrap">Sửa hàng loạt</button>@endif
            @if($res->canExport)<a :href="@js(route('portal.crud.export', [$portal, $res->key])) + '?' + (all ? location.search.slice(1) : sel.map(i => 'ids[]=' + i).join('&')) + window.tableExportCols(@js($portal.'/'.$res->key))" class="px-4 h-10 grid place-items-center hover:bg-white/10 whitespace-nowrap">Xuất CSV</a>@endif
            @foreach($bulkLinks as [$bl, $bhref])<a :href="@js($bhref) + (@js($bhref).includes('?') ? '&' : '?') + (all ? location.search.slice(1) : sel.map(i => 'ids[]=' + i).join('&'))" target="_blank" class="px-4 h-10 grid place-items-center hover:bg-white/10 whitespace-nowrap">{{ $bl }}</a>@endforeach
            @foreach($mainBulk as $k => $a)
                @if(!empty($a['prompt']))
                    <button type="button" @click="bprompt = '{{ $k }}'" class="px-4 h-10 hover:bg-white/10 whitespace-nowrap {{ ($a[1] ?? '') === 'danger' ? 'text-rose-300' : '' }}">{{ $a[0] }}</button>
                @else
                <form method="POST" action="{{ route('portal.crud.selected', [$portal, $res->key, $k]) }}" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf
                    <template x-if="all"><span><input type="hidden" name="all" value="1"><input type="hidden" name="query" :value="location.search.slice(1)"></span></template><template x-if="!all"><span><template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template></span></template>
                    <button class="px-4 h-10 hover:bg-white/10 whitespace-nowrap {{ ($a[1] ?? '') === 'danger' ? 'text-rose-300' : '' }}">{{ $a[0] }}</button></form>
                @endif
            @endforeach
            @if($groupBulk->isNotEmpty())
                <div class="relative" @click.outside="more = false">
                    <button type="button" @click="more = !more" class="px-4 h-10 hover:bg-white/10 whitespace-nowrap inline-flex items-center gap-1">Thao tác khác <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 15 6-6 6 6"/></svg></button>
                    <div x-show="more" x-cloak class="absolute bottom-full mb-2 left-0 min-w-64 max-h-[60vh] overflow-y-auto rounded-lg bg-white text-ink shadow-flyout p-1">
                        @foreach($groupBulk as $g => $items)
                            <p class="px-2.5 pt-2 pb-1 text-[11px] font-semibold uppercase text-muted">{{ $g }}</p>
                            @foreach($items as $k => $a)
                                @if(!empty($a['prompt']))
                                    <button type="button" @click="bprompt = @js($k); more = false" class="p-menu-item {{ ($a[1] ?? '') === 'danger' ? 'text-danger' : '' }}">{{ $a[0] }}…</button>
                                @else
                                    <form method="POST" action="{{ route('portal.crud.selected', [$portal, $res->key, $k]) }}" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf
                                        <template x-if="all"><span><input type="hidden" name="all" value="1"><input type="hidden" name="query" :value="location.search.slice(1)"></span></template><template x-if="!all"><span><template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template></span></template>
                                        <button class="p-menu-item {{ ($a[1] ?? '') === 'danger' ? 'text-danger' : '' }}">{{ $a[0] }}</button></form>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endif
            @if(isset($bulk['delete']))
                <form method="POST" action="{{ route('portal.crud.selected', [$portal, $res->key, 'delete']) }}" onsubmit="return confirm(@js($bulk['delete']['confirm'] ?? 'Xoá các bản ghi đã chọn?'))">@csrf
                    <template x-if="all"><span><input type="hidden" name="all" value="1"><input type="hidden" name="query" :value="location.search.slice(1)"></span></template><template x-if="!all"><span><template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template></span></template>
                    <button class="px-4 h-10 hover:bg-white/10 text-rose-300">Xoá</button></form>
            @endif
            <button type="button" @click="sel = []; all = false" class="px-3 h-10 hover:bg-white/10 rounded-r-xl" title="Bỏ chọn (Esc)">✕</button>
        </div>
        @if($mass)
            <div x-show="bprompt === 'mass_update'" x-cloak class="fixed inset-0 z-50 bg-black/30 grid place-items-center p-4 text-left">
                <form method="POST" action="{{ route('portal.crud.selected', [$portal, $res->key, 'mass_update']) }}" class="bg-white rounded-xl shadow-flyout p-5 w-full max-w-md space-y-3" @click.outside="bprompt = null">@csrf
                    <template x-if="all"><span><input type="hidden" name="all" value="1"><input type="hidden" name="query" :value="location.search.slice(1)"></span></template><template x-if="!all"><span><template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template></span></template>
                    <p class="text-[15px] font-semibold">Sửa hàng loạt <span class="text-muted font-normal">· <span x-text="all ? total.toLocaleString('vi-VN') : sel.length"></span> dòng</span></p>
                    <div><label class="p-label">Trường cần sửa</label>
                        <select name="mass_field" x-model="massField" class="p-input" required><option value="">— Chọn trường —</option>@foreach($mass['mass'] as $mf)<option value="{{ $mf['key'] }}">{{ $mf['label'] }}</option>@endforeach</select></div>
                    @foreach($mass['mass'] as $mf)
                        <template x-if="massField === @js($mf['key'])"><div><label class="p-label">Giá trị mới</label>
                            @if($mf['type'] === 'select' && $mf['options'])<select name="mass_value" class="p-input"><option value="">— Trống —</option>@foreach($mf['options'] as $ov => $ol)<option value="{{ $ov }}">{{ $ol }}</option>@endforeach</select>
                            @elseif($mf['type'] === 'toggle')<select name="mass_value" class="p-input"><option value="1">Có / Bật</option><option value="0">Không / Tắt</option></select>
                            @elseif($mf['type'] === 'textarea')<textarea name="mass_value" rows="3" class="p-input h-auto py-2"></textarea>
                            @else<input name="mass_value" type="{{ ['number' => 'number', 'date' => 'date', 'datetime' => 'datetime-local'][$mf['type']] ?? 'text' }}" class="p-input">@endif
                        </div></template>
                    @endforeach
                    <p class="text-[12px] text-muted">Áp cho mọi dòng đã chọn; dòng không hợp lệ sẽ báo lỗi, không lưu.</p>
                    <div class="flex justify-end gap-2 pt-1"><button type="button" @click="bprompt = null" class="p-btn-default">Huỷ</button><button class="p-btn-primary" :disabled="!massField">Cập nhật</button></div>
                </form>
            </div>
        @endif
        {{-- Hộp nhập cho lệnh hàng loạt có prompt (vd: chọn kế hoạch) --}}
        @foreach($bulk as $k => $a)
            @continue(empty($a['prompt']))
            <div x-show="bprompt === @js($k)" x-cloak class="fixed inset-0 z-50 bg-black/30 grid place-items-center p-4 text-left">
                <form method="POST" action="{{ route('portal.crud.selected', [$portal, $res->key, $k]) }}" class="bg-white rounded-xl shadow-flyout p-5 w-full max-w-md space-y-3" @click.outside="bprompt = null" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf
                    <template x-if="all"><span><input type="hidden" name="all" value="1"><input type="hidden" name="query" :value="location.search.slice(1)"></span></template><template x-if="!all"><span><template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template></span></template>
                    <p class="text-[15px] font-semibold">{{ $a[0] }} <span class="text-muted font-normal">· <span x-text="sel.length"></span> dòng</span></p>
                    @foreach($a['prompt'] as $pf)
                        <div><label class="p-label">{{ $pf[1] }}</label>
                        @if(($pf[2] ?? 'text') === 'textarea')<textarea name="{{ $pf[0] }}" rows="3" class="p-input h-auto py-2">{{ old($pf[0]) }}</textarea>
                        @elseif(($pf[2] ?? 'text') === 'select')<select name="{{ $pf[0] }}" class="p-input">@foreach($pf['options'] ?? [] as $ov => $ol)<option value="{{ $ov }}" @selected((string) old($pf[0]) === (string) $ov)>{{ $ol }}</option>@endforeach</select>
                        @else<input name="{{ $pf[0] }}" value="{{ old($pf[0]) }}" class="p-input">@endif</div>
                    @endforeach
                    <div class="flex justify-end gap-2 pt-1"><button type="button" @click="bprompt = null" class="p-btn-default">Huỷ</button><button class="p-btn-primary">Xác nhận</button></div>
                </form>
            </div>
        @endforeach
    @endif
</div>
@endsection
