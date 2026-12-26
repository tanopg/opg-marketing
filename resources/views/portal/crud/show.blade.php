@php
    $heading = $res->title($record);
    $fmt = fn ($v, $type) => \App\Portal\Humanize::format($v, $type);
@endphp
@extends('portal.layout', ['title' => $heading, 'breadcrumbs' => [$res->title => route('portal.crud.index', [$portal, $res->key]), $heading => null], 'portal' => $portal])

@section('actions')
    @include('portal.crud.record-actions')
    @if($link = $res->rowLink($record))<a href="{{ $link }}" target="_blank" class="p-btn-default"><x-portal.icon name="eye" class="w-4 h-4"/>Xem trang</a>@endif
    @if($res->canEdit)<a href="{{ $res->editLink($record) }}" class="p-btn-primary"><x-portal.icon name="edit" class="w-4 h-4"/>Sửa</a>@endif
@endsection

@section('hero')
    @php
        $hero = rescue(fn () => $res->hero($record), [], false);
        $heroTitle = method_exists($res, 'title') ? $res->title($record) : $heading; // tên dễ đọc nếu màn khai title()
    @endphp
    @include('portal.partials.hero', $hero + ['title' => $heroTitle, 'kicker' => $res->singular.' · #'.$record->id, 'kickerIcon' => 'file',
        'recent' => ['label' => $heroTitle, 'group' => $res->title, 'href' => url()->current()]])
@endsection

@section('content')
@php
    // Trang chi tiết 2 lớp (App\Portal\Humanize): tab đầu cho người dùng thường, tab cuối "Kỹ thuật" (ID, mã tham chiếu, JSON, mã gốc)
    $fields = collect(\App\Portal\Humanize::fields($res, $record));
    // phần màn khai trả mã thô (vd "Vai trò: ctv") → dùng nhãn + màu của trường cùng nhãn ("Cộng tác viên")
    $enumHtml = $fields->filter(fn ($f) => $f['code'] !== null)->mapWithKeys(fn ($f) => [$f['label'].'|'.$f['code'] => $f['html']])->all();
    $sideSections = collect($sections)->filter(fn ($x) => ! empty($x['side']));
    $mainSections = collect($sections)->reject(fn ($x) => ! empty($x['side']));
    // Tab (như form Odoo): phần khai 'tab' => 'Tên tab'; phần không khai thuộc tab đầu ("Tổng quan" nếu màn có tab, không thì "Thông tin" kèm thẻ tự sinh)
    $declaredTabs = $mainSections->contains(fn ($x) => ! empty($x['tab']));
    $firstTab = $declaredTabs ? 'Tổng quan' : 'Thông tin';
    // màn đã khai thẻ trường riêng (thông tin chọn lọc) → thẻ tự sinh dời sang tab "Tất cả thông tin" cho khỏi lặp; chỉ khai bảng liên quan → thẻ tự sinh ở tab đầu
    $curated = $declaredTabs || $mainSections->contains(fn ($x) => ! empty($x['fields']));
    // Lịch sử thay đổi (nhật ký hoạt động) của bản ghi: tab riêng
    if ($res->activityTab && in_array(\Spatie\Activitylog\Models\Concerns\LogsActivity::class, class_uses_recursive($record), true) || $record instanceof \Spatie\Permission\Models\Role) {
        $mainSections->push(['view' => 'portal.crud.activity', 'data' => ['subject' => $record, 'portal' => $portal, 'related' => $res->activityRelated($record)], 'tab' => 'Lịch sử thay đổi']);
    }
    // mọi phần đều khai tab khác → tab đầu trống; khi đó thẻ thông tin tự sinh nằm ở tab đầu (bỏ tab "Tất cả thông tin" cho khỏi lặp)
    $firstEmpty = ! $mainSections->contains(fn ($x) => ($x['tab'] ?? $firstTab) === $firstTab);
    if ($firstEmpty) $curated = false;
    $tabNames = $mainSections->map(fn ($x) => $x['tab'] ?? $firstTab)->prepend($firstTab)->unique()->sortBy(fn ($t) => $t === $firstTab ? 0 : 1)->values()
        ->when($curated, fn ($t) => $t->push('Tất cả thông tin'))->push('Kỹ thuật'); // màn có thẻ riêng: thẻ tự sinh (mọi trường dễ hiểu) thành tab riêng trước "Kỹ thuật"
    $tabIds = $tabNames->mapWithKeys(fn ($t) => [$t => \Illuminate\Support\Str::slug($t) ?: 'tab'])->all();
@endphp
<div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px] items-start">
    <div class="space-y-4 min-w-0" x-data="{ ids: @js(array_values($tabIds)), tab: @js(reset($tabIds)), init() { const h = location.hash.slice(1); if (this.ids.includes(h)) this.tab = h; window.addEventListener('hashchange', () => { const x = location.hash.slice(1); if (this.ids.includes(x)) this.tab = x; }); this.$watch('tab', v => history.replaceState(null, '', '#' + v)); } }">
        <div class="p-card px-2 flex gap-1 overflow-x-auto">
            @foreach($tabIds as $label => $id)
                @if($label === 'Kỹ thuật')<span class="flex-1"></span>@endif
                <button type="button" @click="tab = '{{ $id }}'" :class="tab === '{{ $id }}' && 'p-tab-active'" class="p-tab {{ $label === 'Kỹ thuật' ? 'gap-1.5' : '' }}">@if($label === 'Kỹ thuật')<x-portal.icon name="settings" class="w-3.5 h-3.5"/>@endif{{ $label }}</button>
            @endforeach
        </div>
        @foreach($tabIds as $label => $id)
            <div x-show="tab === '{{ $id }}'" @if(! $loop->first) x-cloak @endif class="space-y-4">
                @if($label === 'Kỹ thuật')
                    @include('portal.crud.show-tech', ['fields' => $fields, 'record' => $record])
                @else
                    @if(($label === $firstTab && ! $curated) || $label === 'Tất cả thông tin')
                        @include('portal.crud.show-info', ['fields' => $fields, 'hasSections' => $mainSections->contains(fn ($x) => ($x['tab'] ?? $firstTab) === $firstTab)])
                    @endif
                    @foreach($mainSections->filter(fn ($x) => ($x['tab'] ?? $firstTab) === $label) as $sec)
                        @include('portal.crud.show-section', ['sec' => $sec])
                    @endforeach
                @endif
            </div>
        @endforeach
    </div>
    <div class="space-y-4 lg:sticky lg:top-20">
        @include('portal.crud.show-summary', ['fields' => $fields])
        @foreach($sideSections as $sec)
            @include('portal.crud.show-section', ['sec' => $sec])
        @endforeach
    </div>
</div>
@endsection
