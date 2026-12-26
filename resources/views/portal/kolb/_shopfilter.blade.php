<form method="GET" class="flex items-center gap-2">
    @foreach(request()->except(['shop', 'page', 'c']) as $k => $v)@if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <label class="text-muted">Shop</label>
    <select name="shop" class="p-input h-9 min-w-[180px]" onchange="this.form.submit()">@if($pr === 'admin')<option value="">Tất cả shop</option>@endif
        @foreach($shops as $id => $label)<option value="{{ $id }}" @selected($shop == $id)>{{ $label }}{{ in_array($id, $liveShops ?? []) ? '' : ' (chỉ xem)' }}</option>@endforeach</select>
</form>
