@php
    // trang tự vẽ (vd /seller/vouchers/{id}) không truyền $fmt → cùng bộ định dạng với trang chi tiết CRUD (ngày giờ, tiền, link…)
    $fmt = $fmt ?? fn ($v, $t) => \App\Portal\Humanize::format($v, $t);
@endphp
@if(isset($sec['view']))
    {{-- phần tự vẽ bằng partial riêng (vd lịch sử thay đổi) --}}
    @include($sec['view'], $sec['data'] ?? [])
@elseif(isset($sec['text']))
    {{-- phần chỉ có 1 dòng thông báo (vd "Không phải combo", "Chưa liên kết ERP") --}}
    <div class="p-section">
        <div class="p-section-head"><p class="p-section-title">{{ $sec['title'] }}</p>@if(!empty($sec['action']))<a href="{{ $sec['action'][1] }}" class="p-btn-default p-btn-sm">{{ $sec['action'][0] }}</a>@endif</div>
        <p class="px-5 py-6 text-center text-muted">{{ $sec['text'] }}</p>
    </div>
@elseif(!empty($sec['fields']))
    @php $fchunks = ! empty($sec['cols']) && count($sec['fields']) > 1 ? collect($sec['fields'])->chunk((int) ceil(count($sec['fields']) / 2)) : collect([collect($sec['fields'])]); @endphp
    <div class="p-section">
        <div class="p-section-head"><p class="p-section-title">{{ $sec['title'] }}</p>@if(!empty($sec['action']))<a href="{{ $sec['action'][1] }}" class="p-btn-default p-btn-sm">{{ $sec['action'][0] }}</a>@endif</div>
        <dl class="{{ $fchunks->count() > 1 ? 'grid md:grid-cols-2 md:divide-x divide-line' : '' }}">
            @foreach($fchunks as $fchunk)
                <div class="divide-y divide-line">
                    @foreach($fchunk as $f)
                        <div class="grid grid-cols-[minmax(110px,38%)_1fr] gap-3 px-5 py-2.5"><dt class="text-muted">{{ $f[0] }}</dt><dd class="min-w-0 break-words">@if(($f[1] ?? null) instanceof \App\Portal\Detail\Link)@include('portal.detail.link', ['link' => $f[1]])@else{!! is_scalar($f[1] ?? null) && ($f[2] ?? 'text') === 'text' && isset($enumHtml[$f[0].'|'.$f[1]]) ? $enumHtml[$f[0].'|'.$f[1]] : $fmt($f[1] ?? null, $f[2] ?? 'text') !!}@endif</dd></div>
                    @endforeach
                </div>
            @endforeach
        </dl>
    </div>
@elseif(isset($sec['table']))
    @php $t = $sec['table']; $trows = collect($t['rows']); @endphp
    <div class="p-section">
        <div class="p-section-head"><p class="p-section-title">{{ $sec['title'] }} <span class="ml-1 text-muted font-normal text-[13px]">{{ $trows->count() }}{{ !empty($t['limit']) && $trows->count() >= $t['limit'] ? '+ (mới nhất)' : '' }}</span></p>@if(!empty($sec['action']))<a href="{{ $sec['action'][1] }}" class="p-btn-default p-btn-sm">{{ $sec['action'][0] }}</a>@endif</div>
        <div class="overflow-x-auto">
            <table class="p-table">
                <thead><tr>@foreach($t['columns'] as $c)<th>{{ $c[1] }}</th>@endforeach @if(!empty($t['link']))<th></th>@endif</tr></thead>
                <tbody>
                @forelse($trows as $row)
                    <tr>
                        @foreach($t['columns'] as $c)@php $cell = isset($c['value']) ? $c['value']($row) : data_get($row, $c[0]); @endphp<td>@if($cell instanceof \App\Portal\Detail\Link)@include('portal.detail.link', ['link' => $cell])@else{!! $fmt($cell, $c[2] ?? 'text') !!}@endif</td>@endforeach
                        @if(!empty($t['link']))<td class="text-right">@if($href = $t['link']($row))<a href="{{ $href }}" class="p-btn-default p-btn-sm">Xem</a>@endif</td>@endif
                    </tr>
                @empty
                    @include('portal.partials.empty', ['colspan' => 99, 'title' => 'Chưa có', 'compact' => true])
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
