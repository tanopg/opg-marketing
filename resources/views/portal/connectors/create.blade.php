@extends('portal.layout', ['title' => 'Thêm kết nối '.$driver->label(), 'breadcrumbs' => ['Kết nối' => route($portal.'.connectors.index'), 'Thêm '.$driver->label() => null], 'portal' => $portal])

@section('content')
<form method="POST" action="{{ route($portal.'.connectors.store') }}" class="p-card max-w-2xl">@csrf
    <input type="hidden" name="provider" value="{{ $driver->key() }}">
    <div class="px-4 py-3 border-b border-line flex items-center gap-2"><span class="{{ $driver->color() }}">{{ $driver->label() }}</span><span class="text-[13px] text-muted">{{ $driver->description() }}</span></div>
    <div class="p-4 grid gap-4 text-[13px]">
        <label class="grid gap-1"><span class="font-medium">Tên kết nối</span><input name="name" value="{{ old('name', $driver->label()) }}" class="p-input h-9" required maxlength="120"></label>
            <label class="grid gap-1"><span class="font-medium">Shop</span>
                <select name="store_id" class="p-input h-9"><option value="">— Dùng chung (không gắn shop) —</option>
                    @foreach($stores as $id => $n)<option value="{{ $id }}" @selected(old('store_id', $storeId) == $id)>{{ $n }}</option>@endforeach</select></label>
        @foreach($driver->credentialFields() as $f)
            <label class="grid gap-1"><span class="font-medium">{{ $f['label'] }}@if(! empty($f['required'])) <span class="text-danger">*</span>@endif</span>
                <input name="cred[{{ $f['key'] }}]" type="{{ ! empty($f['secret']) ? 'password' : 'text' }}" value="{{ ! empty($f['secret']) ? '' : old('cred.'.$f['key']) }}" class="p-input h-9 font-mono" autocomplete="off" @required(! empty($f['required']))>
                @isset($f['help'])<span class="text-xs text-muted">{{ $f['help'] }}</span>@endisset</label>
        @endforeach
    </div>
    <div class="px-4 py-3 border-t border-line flex gap-2"><button class="p-btn-primary h-9">Lưu và kết nối thử</button><a href="{{ route($portal.'.connectors.index') }}" class="p-btn-ghost h-9">Huỷ</a></div>
</form>
@endsection
