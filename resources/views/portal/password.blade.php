@php $label = \App\Portal\Menu::roleLabel($portal); @endphp
<!DOCTYPE html>
<html lang="vi"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>Đổi mật khẩu · {{ $label }} · {{ config('opg.site.name') }}</title>@vite(['resources/css/portal.css', 'resources/js/portal.js'])@include('partials.brand-head')</head>
<body class="min-h-screen bg-navy/90 flex items-center justify-center p-4">
    {{-- hộp thoại "Đổi mật khẩu lần đầu" không đóng được --}}
    <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
        <h2 class="text-xl font-bold">{{ $forced ? 'Đổi mật khẩu lần đầu' : 'Đổi mật khẩu' }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $forced ? 'Bạn đang dùng mật khẩu tạm do quản trị cấp. Vui lòng đặt mật khẩu mới để tiếp tục.' : $label }}</p>
        @if($errors->any())<div class="mt-4 rounded-md bg-red-50 text-red-700 text-sm px-3 py-2">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
        <form method="POST" action="{{ route('portal.password.update', $portal) }}" class="mt-4 space-y-4">@csrf
            <div><label class="p-label">{{ $forced ? 'Mật khẩu tạm' : 'Mật khẩu hiện tại' }}</label><input type="password" name="current_password" required autofocus class="p-input h-10" autocomplete="current-password"></div>
            <div><label class="p-label">Mật khẩu mới</label><input type="password" name="password" required minlength="8" class="p-input h-10" autocomplete="new-password">
                <p class="mt-1 text-xs text-muted">Tối thiểu 8 ký tự, gồm chữ, số và ký tự đặc biệt (@$!%*#?&).</p></div>
            <div><label class="p-label">Nhập lại mật khẩu mới</label><input type="password" name="password_confirmation" required class="p-input h-10" autocomplete="new-password"></div>
            <button class="p-btn-primary w-full h-10">Lưu mật khẩu mới</button>
        </form>
        <form method="POST" action="{{ route('portal.logout', $portal) }}" class="mt-3 text-center">@csrf<button class="text-sm text-muted hover:text-brand">Đăng xuất</button></form>
    </div>
</body></html>
