@php
    if (! isset($f['_t'])) $f = \App\Portal\FormLayout::field($f);
    [$name, $label, $type] = $f + [2 => 'text'];
    $t = $f['_t']; $label = $f['_label']; $id = 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $err = $errors->has($name) || $errors->has($name.'.*') || $errors->has($name.'_file');
    $errMsg = $errors->first($name) ?: $errors->first($name.'.*') ?: $errors->first($name.'_file');
    $ring = $err ? ' p-input-err' : '';
    $req = ! empty($f['required']) ? 'required' : '';
    $sfx = $f['_suffix']; $pfx = $f['_prefix'];
    $pad = ($pfx ? 'padding-left: calc('.mb_strlen($pfx).'ch + 1.75rem);' : '').($sfx ? 'padding-right: calc('.mb_strlen($sfx).'ch + 1.75rem);' : '');
    $help = $f['help'] ?? null;
    if ($t === 'money' && is_numeric($value) && fmod((float) $value, 1.0) != 0.0) $t = 'number'; // có phần lẻ → ô số thường
@endphp
<div class="{{ $f['_col'] }} min-w-0" @if($f['_star']) data-req @endif @if($err) data-err @endif>
@if($t === 'toggle')
    {{-- Công tắc kèm mô tả --}}
    <label class="flex items-start justify-between gap-4 cursor-pointer select-none">
        <span class="min-w-0"><span class="block text-[14px] font-medium text-ink">{{ $label }}</span>@if($help)<span class="block mt-0.5 text-[12.5px] leading-[18px] text-muted">{{ $help }}</span>@endif</span>
        <input type="hidden" name="{{ $name }}" value="0"><input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked($value) class="peer sr-only">
        <span class="p-switch mt-0.5" aria-hidden="true"></span>
    </label>
    @php $help = null; @endphp
