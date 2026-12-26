{{-- 1 liên kết App\Portal\Detail\Link (nhãn + href đều escape bằng {{ }}) --}}
@if($link->href)<a class="text-brand hover:underline" href="{{ $link->href }}"@if($link->external) target="_blank" rel="noopener"@endif>{{ $link->label }} ↗</a>@else{{ $link->label }}@endif
