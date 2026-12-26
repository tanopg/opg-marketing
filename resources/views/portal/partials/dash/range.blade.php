{{-- Chọn kỳ cho trang chủ admin / seller: $from, $to, $preset — giữ các tham số khác của trang --}}
<form class="flex flex-wrap items-center gap-2 text-[13px]" x-data="{ p: '{{ $preset }}' }">
    <div class="flex max-w-full overflow-x-auto rounded-[10px] border border-line bg-white">
        @foreach(\App\Support\DashboardStats::PRESETS as $k => $l)
            <button name="range" value="{{ $k }}" @click="p = '{{ $k }}'" class="shrink-0 whitespace-nowrap px-3 h-9 border-r border-line last:border-0 {{ $preset === (string) $k ? 'bg-brand text-white font-semibold' : 'hover:bg-head' }}" @if($k === 'custom') type="button" @endif>{{ $l }}</button>
        @endforeach
    </div>
    <template x-if="p === 'custom'"><span class="flex flex-wrap items-center gap-2"><input type="hidden" name="range" value="custom"><input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="p-input h-9 w-36"><span>→</span><input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="p-input h-9 w-36"><button class="p-btn-primary">Xem</button></span></template>
</form>