@else
    @if(! in_array($t, ['checkboxes'], true) || $label !== '')
        <label for="{{ $id }}" class="p-label flex items-center gap-1">{{ $label }} @if($f['_star'])<span class="text-danger" title="Bắt buộc">*</span>@endif</label>
    @endif
    @switch($t)
        @case('textarea')
            <div x-data="{ n: {{ mb_strlen((string) $value) }} }">
                <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $f['rows'] ?? 4 }}" class="p-input h-auto py-2 leading-[22px] resize-y{{ $ring }}" placeholder="{{ $f['placeholder'] ?? '' }}" @input="n = $event.target.value.length" {{ $req }}>{{ $value }}</textarea>
                @if($f['_max'])<p class="mt-1 text-right text-[12px] tabular-nums" :class="n > {{ $f['_max'] }} ? 'text-danger font-medium' : 'text-black/40'"><span x-text="n"></span> / {{ number_format($f['_max'], 0, ',', '.') }}</p>@endif
            </div> @break
        @case('select')
            @php $opts = collect($f['options'] ?? []); @endphp
            @if($opts->count() > 8)
                <div x-data="pCombo(@js($value), @js($opts->map(fn ($v, $k) => [(string) $k, (string) $v])->values()), {{ empty($f['required']) ? 'false' : 'true' }})" class="relative" @click.outside="close()" @keydown.escape.stop="close()">
                    <input type="hidden" name="{{ $name }}" value="{{ is_scalar($value) ? $value : '' }}" x-ref="val" :value="value">
                    <button type="button" id="{{ $id }}" x-ref="btn" @click="toggle()" @keydown.down.prevent="show()" class="p-input p-select text-left truncate{{ $ring }}" :class="! label && 'text-black/40'"><span x-text="label || '— Chọn —'"></span></button>
                    <div x-show="open" x-cloak x-transition.opacity.duration.100ms class="absolute z-30 mt-1 w-full min-w-64 bg-white rounded-lg shadow-flyout overflow-hidden">
                        <div class="flex items-center gap-2 px-3 h-10 border-b border-line"><x-portal.icon name="search" class="w-4 h-4 text-muted shrink-0"/>
                            <input x-ref="q" x-model="q" @input="i = 0" @keydown.down.prevent="nav(1)" @keydown.up.prevent="nav(-1)" @keydown.enter.prevent="list[i] && choose(list[i])" placeholder="Tìm trong {{ $opts->count() }} lựa chọn…" class="flex-1 min-w-0 text-[14px] focus:outline-none"></div>
                        <div x-ref="list" class="max-h-64 overflow-y-auto p-1">
                            <template x-if="! required"><button type="button" @click="choose(null)" class="p-menu-item text-muted">— Bỏ chọn —</button></template>
                            <template x-for="(o, k) in list" :key="o[0]">
                                <button type="button" :data-i="k" @click="choose(o)" @mouseenter="i = k" :class="[i === k && 'bg-zinc-100', String(o[0]) === value && 'font-semibold text-brand']" class="p-menu-item justify-between"><span class="truncate" x-text="o[1]"></span><x-portal.icon name="check" x-show="String(o[0]) === value" class="w-4 h-4 shrink-0"/></button>
                            </template>
                            <p x-show="! list.length" class="px-3 py-4 text-center text-[13px] text-muted">Không có lựa chọn phù hợp</p>
                        </div>
                    </div>
                </div>
            @else
                <select id="{{ $id }}" name="{{ $name }}" class="p-input p-select{{ $ring }}" {{ $req }}>
                    @if(empty($f['required']))<option value="">— Chọn —</option>@endif
                    @foreach($opts as $k => $v)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $v }}</option>@endforeach
                </select>
            @endif @break
        @case('checkboxes')
            @php $picked = array_map('strval', (array) $value); $groups = collect($f['options'])->groupBy(fn ($v, $k) => $f['groups'][$k] ?? '', true); $many = count($f['options']) > 12; @endphp
            <input type="hidden" name="{{ $name }}[]" value="">
            @php $grouped = collect($groups)->keys()->contains(fn ($g) => $g !== ''); /* danh sách chia nhóm (vd quyền của vai trò) hiện hết chiều cao, thanh lọc dính trên */ @endphp
            <div x-data="{ q: '', n: {{ count(array_filter($picked, fn ($p) => $p !== '')) }} }" @change="n = $el.querySelectorAll('input[type=checkbox]:checked').length" class="rounded-xl border border-line bg-zinc-50 {{ $grouped ? '' : 'overflow-hidden' }}">
                <div class="flex items-center gap-3 px-3 h-10 border-b border-line bg-white {{ $grouped ? 'sticky top-14 z-10 rounded-t-xl' : '' }}">
                    @if($many)<x-portal.icon name="search" class="w-4 h-4 text-muted shrink-0"/><input x-model="q" type="text" placeholder="Lọc danh sách…" class="flex-1 min-w-0 text-[13px] focus:outline-none">@else<span class="flex-1 text-[13px] text-muted">{{ count($f['options']) }} lựa chọn</span>@endif
                    <span class="shrink-0 text-[12px] font-medium px-2 h-6 inline-flex items-center gap-1 rounded-full whitespace-nowrap" :class="n ? 'bg-brand/10 text-brand' : 'bg-black/[.05] text-muted'">Đã chọn <span x-text="n"></span></span>
                </div>
                <div class="p-3 grid sm:grid-cols-2 xl:grid-cols-3 gap-3 {{ $grouped ? '' : 'max-h-80 overflow-y-auto' }}">
                    @foreach($groups as $g => $opts)
                        <div class="{{ $g !== '' ? 'rounded-lg border border-line bg-white p-3' : 'contents' }}">
                            @if($g !== '')<div class="text-[11px] font-semibold tracking-wide uppercase text-muted mb-1.5">{{ $g }}</div>@endif
                            @foreach($opts as $k => $v)
                                <label x-show="! q || @js(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($v))).includes(q.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd'))" class="flex items-start gap-2 py-1 px-1 rounded-md text-[13px] cursor-pointer hover:bg-black/[.03]"><input type="checkbox" name="{{ $name }}[]" value="{{ $k }}" @checked(in_array((string) $k, $picked, true)) @disabled(in_array((string) $k, $f['locked'] ?? [], true)) class="mt-0.5 w-4 h-4 accent-brand shrink-0"><span class="min-w-0">{{ $v }}</span></label>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div> @break
        @case('files')
            <div x-data="pFiles()">
                <label @dragover.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="drop($event)" :class="over && 'p-dropzone-over'" class="p-dropzone{{ $ring }}">
                    <span class="grid place-items-center w-10 h-10 rounded-full bg-brand/10 text-brand"><x-portal.icon name="upload" class="w-5 h-5"/></span>
                    <span class="text-[14px]"><b class="text-brand font-semibold">Chọn tệp</b> hoặc kéo thả vào đây</span>
                    <span class="text-[12px] text-muted" x-show="! names.length">Có thể chọn nhiều tệp</span>
                    <input id="{{ $id }}" x-ref="file" type="file" name="{{ $name }}[]" multiple class="sr-only" @change="sync()">
                </label>
                <ul x-show="names.length" x-cloak class="mt-2 space-y-1"><template x-for="n in names" :key="n"><li class="flex items-center gap-2 text-[13px]"><x-portal.icon name="file" class="w-4 h-4 text-muted"/><span x-text="n" class="truncate"></span></li></template></ul>
                @if(count($f['existing'] ?? []))
                    <div class="mt-3 rounded-lg border border-line divide-y divide-line">
                        @foreach($f['existing'] as $file)
                            <label class="flex items-center gap-3 px-3 py-2 text-[13px] cursor-pointer hover:bg-head has-[:checked]:bg-rose-50 has-[:checked]:line-through">
                                <x-portal.icon name="file" class="w-4 h-4 text-muted shrink-0"/><span class="flex-1 min-w-0 truncate">{{ $file->original_name }} <span class="text-muted">· {{ number_format($file->size / 1024, 0, ',', '.') }} KB · tải {{ $file->download_count }}</span></span>
                                <span class="inline-flex items-center gap-1.5 text-danger no-underline"><input type="checkbox" name="remove_files[]" value="{{ $file->id }}" class="w-4 h-4 accent-danger"> Xoá</span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div> @break
        @case('date') <input id="{{ $id }}" type="date" name="{{ $name }}" value="{{ $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d') : '' }}" class="p-input{{ $ring }}" {{ $req }}> @break
        @case('datetime') <input id="{{ $id }}" type="datetime-local" name="{{ $name }}" value="{{ $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d\TH:i') : '' }}" class="p-input{{ $ring }}" {{ $req }}> @break
        @case('image')
            <div x-data="pImage(@js($value))" class="flex flex-col sm:flex-row gap-4">
                <div class="relative w-full sm:w-36 h-36 shrink-0 rounded-xl border border-line bg-[repeating-conic-gradient(#F4F4F5_0_25%,#fff_0_50%)] bg-[length:16px_16px] overflow-hidden grid place-items-center">
                    <img :src="src" x-show="src" class="w-full h-full object-cover" alt="">
                    <x-portal.icon name="image" x-show="! src" class="w-8 h-8 text-black/25"/>
                    <button type="button" x-show="src" x-cloak @click="clear()" title="Bỏ ảnh" class="absolute top-1.5 right-1.5 grid place-items-center w-7 h-7 rounded-full bg-white/95 shadow-btn text-muted hover:text-danger"><x-portal.icon name="x" class="w-3.5 h-3.5"/></button>
                </div>
                <div class="flex-1 min-w-0 flex flex-col gap-2">
                    <label @dragover.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="drop($event)" :class="over && 'p-dropzone-over'" class="p-dropzone flex-1{{ $ring }}">
                        <span class="grid place-items-center w-10 h-10 rounded-full bg-brand/10 text-brand"><x-portal.icon name="upload" class="w-5 h-5"/></span>
                        <span class="text-[14px]" x-show="! fileName"><b class="text-brand font-semibold">Tải ảnh lên</b> hoặc kéo thả vào đây</span>
                        <span class="text-[14px] font-medium truncate max-w-full" x-show="fileName" x-cloak x-text="fileName"></span>
                        <span class="text-[12px] text-muted">PNG, JPG, WebP · tối đa 4 MB</span>
                        <input type="file" x-ref="file" name="{{ $name }}_file" accept="image/*" class="sr-only" @change="pick()">
                    </label>
                    <div class="relative"><x-portal.icon name="link" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-black/35 pointer-events-none"/>
                        <input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" x-model="url" @input="preview = ''; fileName = ''; $refs.file.value = ''" placeholder="hoặc dán URL ảnh (/media/… hoặc https://…)" class="p-input pl-9 text-[13px]"></div>
                </div>
            </div> @break
        @case('gallery')
            <div x-data="pGallery(@js($value))">
                <input type="hidden" name="{{ $name }}" value="{{ is_array($value) ? implode(', ', $value) : $value }}" :value="joined">
                <div class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3">
                    <template x-for="(src, i) in items" :key="src">
                        <div draggable="true" @dragstart="drag = i" @dragover.prevent @drop.prevent="drop(i)" class="group relative aspect-square rounded-xl border border-line bg-head overflow-hidden cursor-grab active:cursor-grabbing">
                            <img :src="src" class="w-full h-full object-cover" alt="" loading="lazy">
                            <span x-show="i === 0" class="absolute left-1.5 top-1.5 px-1.5 h-5 grid place-items-center rounded-md bg-navy/80 text-white text-[10px] font-semibold">Ảnh chính</span>
                            <div class="absolute inset-x-0 bottom-0 flex items-center justify-between gap-1 p-1.5 bg-gradient-to-t from-black/60 to-transparent opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition">
                                <span class="flex gap-1"><button type="button" @click="move(i, -1)" title="Lên trước" class="p-gal-btn"><x-portal.icon name="chevron-left" class="w-3.5 h-3.5"/></button><button type="button" @click="move(i, 1)" title="Ra sau" class="p-gal-btn"><x-portal.icon name="chevron-right" class="w-3.5 h-3.5"/></button></span>
                                <button type="button" @click="remove(i)" title="Xoá ảnh" class="p-gal-btn hover:!text-danger"><x-portal.icon name="trash" class="w-3.5 h-3.5"/></button>
                            </div>
                        </div>
                    </template>
                    <label for="{{ $id }}" class="aspect-square rounded-xl border-2 border-dashed border-zinc-300 grid place-items-center text-center text-[12px] text-muted hover:border-brand hover:text-brand hover:bg-brand/[.03] cursor-pointer transition">
                        <span><x-portal.icon name="plus" class="w-5 h-5 mx-auto mb-1"/>Thêm ảnh</span></label>
                </div>
                <div class="mt-3 flex gap-2">
                    <div class="relative flex-1"><x-portal.icon name="link" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-black/35 pointer-events-none"/>
                        <input id="{{ $id }}" x-model="text" @keydown.enter.prevent="add()" placeholder="Dán URL ảnh rồi Enter (dán nhiều URL cùng lúc được)" class="p-input pl-9 text-[13px]{{ $ring }}"></div>
                    <button type="button" @click="add()" class="p-btn-default shrink-0"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm</button>
                </div>
                <p class="mt-1.5 text-[12px] text-muted"><span x-text="items.length"></span> ảnh · kéo thả để sắp xếp, ảnh đầu tiên là ảnh chính</p>
            </div> @break
        @case('tags')
            <div x-data="pTags(@js($value))">
                <input type="hidden" name="{{ $name }}" value="{{ is_array($value) ? implode(', ', $value) : $value }}" :value="joined">
                <div @click="$refs.in.focus()" class="p-input h-auto min-h-10 py-1.5 flex flex-wrap items-center gap-1.5 cursor-text focus-within:border-brand focus-within:ring-3 focus-within:ring-brand/15{{ $ring }}">
                    <template x-for="(x, i) in items" :key="x">
                        <span class="inline-flex items-center gap-1 h-7 pl-2.5 pr-1 rounded-md bg-brand/[.08] text-brand-dark text-[13px] font-medium max-w-full"><span class="truncate" x-text="x"></span>
                            <button type="button" @click.stop="remove(i)" class="grid place-items-center w-5 h-5 rounded hover:bg-brand/15" :title="'Bỏ ' + x"><x-portal.icon name="x" class="w-3 h-3"/></button></span>
                    </template>
                    <input id="{{ $id }}" x-ref="in" x-model="text" @keydown="key($event)" @paste="paste($event)" @blur="add()" :placeholder="items.length ? '' : @js($f['placeholder'] ?? 'Nhập rồi bấm Enter…')" class="flex-1 min-w-[120px] h-7 text-[14px] bg-transparent focus:outline-none">
                </div>
                @if(! $help)<p class="mt-1 text-[12px] text-muted">Bấm <span class="p-kbd">Enter</span> hoặc dấu phẩy để thêm, <span class="p-kbd">⌫</span> để bỏ mục cuối</p>@endif
            </div> @break
        @case('repeater')
            @php $rows = array_values(array_filter((array) $value, 'is_array')); $blank = collect($f['columns'])->mapWithKeys(fn ($c) => [$c[0] => ''])->all(); $tpl = 'repeat('.count($f['columns']).', minmax(0, 1fr)) 2.25rem'; @endphp
            <div x-data="{ rows: @js($rows), blank: @js($blank) }" class="rounded-xl border border-line bg-zinc-50 p-3 space-y-2">
                <div x-show="rows.length" class="hidden sm:grid gap-2 px-0.5 text-[12px] font-semibold text-muted" style="grid-template-columns: {{ $tpl }}">@foreach($f['columns'] as $c)<span class="truncate">{{ $c[1] }}</span>@endforeach<span></span></div>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid gap-2 items-start" style="grid-template-columns: {{ $tpl }}">
                        @foreach($f['columns'] as $c)
                            @if(($c[2] ?? 'text') === 'select')
                                <select :name="`{{ $name }}[${i}][{{ $c[0] }}]`" x-model="row.{{ $c[0] }}" class="p-input p-select">
                                    <option value="">— {{ $c[1] }} —</option>
                                    @foreach($c['options'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                </select>
                            @else
                                <input :name="`{{ $name }}[${i}][{{ $c[0] }}]`" x-model="row.{{ $c[0] }}" placeholder="{{ $c[1] }}" class="p-input">
                            @endif
                        @endforeach
                        <button type="button" @click="rows.splice(i, 1)" title="Xoá dòng" class="grid place-items-center h-10 w-9 rounded-lg text-muted hover:text-danger hover:bg-rose-50"><x-portal.icon name="trash" class="w-4 h-4"/></button>
                    </div>
                </template>
                <p x-show="! rows.length" class="py-3 text-center text-[13px] text-muted">Chưa có dòng nào</p>
                <input type="hidden" name="{{ $name }}[__present]" value="">
                <button type="button" @click="rows.push({ ...blank })" class="w-full h-9 rounded-lg border border-dashed border-zinc-300 text-[13px] font-medium text-subtle hover:border-brand hover:text-brand hover:bg-white inline-flex items-center justify-center gap-1.5"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm dòng</button>
            </div> @break
        @case('color')
            <div x-data="{ c: @js($value ?: '#000000') }" class="flex items-center gap-2">
                <label class="relative w-10 h-10 shrink-0 rounded-lg shadow-btn overflow-hidden cursor-pointer" :style="`background:${c}`"><input id="{{ $id }}" type="color" name="{{ $name }}" x-model="c" class="absolute inset-0 opacity-0 cursor-pointer"></label>
                <input x-model="c" class="p-input font-mono uppercase" maxlength="7" aria-label="Mã màu">
            </div> @break
        @case('money')
            <div x-data="pMoney(@js(is_numeric($value) ? (string) (int) $value : (string) $value))" class="relative">
                <input type="hidden" name="{{ $name }}" value="{{ is_numeric($value) ? (int) $value : $value }}" :value="raw">
                @if($pfx)<span class="p-addon left-0">{{ $pfx }}</span>@endif
                <input id="{{ $id }}" type="text" inputmode="numeric" autocomplete="off" :value="shown" @input="set($event)" class="p-input tabular-nums{{ $ring }}" style="{{ $pad }}" placeholder="{{ $f['placeholder'] ?? '0' }}" {{ $req }}>
                @if($sfx)<span class="p-addon right-0">{{ $sfx }}</span>@endif
            </div> @break
        @case('password')
            <div x-data="{ show: false }" class="relative">
                <input id="{{ $id }}" :type="show ? 'text' : 'password'" name="{{ $name }}" value="" autocomplete="new-password" class="p-input pr-10{{ $ring }}" placeholder="{{ $f['placeholder'] ?? '' }}">
                <button type="button" @click="show = ! show" class="absolute right-1 top-1/2 -translate-y-1/2 grid place-items-center w-8 h-8 rounded-md text-muted hover:text-ink" :title="show ? 'Ẩn' : 'Hiện'"><x-portal.icon name="eye" class="w-4 h-4"/></button>
            </div> @break
        @default
            @php $htmlType = in_array($t, ['percent', 'money'], true) ? 'number' : $type; @endphp
            <div class="relative">
                @if($pfx)<span class="p-addon left-0">{{ $pfx }}</span>@endif
                <input id="{{ $id }}" type="{{ $htmlType }}" name="{{ $name }}" value="{{ $value }}" class="p-input{{ $htmlType === 'number' ? ' tabular-nums' : '' }}{{ $ring }}" style="{{ $pad }}" placeholder="{{ $f['placeholder'] ?? '' }}" {{ $req }} @if($htmlType === 'number') step="any" @endif>
                @if($sfx)<span class="p-addon right-0">{{ $sfx }}</span>@endif
            </div>
    @endswitch
@endif
    @if($err)<p class="mt-1.5 flex items-start gap-1 text-[13px] text-danger"><x-portal.icon name="alert" class="w-4 h-4 shrink-0 mt-[3px]"/><span>{{ $errMsg }}</span></p>@endif
    @if($help)<p class="mt-1.5 text-[12.5px] leading-[18px] text-muted">{{ $help }}</p>@endif
</div>
