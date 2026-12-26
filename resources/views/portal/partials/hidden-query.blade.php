{{-- Giữ tham số URL hiện tại (kể cả mảng như cf[cột][]) thành input ẩn. Biến: $except (mảng khoá bỏ qua) hoặc $only (chỉ giữ các khoá này) --}}
@foreach(array_filter(explode('&', http_build_query(isset($only) ? request()->only($only) : request()->except($except ?? [])))) as $pair)
    @php [$hk, $hv] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']); @endphp
    <input type="hidden" name="{{ $hk }}" value="{{ $hv }}">
@endforeach
