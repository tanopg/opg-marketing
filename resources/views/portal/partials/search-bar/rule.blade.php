{{-- 1 dòng điều kiện của hộp dựng bộ lọc tuỳ chỉnh. Biến: $r (tên biến Alpine của dòng), $list (mảng chứa dòng) --}}
<div class="sb-rule">
    <select class="p-input" x-model="{{ $r }}.f" @change="changeField({{ $r }})">
        <template x-for="f in advFields" :key="f.key"><option :value="f.key" x-text="f.label + (f.optional ? ' ·' : '')" :selected="f.key === {{ $r }}.f"></option></template>
    </select>
    <select class="p-input" x-model="{{ $r }}.o" @change="changeOp({{ $r }})">
        <template x-for="[k, l] in opsOf({{ $r }})" :key="k"><option :value="k" x-text="l" :selected="k === {{ $r }}.o"></option></template>
    </select>
    <div class="sb-rule-v">
        <template x-if="kindOf({{ $r }}) === 'text'"><input class="p-input" x-model="{{ $r }}.v" placeholder="Giá trị…" @keydown.enter.prevent="applyBuilder()"></template>
        <template x-if="kindOf({{ $r }}) === 'num'"><input class="p-input" type="number" step="any" x-model="{{ $r }}.v" :placeholder="{{ $r }}.o === 'last_n' ? 'Số ngày' : 'Số…'" @keydown.enter.prevent="applyBuilder()"></template>
        <template x-if="kindOf({{ $r }}) === 'num2'"><div class="sb-rule-v"><input class="p-input" type="number" step="any" x-model="{{ $r }}.v" placeholder="Từ"><input class="p-input" type="number" step="any" x-model="{{ $r }}.v2" placeholder="Đến"></div></template>
        <template x-if="kindOf({{ $r }}) === 'date'"><input class="p-input" type="date" x-model="{{ $r }}.v"></template>
        <template x-if="kindOf({{ $r }}) === 'date2'"><div class="sb-rule-v"><input class="p-input" type="date" x-model="{{ $r }}.v"><input class="p-input" type="date" x-model="{{ $r }}.v2"></div></template>
        <template x-if="kindOf({{ $r }}) === 'one'"><select class="p-input" x-model="{{ $r }}.v"><option value="">— Chọn —</option><template x-for="[v, l] in Object.entries(field({{ $r }}.f).options || {})" :key="v"><option :value="v" x-text="l" :selected="String({{ $r }}.v) === v"></option></template></select></template>
        <template x-if="kindOf({{ $r }}) === 'multi'"><div class="sb-checks"><template x-for="[v, l] in Object.entries(field({{ $r }}.f).options || {})" :key="v"><label><input type="checkbox" class="accent-[#2563EB]" :checked="(Array.isArray({{ $r }}.v) ? {{ $r }}.v : []).includes(v)" @change="toggleIn({{ $r }}, v)"><span x-text="l"></span></label></template></div></template>
        <template x-if="kindOf({{ $r }}) === 'none'"><span class="sb-preview" style="align-self:center">—</span></template>
    </div>
    <button type="button" class="sb-rule-x" title="Bỏ điều kiện" @click="{{ $list }}.splice({{ $list }}.indexOf({{ $r }}), 1)">✕</button>
</div>
