{{-- Tiêu đề cột có sắp xếp + phễu lọc giá trị (ColumnTools). Biến: $t (Resource / ListTable), $col, $facetUrl, $thClass? --}}
    @php
        $cp = $t::colParam($col[0]);
        $canSort = $t->isSortable($col);
        $canFilter = $t->isFilterable($col);
        $isSorted = request('sort') && $t::colParam((string) request('sort')) === $cp;
        $curDir = request('dir') === 'asc' ? 'asc' : 'desc';
        $nextUrl = $isSorted && $curDir === 'asc' ? request()->fullUrlWithQuery(['sort' => null, 'dir' => null, 'page' => null])
            : request()->fullUrlWithQuery(['sort' => $col[0], 'dir' => $isSorted ? 'asc' : 'desc', 'page' => null]);
        $active = (array) (request('cf')[$cp] ?? []);
    @endphp
    <th class="group/th relative {{ $thClass ?? (in_array($col[2] ?? '', ['money', 'percent', 'number']) ? 'text-right' : '') }}" data-col="{{ $col[0] }}" data-label="{{ $col[1] ?: (($col[2] ?? '') === 'image' ? 'Ảnh' : \App\Portal\Labels::for($col[0])) }}" @if(!empty($col['optional'])) data-optional @endif>
        <span class="inline-flex items-center gap-1">
            @if($canSort)
                <a href="{{ $nextUrl }}" class="inline-flex items-center gap-1 hover:text-ink {{ $isSorted ? 'text-ink' : '' }}" title="Sắp xếp">{{ $col[1] }}
                    <svg class="w-3 h-3 {{ $isSorted ? '' : 'opacity-50 group-hover/th:opacity-90' }}" viewBox="0 0 12 12" fill="currentColor"><path d="M6 1.5 9 5H3z" opacity="{{ $isSorted && $curDir === 'asc' ? 1 : .35 }}"/><path d="M6 10.5 3 7h6z" opacity="{{ $isSorted && $curDir === 'desc' ? 1 : .35 }}"/></svg></a>
            @else{{ $col[1] }}@endif
            @if(! empty($col['tip']))<span class="cursor-help opacity-60 font-normal normal-case" title="{{ $col['tip'] }}">ⓘ</span>@endif {{-- công thức / định nghĩa cột --}}
            @if($canFilter && $t->isDateColumn($col))
                <span x-data="colDateFilter(@js($facetUrl), @js($cp), @js(array_map('strval', $active)))" class="inline-block">
                    <button type="button" @click="toggle($event)" class="w-5 h-5 grid place-items-center rounded hover:bg-black/5 {{ $active ? 'text-brand bg-brand/10' : 'opacity-40 group-hover/th:opacity-80' }}" title="Lọc theo ngày">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="{{ $active ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z" stroke-linejoin="round"/></svg>
                    </button>
                    <template x-teleport="body">
                        <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false" :style="pos" class="fixed z-50 w-80 bg-white rounded-lg shadow-flyout border border-line p-3 text-[13px] font-normal text-left normal-case">
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="p in presets" :key="p[0]">
                                    <button type="button" @click="preset(p[0])" class="px-2.5 h-8 rounded-md border" :class="cur === p[0] ? 'border-brand bg-brand text-white' : 'border-line hover:border-brand'" x-text="p[1]"></button>
                                </template>
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-3">
                                <label class="block"><span class="text-muted">Từ ngày</span><input type="date" x-model="from" @input="cur = null" class="p-input h-8 mt-1 text-[13px]"></label>
                                <label class="block"><span class="text-muted">Đến ngày</span><input type="date" x-model="to" @input="cur = null" class="p-input h-8 mt-1 text-[13px]"></label>
                            </div>
                            <div x-show="days" x-cloak class="mt-2 max-h-56 overflow-y-auto -mx-1 border-t border-line pt-1">
                                <div x-show="loading && !items.length" class="space-y-2 px-1 py-1.5" aria-hidden="true">
                                    @foreach([60, 48, 66, 52] as $w)<div class="flex items-center gap-2"><span class="p-skel h-3" style="width: {{ $w }}%"></span><span class="p-skel h-3 w-6 ml-auto"></span></div>@endforeach
                                </div>
                                <template x-for="o in items" :key="o.v">
                                    <button type="button" @click="from = o.v; to = o.v; cur = null" class="w-full flex items-center gap-2 px-1 h-7 rounded hover:bg-[#F4F4F5]" :class="from === o.v && to === o.v && 'bg-brand/10 text-brand'"><span class="flex-1 text-left" x-text="o.label"></span><span class="text-muted tabular-nums" x-text="o.n.toLocaleString('vi-VN')"></span></button>
                                </template>
                                <p x-show="!loading && !items.length" class="px-1 py-2 text-muted">Không có dữ liệu</p>
                            </div>
                            <div class="flex items-center gap-2 mt-3 pt-2 border-t border-line">
                                <button type="button" @click="applyDate()" class="p-btn-primary p-btn-sm">Lọc</button>
                                <button type="button" @click="open = false" class="p-btn-default p-btn-sm">Huỷ</button>
                                <button type="button" x-show="initial.length" @click="from = to = ''; applyDate()" class="text-muted hover:text-danger">Bỏ lọc</button>
                                <button type="button" @click="days = !days; if (days && !items.length) load()" class="ml-auto text-brand hover:underline" x-text="days ? 'Ẩn danh sách ngày' : 'Xem theo từng ngày'"></button>
                            </div>
                        </div>
                    </template>
                </span>
            @elseif($canFilter)
                <span x-data="colFilter(@js($facetUrl), @js($cp), @js(array_map('strval', $active)))" class="inline-block">
                    <button type="button" @click="toggle($event)" class="w-5 h-5 grid place-items-center rounded hover:bg-black/5 {{ $active ? 'text-brand bg-brand/10' : 'opacity-40 group-hover/th:opacity-80' }}" title="Lọc theo cột">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="{{ $active ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z" stroke-linejoin="round"/></svg>
                    </button>
                    <template x-teleport="body">
                        <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false" :style="pos" class="fixed z-50 w-72 bg-white rounded-lg shadow-flyout border border-line p-2.5 text-[13px] font-normal text-left normal-case">
                            <input x-ref="term" x-model="term" @input.debounce.300ms="load()" @keydown.enter.prevent="apply()" placeholder="Tìm giá trị…" class="p-input h-8 text-[13px]">
                            <div class="flex items-center justify-between mt-2 mb-1"><button type="button" @click="toggleAll()" class="text-brand hover:underline">Chọn / bỏ chọn tất cả</button><span x-show="loading" class="text-muted">Đang tải…</span></div>
                            <div class="max-h-64 overflow-y-auto -mx-1">
                                <div x-show="loading && !items.length" class="space-y-2 px-1 py-1.5" aria-hidden="true">
                                    @foreach([70, 55, 80, 45, 62] as $w)<div class="flex items-center gap-2"><span class="p-skel w-3.5 h-3.5 !rounded"></span><span class="p-skel h-3" style="width: {{ $w }}%"></span><span class="p-skel h-3 w-6 ml-auto"></span></div>@endforeach
                                </div>
                                <template x-for="o in items" :key="o.v">
                                    <label class="flex items-center gap-2 px-1 h-7 rounded hover:bg-[#F4F4F5] cursor-pointer"><input type="checkbox" class="accent-[#2563EB]" :value="o.v" x-model="sel"><span class="flex-1 truncate" x-text="o.label" :title="o.label"></span><span class="text-muted tabular-nums" x-text="o.n.toLocaleString('vi-VN')"></span></label>
                                </template>
                                <p x-show="!loading && !items.length" class="px-1 py-3 text-muted text-center">Không có giá trị</p>
                            </div>
                            <div class="flex items-center gap-2 mt-2 pt-2 border-t border-line">
                                <button type="button" @click="apply()" class="p-btn-primary p-btn-sm">Lọc</button>
                                <button type="button" @click="open = false" class="p-btn-default p-btn-sm">Huỷ</button>
                                <button type="button" x-show="initial.length" @click="sel = []; apply()" class="ml-auto text-muted hover:text-danger">Bỏ lọc cột</button>
                            </div>
                        </div>
                    </template>
                </span>
            @endif
        </span>
        <span class="p-col-resize" data-resize title="Kéo để giãn cột, nhấp đúp để vừa nội dung"></span>
    </th>
