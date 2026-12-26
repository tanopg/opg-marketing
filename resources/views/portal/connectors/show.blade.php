@extends('portal.layout', ['title' => $c->name, 'breadcrumbs' => ['Kết nối' => route($portal.'.connectors.index'), $c->name => null], 'portal' => $portal])

@php $r = fn ($name, $params = []) => route($portal.'.connectors.'.$name, $params); @endphp

@section('content')
@if(session('warning'))<div class="p-card px-4 py-3 mb-3 text-[13px] text-danger break-all">{{ session('warning') }}</div>@endif

<div class="p-card p-4 mb-3 flex flex-wrap items-center gap-2 text-[13px]">
    <span class="{{ $driver->color() }}">{!! \App\Support\BrandIcon::img($c->provider, 14) !!}{{ $driver->label() }}</span>
    @include('portal.connectors.partials.status', ['c' => $c])
    @if($c->store_id)<a href="{{ route('portal.crud.show', ['admin', 'stores', $c->store_id]) }}" class="text-brand hover:underline">{{ $c->store?->name }}</a>@endif
    <span class="text-muted">{{ $c->store_id ? '' : 'Dùng chung' }}@if($c->external_id) · <span class="font-mono">{{ $c->external_id }}</span>@endif</span>
    @if($c->token_expires_at)<span class="text-xs {{ $c->refresh_expires_at?->isPast() ? 'text-danger' : 'text-muted' }}">Token hết hạn {{ $c->token_expires_at->format('d/m H:i') }}@if($c->refresh_expires_at) · uỷ quyền lại trước {{ $c->refresh_expires_at->format('d/m/Y') }}@endif</span>@endif
    <span class="ml-auto flex flex-wrap gap-2">
        <form method="POST" action="{{ $r('test', $c) }}">@csrf<button class="p-btn-ghost h-8">Kiểm tra kết nối</button></form>
        <form method="POST" action="{{ $r('toggle', $c) }}">@csrf<button class="p-btn-ghost h-8">{{ $c->status === 'paused' ? 'Chạy lại' : 'Tạm dừng' }}</button></form>
        <form method="POST" action="{{ $r('destroy', $c) }}" onsubmit="return confirm('Xoá kết nối {{ $c->name }}? Nhật ký của kết nối cũng bị xoá.')">@csrf @method('DELETE')<button class="p-btn-ghost h-8 text-danger">Xoá</button></form>
    </span>
    @if($c->last_error)<p class="w-full text-xs text-danger break-all">Lỗi gần nhất: {{ $c->last_error }}</p>@endif
</div>

<div class="p-card mb-3 px-2 flex flex-wrap gap-1 text-[13px]">
    @foreach($tabs as $key => $label)
        <a href="{{ $r('show', [$c, 'tab' => $key]) }}" class="px-3 py-2.5 border-b-2 {{ $tab === $key ? 'border-brand text-brand font-semibold' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}</a>
    @endforeach
</div>

@if($error)
    <div class="p-card p-5 text-[13px] text-danger break-all">Không đọc được dữ liệu: {{ $error }}</div>
