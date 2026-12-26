@php
    $layout = \App\Portal\FormLayout::build($res, $record);
    $cancel = $record && $res->canView ? route('portal.crud.show', [$portal, $res->key, $record->id]) : route('portal.crud.index', [$portal, $res->key]);
    $valueOf = fn ($f) => old($f[0], $f['value'] ?? data_get($record, $f[0], $f['default'] ?? null));
    $labels = collect($layout['main'])->merge($layout['side'])->flatMap(fn ($s) => $s['fields'])->mapWithKeys(fn ($f) => [$f[0] => $f['_label']]);
    $recName = $record ? ($record->name ?? $record->title ?? $record->code ?? null) : null;
@endphp
@extends('portal.layout', ['title' => ($record ? 'Cập nhật ' : 'Thêm mới ').$res->singular, 'ownErrors' => true,
    'subtitle' => $record ? (is_string($recName) && $recName !== '' ? $recName.' · #'.$record->id : $res->singular.' #'.$record->id) : 'Điền thông tin rồi bấm Lưu. Ô có dấu * là bắt buộc.',
    'breadcrumbs' => [$res->title => route('portal.crud.index', [$portal, $res->key]), ($record ? 'Cập nhật' : 'Thêm mới') => null], 'portal' => $portal])

@section('actions')
    @if($record && $res->canView)<a href="{{ route('portal.crud.show', [$portal, $res->key, $record->id]) }}" class="p-btn-default"><x-portal.icon name="eye" class="w-4 h-4"/>Xem chi tiết</a>@endif
@endsection

