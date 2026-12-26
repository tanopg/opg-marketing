@php
    $type = $col[2] ?? 'text';
    $v = $res->display($row, $col);
    $map = $col['map'] ?? null;
    $colors = $col['colors'] ?? [];
    // cột kênh / sàn / loại kết nối / hãng → logo thật trước nhãn (App\Support\BrandIcon; khoá lạ giữ như cũ)
    $brandCol = ! str_contains($col[0], '.') && preg_match('/(^|_)(channel|platform|provider|driver|system|carrier)$/', $col[0]);
    $brand = $brandCol ? \App\Support\BrandIcon::img(is_string($raw = $type === 'tag' ? data_get($row, $col[0]) : $v) ? $raw : null, 14) : '';
@endphp
@switch($type)
    @case('money') <span class="font-medium whitespace-nowrap tabular-nums">{{ $v === null ? '—' : number_format((int) $v, 0, ',', '.').' đ' }}</span> @break
    @case('date') <span class="whitespace-nowrap tabular-nums">{{ $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '—' }}</span> @break
    @case('datetime')
        @if($v)
            @php $dt = \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone')); $recent = $dt->gt(now()->subDays(7)) && $dt->lte(now()->addMinute()); @endphp
            {{-- trong 7 ngày: "5 phút trước"; cũ hơn: ngày giờ; rê chuột luôn thấy giờ chính xác --}}
            <time datetime="{{ $dt->toIso8601String() }}" title="{{ $dt->format('d-m-Y H:i:s') }}" class="whitespace-nowrap tabular-nums {{ $recent ? 'p-reltime' : '' }}">{{ $recent ? $dt->locale('vi')->diffForHumans() : $dt->format('d-m-Y H:i') }}</time>
        @else — @endif
        @break
    @case('bool') <span class="p-dot {{ $v ? 'p-dot-on' : 'p-dot-off' }}">{{ $v ? ($col['yes'] ?? 'Có') : ($col['no'] ?? 'Không') }}</span> @break
    @case('badge') @php $c = $colors[$v ?? ''] ?? 'gray'; @endphp<span class="p-tag-{{ $c }} whitespace-nowrap">{!! $brand !!}{{ $map[$v ?? ''] ?? $v ?? '—' }}</span> @break
    @case('tag') @if($v)<span class="p-tag-{{ $v[1] ?? 'gray' }} whitespace-nowrap">{!! $brand !!}{{ $v[0] }}</span>@else — @endif @break
    @case('image')
        @if($v)<img src="{{ $v }}" loading="lazy" class="p-thumb" alt="">@else<span class="p-thumb p-thumb-empty"><x-portal.icon name="image" class="w-4 h-4"/></span>@endif @break
    @case('percent') <span class="tabular-nums">{{ rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') }}%</span> @break
    @case('copy') <button type="button" onclick="copyText(@js($v))" class="text-brand hover:underline truncate max-w-[240px] inline-block align-middle" title="Sao chép">{{ $v }}</button> @break
    @case('links') @forelse((array) $v as [$label, $url])<div class="flex items-center gap-1.5 whitespace-nowrap"><span class="text-muted text-xs">{{ $label }}</span><button type="button" onclick="copyText(@js($url))" class="text-brand hover:underline text-xs" title="Sao chép">{{ $url }}</button></div>@empty — @endforelse @break
    @default
        {{-- cột chữ chứa mã (status / gateway / role…) chưa khai map → nhãn tiếng Việt + màu như trang chi tiết (App\Portal\Humanize) --}}
        @if(! $map && is_string($v) && $v !== '' && ! str_contains($col[0], '.') && preg_match('/(^|_)(status|state|gateway|payment_method|role|kind|type|channel|platform|outcome|condition|reason)$/', $col[0]) && ($enum = \App\Portal\Humanize::enum($res->model ?? null, $col[0], $v)))
            {!! \App\Portal\Humanize::pill($enum[0], $enum[1], $brand) !!} @break
        @endif
        @if(! $map && (is_int($v) || is_float($v)) && ! preg_match('/(^|_|\.)(id|code|phone|year|period)$/', $col[0]))
            {{-- số đếm / số lượng: định dạng vi-VN --}}
            <span class="tabular-nums {{ $col['class'] ?? '' }}">{{ number_format($v, is_float($v) && floor($v) != $v ? 2 : 0, ',', '.') }}</span>
        @else
            <span class="{{ $col['class'] ?? '' }}">{{ $map ? ($map[$v] ?? $v) : (is_scalar($v) || $v === null ? ($v ?? '—') : json_encode($v, JSON_UNESCAPED_UNICODE)) }}</span>
        @endif
@endswitch