@elseif($tab === 'overview')
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
        @include('portal.partials.stat', ['label' => 'Chạy gần nhất', 'value' => $c->last_run_at?->format('d/m H:i') ?? '—', 'sub' => e(collect($c->last_result ?? [])->map(fn ($v, $k) => $k.': '.(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v))->join(' · '))])
    </div>

    @if($driver->streams())
        <div class="p-card p-4 mb-3 flex flex-wrap items-center gap-2 text-[13px]">
            <span class="font-semibold mr-2">Đồng bộ ngay</span>
            @foreach(['all' => 'Tất cả'] + $driver->streams() as $s => $lbl)
                <form method="POST" action="{{ $r('sync', $c) }}">@csrf<input type="hidden" name="stream" value="{{ $s }}"><button class="{{ $s === 'all' ? 'p-btn-primary' : 'p-btn-ghost' }} h-8">{{ $lbl }}</button></form>
            @endforeach
            <span class="text-xs text-muted ml-auto">Tự chạy mỗi sáng khi kết nối đang chạy.</span>
        </div>
    @endif

    @if($c->provider === 'tiktok_social')
        <div class="p-card mb-3 overflow-hidden text-[13px]">
            <div class="px-4 py-3 border-b border-line flex flex-wrap items-center gap-2"><span class="font-semibold">Kênh TikTok</span>
                <span class="text-xs text-muted">mỗi kênh đăng nhập TikTok 1 lần để cho phép app đọc số; uỷ quyền hết hạn sau 1 năm</span>
                <a href="{{ route('admin.connectors.tiktok.add', $c) }}" class="p-btn-primary h-8 ml-auto"><x-portal.icon name="plus" class="w-4 h-4"/>Thêm kênh TikTok</a></div>
            <table class="p-table w-full"><thead><tr><th class="text-left">Kênh</th><th class="text-left">Quyền</th><th class="text-left">Uỷ quyền tới</th><th></th></tr></thead><tbody>
            @forelse(\App\Connectors\Drivers\TikTokSocialDriver::accounts($c) as $oid => $acc)
                <tr><td>{!! \App\Support\BrandIcon::img('tiktok', 14) !!} <b>{{ '@'.($acc['username'] ?? '?') }}</b> <span class="text-muted">{{ $acc['display_name'] ?? '' }}</span></td>
                    <td class="text-xs text-muted max-w-[360px] break-all">{{ $acc['scope'] ?? '' }}</td>
                    <td class="text-xs whitespace-nowrap">{{ isset($acc['refresh_expires_at']) ? \Illuminate\Support\Carbon::parse($acc['refresh_expires_at'])->format('d/m/Y') : '—' }}</td>
                    <td class="text-right"><form method="POST" action="{{ route('admin.connectors.tiktok.remove', [$c, $oid]) }}" onsubmit="return confirm('Bỏ kênh này khỏi kết nối?')">@csrf @method('DELETE')<button class="text-xs text-danger">Bỏ</button></form></td></tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">Chưa có kênh. Bấm "Thêm kênh TikTok" → đăng nhập TikTok của kênh → Cho phép.</td></tr>
            @endforelse
            </tbody></table>
            <div class="px-4 py-3 border-t border-line text-xs text-muted">Redirect URL khai trên app (business-api.tiktok.com › My Apps › Basic Information › TikTok account holder redirect URL):
                <span class="font-mono text-ink select-all break-all">{{ \App\Support\Social\TikTokAccounts::redirectUri() }}</span></div>
        </div>
    @endif

    <form method="POST" action="{{ $r('update', $c) }}" class="p-card">@csrf @method('PUT')
        <div class="px-4 py-3 border-b border-line font-semibold">Cài đặt</div>
        <div class="p-4 grid md:grid-cols-2 gap-4 text-[13px]">
            <label class="grid gap-1"><span class="font-medium">Tên kết nối</span><input name="name" value="{{ old('name', $c->name) }}" class="p-input h-9" required maxlength="120"></label>
                <label class="grid gap-1"><span class="font-medium">Shop</span>
                    <select name="store_id" class="p-input h-9"><option value="">— Dùng chung —</option>
                        @foreach($stores as $id => $n)<option value="{{ $id }}" @selected($c->store_id == $id)>{{ $n }}</option>@endforeach</select></label>
            @foreach($settingFields as $f)
                @if(($f['type'] ?? '') === 'checkbox')
                <label class="flex items-start gap-2 self-center"><input type="hidden" name="settings[{{ $f['key'] }}]" value="0">
                    <input type="checkbox" name="settings[{{ $f['key'] }}]" value="1" class="mt-0.5" @checked($c->flag($f['key']))>
                    <span><span class="font-medium">{{ $f['label'] }}</span>@isset($f['help'])<span class="block text-xs text-muted">{{ $f['help'] }}</span>@endisset</span></label>
                @continue
                @endif
                <label class="grid gap-1"><span class="font-medium">{{ $f['label'] }}</span>
                    @if(is_array($f['options']))
                        <select name="settings[{{ $f['key'] }}]" class="p-input h-9">
                            @foreach($f['options'] as $k => $l)<option value="{{ $k }}" @selected((string) $c->setting($f['key']) === (string) $k)>{{ $l }}</option>@endforeach</select>
                    @else
                        <input name="settings[{{ $f['key'] }}]" type="{{ ($f['type'] ?? '') === 'number' ? 'number' : 'text' }}" value="{{ $c->setting($f['key']) }}" class="p-input h-9">
                    @endif
                    @isset($f['help'])<span class="text-xs text-muted">{{ $f['help'] }}</span>@endisset</label>
            @endforeach
        </div>
        @if($driver->credentialFields())
            <div class="px-4 pt-1 pb-4 grid md:grid-cols-2 gap-4 text-[13px] border-t border-line">
                <p class="md:col-span-2 pt-3 text-xs text-muted">Khoá kết nối. Ô bí mật để trống = giữ giá trị đang lưu (đã mã hoá).</p>
                @foreach($driver->credentialFields() as $f)
                    <label class="grid gap-1"><span class="font-medium">{{ $f['label'] }}</span>
                        @if(! empty($f['secret']))
                            <input name="cred[{{ $f['key'] }}]" type="password" placeholder="{{ $c->cred($f['key']) ? '•••••••• đã lưu' : 'chưa có' }}" class="p-input h-9 font-mono" autocomplete="new-password">
                        @else
                            <input name="cred[{{ $f['key'] }}]" value="{{ old('cred.'.$f['key'], $c->cred($f['key'])) }}" class="p-input h-9 font-mono">
                        @endif
                        @isset($f['help'])<span class="text-xs text-muted">{{ $f['help'] }}</span>@endisset</label>
                @endforeach
            </div>
        @endif
        <div class="px-4 py-3 border-t border-line"><button class="p-btn-primary h-9">Lưu cài đặt</button></div>
    </form>

