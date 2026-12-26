{{--
    Thanh tìm kiếm kiểu Odoo . Đặt ở đầu thẻ danh sách (trong .p-card / .p-section chứa bảng).
    Biến: $t (Resource / ListTable có ColumnTools — cấu hình tự suy từ cột) hoặc $bar (mảng từ \App\Portal\SearchBar::simple(...)).
    JS: public/js/search-bar.js · CSS: public/css/search-bar.css (nạp ở portal.layout).
--}}
@php
    $sbc = $bar ?? $t->searchBar();
    $hasFields = ! empty($sbc['fields']);
    $nFilters = collect($sbc['chips'])->whereIn('kind', ['cf', 'fl', 'param', 'adv'])->count();
    $ic = [
        'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
        'filter' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z" stroke-linejoin="round"/></svg>',
        'group' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="5" rx="1.5"/><path d="M7 13h14M7 17h14M3 13h.01M3 17h.01"/></svg>',
        'star' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg>',
        'sliders' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>',
        'caret' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>',
    ];
@endphp
<div class="sb" x-data="searchBar(@js($sbc))" data-sb="{{ $sbc['key'] }}" @keydown.escape="open = false; panel = false" @click.outside="open = false; panel = false">
    <div class="sb-row">
        <div class="sb-bar" :class="focus && 'is-focus'" @click="$refs.input.focus()">
            <span class="sb-ic">{!! $ic['search'] !!}</span>
            <template x-for="(c, i) in cfg.chips" :key="i">
                <span class="sb-chip" :class="'sb-chip-' + c.kind" @click.stop="c.kind === 'adv' && openBuilder(c.edit)" :title="c.label + ': ' + c.value + (c.kind === 'adv' ? ' — bấm để sửa' : '')">
                    <span class="sb-chip-k"><span x-html="{{ \Illuminate\Support\Js::from($ic) }}[c.icon] || ''" style="display:inline-flex"></span><span x-text="c.label"></span></span>
                    <span class="sb-chip-v" x-text="c.value"></span>
                    <a :href="c.remove" class="sb-chip-x" title="Bỏ" @click.stop>×</a>
                </span>
            </template>
            <input x-ref="input" class="sb-input" x-model="text" autocomplete="off" :placeholder="cfg.chips.length ? '' : (cfg.placeholder || 'Tìm kiếm…')"
                @input="open = true; idx = 0" @focus="focus = true; panel = false" @blur="focus = false"
                @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="choose()" @keydown.backspace="backspace($event)">
        </div>
            <button type="button" class="sb-btn" :class="panel && 'is-on'" @click="panel = !panel; open = false" title="Bộ lọc · Nhóm theo · Yêu thích">
                {!! $ic['filter'] !!}<span class="sb-btn-t">Bộ lọc</span>@if($nFilters)<span class="sb-count">{{ $nFilters }}</span>@endif{!! $ic['caret'] !!}
            </button>
        @if($hasFields)
            <button type="button" class="sb-btn" @click="openBuilder()" title="Bộ lọc tuỳ chỉnh: nhiều điều kiện, VÀ / HOẶC">{!! $ic['sliders'] !!}<span class="sb-btn-t">Lọc tuỳ chỉnh</span></button>
        @endif
        @if($sbc['chips'])<a href="{{ $sbc['clearUrl'] }}" class="sb-clear" title="Bỏ mọi điều kiện tìm / lọc">Xoá hết</a>@endif
    </div>

    {{-- Gợi ý khi gõ --}}
    <div class="sb-pop sb-drop" x-show="open && text.trim() && sugg.length" x-cloak>
        <template x-for="(s, i) in sugg" :key="i">
            <button type="button" class="sb-sug" :class="[i === idx && 'is-active', s.sub && 'sb-sug-sub']" @mouseenter="idx = i" @mousedown.prevent="choose(i)">
                <template x-if="!s.sub"><span style="display:contents">{!! $ic['search'] !!}<span>Tìm <b x-text="s.label"></b> cho: <i x-text="s.t ?? s.val"></i></span></span></template>
                <template x-if="s.sub"><span x-text="'↳ ' + s.label"></span></template>
            </button>
        </template>
        <div class="sb-hint"><span class="sb-kbd">↑</span> <span class="sb-kbd">↓</span> chọn · <span class="sb-kbd">Enter</span> thêm điều kiện · <span class="sb-kbd">⌫</span> ở ô trống bỏ điều kiện cuối · <span class="sb-kbd">Esc</span> đóng</div>
    </div>

    {{-- Bảng Bộ lọc / Nhóm theo / Yêu thích --}}
    <div class="sb-pop sb-panel" x-show="panel" x-cloak x-transition.opacity.duration.100ms>
        <div class="sb-col">
            <div class="sb-col-h"><span class="i-f">{!! $ic['filter'] !!}</span>Bộ lọc</div>
            <template x-for="(g, gi) in cfg.filters" :key="gi">
                <div>
                    <div class="sb-sep" x-show="gi > 0"></div>
                    <div class="sb-glabel" x-text="g.label"></div>
                    <template x-if="!g.date">
                        <div><template x-for="it in g.items" :key="it.kind + it.key + (it.v ?? '')">
                            <button type="button" class="sb-item" :class="it.active && 'is-on'" @click="pick(it)"><span class="sb-tick" x-text="it.active ? '✓' : ''"></span><span x-text="it.label"></span></button>
                        </template></div>
                    </template>
                    <template x-if="g.date">
                        <div>
                            <div class="sb-presets"><template x-for="[pk, pl] in Object.entries(g.presets)" :key="pk">
                                <button type="button" class="sb-pre" :class="g.preset === pk && 'is-on'" @click="datePreset(g, pk)" x-text="pl"></button>
                            </template></div>
                            <div class="sb-range">
                                <input type="date" class="p-input" x-model="dates[gi].from" title="Từ ngày">
                                <input type="date" class="p-input" x-model="dates[gi].to" title="Đến ngày">
                                <button type="button" class="sb-mini" @click="dateRange(g, gi)">Lọc</button>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
            <p class="sb-empty" x-show="!cfg.filters.length">Màn này chưa có bộ lọc khai sẵn.</p>
            @if($hasFields)
                <div class="sb-sep"></div>
                <button type="button" class="sb-link" @click="openBuilder()">{!! str_replace('<svg', '<svg width="14" height="14"', $ic['sliders']) !!}Thêm bộ lọc tuỳ chỉnh…</button>
            @endif
        </div>
        <div class="sb-col">
            <div class="sb-col-h"><span class="i-g">{!! $ic['group'] !!}</span>Nhóm theo</div>
            <template x-for="g in cfg.groupBys.filter(x => !x.optional)" :key="g.key">
                <button type="button" class="sb-item" :class="cfg.gb === g.key && 'is-on'" @click="groupBy(g.key)"><span class="sb-tick" x-text="cfg.gb === g.key ? '✓' : ''"></span><span x-text="g.label"></span></button>
            </template>
            <template x-if="cfg.groupBys.some(x => x.optional)">
                <div style="padding:4px 6px"><select class="p-input" style="height:32px;font-size:13px" x-model="moreGroup" @change="groupBy(moreGroup)">
                    <option value="">Nhóm theo trường khác…</option>
                    <template x-for="g in cfg.groupBys.filter(x => x.optional)" :key="g.key"><option :value="g.key" x-text="g.label"></option></template>
                </select></div>
            </template>
            <p class="sb-empty" x-show="!cfg.groupBys.length">Màn này chưa nhóm được.</p>
            <template x-if="cfg.gb">
                <div><div class="sb-sep"></div>
                    <button type="button" class="sb-item" @click="expandAll(true)"><span class="sb-tick">▾</span><span>Mở mọi nhóm</span></button>
                    <button type="button" class="sb-item" @click="expandAll(false)"><span class="sb-tick">▸</span><span>Thu gọn mọi nhóm</span></button>
                    <button type="button" class="sb-item" @click="groupBy(null)"><span class="sb-tick">✕</span><span>Bỏ nhóm</span></button>
                </div>
            </template>
        </div>
        <div class="sb-col">
            <div class="sb-col-h"><span class="i-s">{!! $ic['star'] !!}</span>Yêu thích</div>
            <template x-for="f in favorites" :key="f.id">
                <div class="sb-fav">
                    <button type="button" class="sb-item" :class="isCurrentFav(f) && 'is-on'" @click="loadFav(f)" :title="f.query"><span class="sb-tick" x-text="isCurrentFav(f) ? '✓' : (f.is_default ? '★' : '')"></span><span x-text="f.name"></span></button>
                    <span class="sb-tag" x-show="f.is_shared">chung</span>
                    <span class="sb-tag" x-show="f.is_default">mặc định</span>
                    <button type="button" class="sb-fav-x" x-show="f.mine || cfg.canShare" @click="delFav(f)" title="Xoá">✕</button>
                </div>
            </template>
            <p class="sb-empty" x-show="!favorites.length">Chưa lưu tìm kiếm nào.</p>
            <div class="sb-sep"></div>
            <button type="button" class="sb-link" @click="fav.open = !fav.open; $nextTick(() => $refs.favName?.focus())">{!! str_replace('<svg', '<svg width="14" height="14"', $ic['star']) !!}Lưu tìm kiếm hiện tại</button>
            <div class="sb-form" x-show="fav.open" x-cloak>
                <input x-ref="favName" class="p-input" style="height:32px;font-size:13px" x-model="fav.name" placeholder="Tên, vd: Đơn chờ xử lý tháng này" maxlength="120" @keydown.enter.prevent="saveFav()">
                <label><input type="checkbox" class="accent-[#2563EB]" x-model="fav.is_default"> Mặc định khi mở màn</label>
                <template x-if="cfg.canShare"><label><input type="checkbox" class="accent-[#2563EB]" x-model="fav.is_shared"> Chia sẻ cho mọi người</label></template>
                <div style="display:flex;align-items:center;gap:8px"><button type="button" class="sb-mini" @click="saveFav()" :disabled="fav.saving">Lưu</button><span class="sb-preview" x-text="fav.err"></span></div>
            </div>
        </div>
    </div>

    {{-- Hộp dựng bộ lọc tuỳ chỉnh --}}
    @if($hasFields)
    <template x-teleport="body">
        <div class="sb-modal-bg" x-show="b.open" x-cloak @keydown.escape.window="b.open = false" @mousedown.self="b.open = false">
            <div class="sb-modal" role="dialog" aria-label="Bộ lọc tuỳ chỉnh">
                <div class="sb-modal-h"><span style="color:#db2777;display:inline-flex;width:18px">{!! $ic['sliders'] !!}</span><span x-text="b.edit !== null ? 'Sửa bộ lọc tuỳ chỉnh' : 'Thêm bộ lọc tuỳ chỉnh'"></span>
                    <button type="button" class="sb-rule-x" style="margin-left:auto" @click="b.open = false">✕</button></div>
                <template x-if="b.tree">
                    <div class="sb-modal-b">
                        <div class="sb-match">Khớp
                            <select class="p-input" style="width:auto" x-model="b.tree.op"><option value="and">tất cả</option><option value="or">bất kỳ</option></select>
                            điều kiện sau:</div>
                        <template x-for="r in b.tree.rules" :key="r._id">
                            <div>
                                <template x-if="!r.rules">@include('portal.partials.search-bar.rule', ['r' => 'r', 'list' => 'b.tree.rules'])</template>
                                <template x-if="r.rules">
                                    <div class="sb-group">
                                        <div class="sb-match">Nhóm: khớp
                                            <select class="p-input" style="width:auto" x-model="r.op"><option value="and">tất cả</option><option value="or">bất kỳ</option></select>
                                            điều kiện
                                            <button type="button" class="sb-rule-x" style="margin-left:auto;width:30px" title="Bỏ nhóm" @click="b.tree.rules.splice(b.tree.rules.indexOf(r), 1)">✕</button></div>
                                        <template x-for="r2 in r.rules" :key="r2._id">@include('portal.partials.search-bar.rule', ['r' => 'r2', 'list' => 'r.rules'])</template>
                                        <div><button type="button" class="sb-link" @click="r.rules.push(newRule())">+ Thêm điều kiện vào nhóm</button></div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div style="display:flex;flex-wrap:wrap;gap:4px">
                            <button type="button" class="sb-link" @click="b.tree.rules.push(newRule())">+ Thêm điều kiện</button>
                            <button type="button" class="sb-link" @click="b.tree.rules.push(newGroup())">+ Thêm nhóm điều kiện (VÀ / HOẶC)</button>
                        </div>
                        <p class="sb-preview">Trường có dấu "·" là cột phụ (ẩn trên bảng). Điều kiện chưa nhập giá trị sẽ bị bỏ qua.</p>
                    </div>
                </template>
                <div class="sb-modal-f">
                    <button type="button" class="p-btn-primary" @click="applyBuilder()">Áp dụng</button>
                    <button type="button" class="p-btn-default" @click="b.open = false">Huỷ</button>
                </div>
            </div>
        </div>
    </template>
    @endif
</div>
@if(is_array($sbc['groups']))
    <div class="sb-gbar">Đang nhóm: <b>{{ collect($sbc['groups'])->count() }}</b> nhóm · {{ number_format(collect($sbc['groups'])->sum('n'), 0, ',', '.') }} dòng — bấm 1 nhóm để xem các dòng (tải tối đa 80 dòng / nhóm).</div>
@endif
