@php
    $label = \App\Portal\Menu::roleLabel($portal);
    $points = ['Content Hub, đăng bài đa kênh', 'Báo cáo Facebook, Instagram, TikTok', 'Booking KOL TikTok: tìm, mời, gửi mẫu, đo hiệu quả'];
@endphp
<!DOCTYPE html>
<html lang="vi"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
<title>Đăng nhập · {{ $label }} · {{ config('opg.site.name') }}</title>@vite(['resources/css/portal.css', 'resources/js/portal.js'])@include('partials.brand-head')</head>
<body class="min-h-screen grid lg:grid-cols-[1fr_540px] bg-white">
    <div class="hidden lg:flex flex-col justify-between text-white p-12 relative overflow-hidden" style="background: linear-gradient(140deg,#0f1b2d 0%,#0f3f6b 45%,#1070B6 80%,#3a8fd9 100%)">
        <div class="absolute -right-28 -bottom-28 w-[420px] h-[420px] rounded-full bg-white/[.06]"></div>
        <div class="absolute right-24 top-24 w-40 h-40 rounded-full bg-accent/20 blur-2xl"></div>
        <div class="absolute -left-20 top-1/3 w-72 h-72 rounded-full border border-white/10"></div>
        <div class="relative flex items-center gap-3"><span class="p-side-logo !w-11 !h-11 !rounded-xl !text-[16px]">{{ config('opg.site.short_name') }}</span><span class="text-[18px] font-bold">{{ config('opg.site.name') }}</span></div>
        <div class="relative">
            <span class="inline-flex items-center gap-2 h-7 px-3 rounded-full bg-accent text-[#1a1300] text-[12px] font-bold tracking-wide">MARKETING &amp; BOOKING KOL</span>
            <h1 class="mt-4 text-[44px] font-extrabold leading-[1.08] tracking-[-.02em]">{{ config('opg.site.name') }}</h1>
            <p class="mt-3 text-white/75 max-w-md text-[15px]">{{ config('opg.site.slogan') }}</p>
            <ul class="mt-7 space-y-2.5">
                @foreach($points as $pt)<li class="flex items-center gap-3 text-[14.5px]"><span class="grid place-items-center w-6 h-6 rounded-full bg-accent text-[#1a1300]"><x-portal.icon name="check" class="w-3.5 h-3.5"/></span>{{ $pt }}</li>@endforeach
            </ul>
        </div>
        <p class="relative text-xs text-white/60">© {{ date('Y') }} {{ config('opg.site.company') }}</p>
    </div>
    <div class="flex items-center justify-center p-8 bg-[radial-gradient(120%_80%_at_100%_0%,#EEF5FC_0%,#ffffff_55%)]">
        <form method="POST" action="{{ route('portal.login', $portal) }}" class="w-full max-w-sm space-y-4">@csrf
            <div class="flex items-center gap-2.5 lg:hidden"><span class="p-side-logo">{{ config('opg.site.short_name') }}</span><b>{{ config('opg.site.name') }}</b></div>
            <div>
                <span class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[12px] font-semibold bg-brand/10 text-brand">{{ $label }}</span>
                <h2 class="mt-3 text-[28px] font-extrabold tracking-[-.02em]">Đăng nhập</h2>
                <p class="mt-1 text-sm text-muted">Dùng email hoặc số điện thoại để vào {{ mb_strtolower($label) }}.</p>
            </div>
            @if($errors->any())<p class="rounded-[10px] border border-rose-200 bg-rose-50 text-rose-700 text-sm px-3 py-2">{{ $errors->first() }}</p>@endif
            <div><label class="p-label">Email / Số điện thoại</label><input name="login" value="{{ old('login') }}" required autofocus class="p-input h-11"></div>
            <div><label class="p-label">Mật khẩu</label><input type="password" name="password" required class="p-input h-11"></div>
            <div class="flex items-center justify-between text-sm"><label class="flex items-center gap-2"><input type="checkbox" name="remember" class="accent-brand"> Ghi nhớ</label></div>
            <button class="p-btn-primary w-full !h-11 text-[15px]">Đăng nhập</button>
            <p class="text-center text-[12.5px] text-muted pt-2">Cần hỗ trợ? Liên hệ quản trị {{ config('opg.site.name') }}.</p>
        </form>
    </div>
</body></html>