@elseif($tab === 'logs')
    <div class="p-card"><div class="px-4 py-3 border-b border-line flex gap-2 text-[13px]">
        <a href="{{ $r('show', [$c, 'tab' => 'logs']) }}" class="{{ empty($q['level']) ? 'text-brand font-semibold' : 'text-muted' }}">Tất cả</a>
        <a href="{{ $r('show', [$c, 'tab' => 'logs', 'level' => 'error']) }}" class="{{ ($q['level'] ?? '') === 'error' ? 'text-brand font-semibold' : 'text-muted' }}">Chỉ lỗi</a>
        <span class="ml-auto text-xs text-muted">Giữ 30 ngày</span></div>
    <div class="overflow-x-auto"><table class="p-table"><thead><tr><th>Lúc</th><th>Việc</th><th>Mức</th><th>Nội dung</th></tr></thead><tbody>
    @forelse($rows as $l)
        <tr><td class="text-xs whitespace-nowrap">{{ $l->created_at?->format('d/m H:i:s') }}</td><td class="text-xs">{{ $l->operation }}</td>
            <td><span class="{{ $l->level === 'error' ? 'p-tag-red' : 'p-tag-gray' }}">{{ $l->level }}</span></td>
            <td class="text-xs break-all">{{ $l->message }}@if($l->context) <span class="text-muted">{{ json_encode($l->context, JSON_UNESCAPED_UNICODE) }}</span>@endif</td></tr>
    @empty @include('portal.partials.empty', ['colspan' => 4, 'title' => 'Chưa có nhật ký', 'compact' => true])@endforelse
    </tbody></table></div><div class="px-4 py-3">@include('portal.partials.pagination', ['paginator' => $rows])</div></div>

@endif
@endsection
