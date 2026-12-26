<?php

namespace Database\Seeders;

use App\Auth\Permissions;
use App\Models\{Company, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Dữ liệu khởi tạo (chạy lại được): quyền + vai trò, công ty gốc, 1 tài khoản quản trị cấp cao. Không có dữ liệu mẫu. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Permissions::sync();
        if (! Company::exists()) Company::create(['code' => 'ROOT', 'name' => config('opg.site.company') ?: config('opg.site.name')]);

        $email = env('ADMIN_EMAIL') ?: 'admin@example.com';
        if (User::where('email', $email)->exists()) return;
        $password = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false);
        $u = User::create(['name' => 'Quản trị', 'email' => $email, 'password' => $password, 'must_change_password' => true]);
        $u->assignRole(Permissions::SUPER);
        $this->command?->info('Tài khoản quản trị: '.$email.(env('ADMIN_PASSWORD') ? ' (mật khẩu lấy từ ADMIN_PASSWORD)' : ' / '.$password).' — hệ thống bắt đổi mật khẩu ở lần đăng nhập đầu');
    }
}
