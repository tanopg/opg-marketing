{{-- favicon + màu thương hiệu (Thiết lập sàn › Thương hiệu sàn) — đặt sau @vite để đè @theme --}}
@if(config('opg.site.favicon'))<link rel="icon" href="{{ config('opg.site.favicon') }}">@endif
{!! \App\Support\Brand::css() !!}