@section('content')
<form method="POST" action="{{ $record ? route('portal.crud.update', [$portal, $res->key, $record->id]) : route('portal.crud.store', [$portal, $res->key]) }}" enctype="multipart/form-data"
      x-data="pForm({{ $errors->any() ? 'true' : 'false' }})" @input="changed()" @change="changed()" @click="changed()" @submit="submit()"
      @keydown.window.meta.enter.prevent="$el.requestSubmit()" @keydown.window.ctrl.enter.prevent="$el.requestSubmit()">
    @csrf @if($record) @method('PUT') @endif

    @if($errors->any())
        <div class="mb-5 flex gap-3 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] px-4 py-3.5 text-[#9F1239]" role="alert">
            <x-portal.icon name="alert" class="w-5 h-5 shrink-0 mt-0.5"/>
            <div class="min-w-0"><p class="font-semibold">Chưa lưu được — {{ $errors->count() }} lỗi cần sửa</p>
                <ul class="mt-1 space-y-0.5 text-[13px]">
                    @foreach($errors->messages() as $key => $msgs)
                        @php $base = \Illuminate\Support\Str::before(\Illuminate\Support\Str::before($key, '.'), '_file'); @endphp
                        <li><a href="#f_{{ str_replace(['[', ']', '.'], '_', $base) }}" class="hover:underline">@if($labels->has($base))<b class="font-semibold">{{ $labels[$base] }}:</b> @endif{{ $msgs[0] }}</a></li>
                    @endforeach
                </ul></div>
        </div>
    @endif

    @if(! $layout['count'])
        <div class="p-form-card p-empty"><span class="p-empty-icon"><x-portal.icon name="file" class="w-6 h-6"/></span><p class="font-semibold">Màn này không có trường nào để nhập</p><p class="text-[13px] text-muted">Dữ liệu được tạo / đồng bộ tự động.</p></div>
    @else
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-[minmax(0,1fr)_340px] items-start">
        <div class="space-y-5 min-w-0" data-main>
            @foreach($layout['main'] as $sec)
                <section class="p-form-card">
                    <header class="p-form-card-head">
                        <span class="p-form-icon"><x-portal.icon :name="$sec['icon']" class="w-[18px] h-[18px]"/></span>
                        <div class="min-w-0"><h2 class="text-[15px] leading-6 font-semibold text-[#18181B]">{{ $sec['title'] }}</h2>@if($sec['desc'])<p class="text-[13px] leading-5 text-muted">{{ $sec['desc'] }}</p>@endif</div>
                    </header>
                    <div class="p-5 grid grid-cols-12 gap-x-4 gap-y-5">
                        @foreach($sec['fields'] as $f)
                            @include('portal.partials.field', ['f' => $f, 'value' => $valueOf($f)])
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <aside class="space-y-5 lg:sticky lg:top-[72px]">
            {{-- Thẻ lưu + tóm tắt --}}
            <section class="p-form-card overflow-hidden">
                <div class="px-5 pt-4 pb-3 flex items-center justify-between gap-2">
                    <h2 class="text-[15px] font-semibold">{{ $record ? 'Cập nhật' : 'Tạo mới' }}</h2>
                    <span x-show="! dirty" class="p-tag-gray">{{ $record ? 'Chưa thay đổi' : 'Bản nháp' }}</span>
                    <span x-show="dirty" x-cloak class="p-tag border-[#FDE68A] bg-[#FEF9C3] text-[#854D0E]"><span class="w-1.5 h-1.5 rounded-full bg-accent"></span>Chưa lưu</span>
                </div>
                <dl class="px-5 pb-4 space-y-2.5 text-[13px]">
                    <div x-show="total" class="space-y-1.5">
                        <div class="flex justify-between"><dt class="text-muted">Ô bắt buộc</dt><dd class="font-medium tabular-nums"><span x-text="filled"></span>/<span x-text="total"></span></dd></div>
                        <div class="h-1.5 rounded-full bg-[#F4F4F5] overflow-hidden"><div class="h-full rounded-full transition-all duration-300" :class="filled === total ? 'bg-ok' : 'bg-brand'" :style="`width:${total ? filled / total * 100 : 0}%`"></div></div>
                    </div>
                    @if($record)
                        <div class="flex justify-between gap-3"><dt class="text-muted">Mã bản ghi</dt><dd class="font-medium tabular-nums">#{{ $record->id }}</dd></div>
                        @if($record->created_at instanceof \DateTimeInterface)<div class="flex justify-between gap-3"><dt class="text-muted">Tạo lúc</dt><dd>{{ $record->created_at->format('d/m/Y H:i') }}</dd></div>@endif
                        @if($record->updated_at instanceof \DateTimeInterface)<div class="flex justify-between gap-3"><dt class="text-muted">Sửa lần cuối</dt><dd title="{{ $record->updated_at->format('d/m/Y H:i') }}">{{ $record->updated_at->diffForHumans() }}</dd></div>@endif
                    @endif
                </dl>
                <div class="px-5 py-3 bg-head border-t border-line flex gap-2">
                    <a href="{{ $cancel }}" class="p-btn-default flex-1">Huỷ</a>
                    <button type="submit" :disabled="submitting" class="p-btn-primary flex-[2]"><svg x-show="submitting" x-cloak class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span x-text="submitting ? 'Đang lưu…' : @js($record ? 'Lưu thay đổi' : 'Tạo mới')">{{ $record ? 'Lưu thay đổi' : 'Tạo mới' }}</span></button>
                </div>
            </section>

            @foreach($layout['side'] as $sec)
                <section class="p-form-card">
                    <header class="p-form-card-head !py-3"><span class="p-form-icon !w-7 !h-7"><x-portal.icon :name="$sec['icon']" class="w-4 h-4"/></span><h2 class="text-[14px] leading-7 font-semibold">{{ $sec['title'] }}</h2></header>
                    <div class="px-5 py-4 grid grid-cols-12 gap-y-4">
                        @foreach($sec['fields'] as $f)
                            @include('portal.partials.field', ['f' => $f, 'value' => $valueOf($f)])
                        @endforeach
                    </div>
                </section>
            @endforeach
        </aside>
    </div>
    @endif

    {{-- Thanh lưu dính đáy --}}
    <div class="p-savebar">
        <span x-show="dirty" x-cloak class="inline-flex items-center gap-2 text-[13px] font-medium text-[#854D0E]"><span class="w-2 h-2 rounded-full bg-accent ring-4 ring-accent/20"></span>Có thay đổi chưa lưu</span>
        <span x-show="! dirty" class="hidden sm:inline-flex items-center gap-1.5 text-[13px] text-muted"><span class="p-kbd">Ctrl</span>+<span class="p-kbd">Enter</span> để lưu nhanh</span>
        <div class="ml-auto flex items-center gap-2">
            <a href="{{ $cancel }}" class="p-btn-default">Huỷ</a>
            <button type="submit" :disabled="submitting" class="p-btn-primary min-w-32"><svg x-show="submitting" x-cloak class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><x-portal.icon name="check" x-show="! submitting" class="w-4 h-4"/><span x-text="submitting ? 'Đang lưu…' : @js($record ? 'Lưu thay đổi' : 'Tạo mới')">{{ $record ? 'Lưu thay đổi' : 'Tạo mới' }}</span></button>
        </div>
    </div>
</form>
@endsection
