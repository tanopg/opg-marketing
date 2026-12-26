<?php

namespace App\Auth;

use App\Models\User;
use Spatie\Permission\Models\{Permission, Role};
use Spatie\Permission\PermissionRegistrar;

/**
 * Danh mục quyền cổng Quản trị (nguồn sự thật nằm trong code, DB chỉ là bản sao để gán vai trò).
 * Mã "<nhóm>.<hành động>"; quản trị cấp cao có mọi quyền qua Gate::before (AppServiceProvider).
 */
final class Permissions
{
    public const SUPER = 'super-admin';

    /** mã quyền => [nhóm, mô tả] */
    public const CATALOG = [
        'marketing.manage' => ['Marketing', 'Content Hub, Marketing, Media'],
        'kol.manage' => ['Booking KOL', 'Booking KOL TikTok, shop TikTok, danh bạ KOL'],
        'products.manage' => ['Dữ liệu chung', 'Sản phẩm & thương hiệu'],
        'stores.manage' => ['Dữ liệu chung', 'Công ty (kể cả API key riêng) & gian hàng'],
        'connectors.manage' => ['Hệ thống', 'Kết nối (Marketing, Facebook / Instagram, kênh TikTok)'],
        'users.manage' => ['Hệ thống', 'Người dùng'],
        'roles.manage' => ['Hệ thống', 'Vai trò & phân quyền'],
        'audit.view' => ['Hệ thống', 'Xem nhật ký hoạt động (mọi thay đổi dữ liệu, đăng nhập)'],
    ];

    /** Vai trò mặc định => quyền ('*' = mọi quyền, xử lý ở Gate::before) */
    public const ROLES = [
        self::SUPER => ['label' => 'Quản trị cấp cao', 'permissions' => ['*']],
        'manager' => ['label' => 'Quản lý', 'permissions' => ['marketing.manage', 'kol.manage', 'products.manage', 'stores.manage', 'connectors.manage', 'audit.view']],
        'marketing' => ['label' => 'Marketing', 'permissions' => ['marketing.manage', 'products.manage']],
        'booking' => ['label' => 'Booking KOL', 'permissions' => ['kol.manage']],
    ];

    /** Màn CRUD => quyền cần có */
    public const ADMIN_RESOURCES = [
        'kol-directory' => 'kol.manage', 'kol-shops' => 'kol.manage', 'products' => 'products.manage', 'brands' => 'products.manage',
        'companies' => 'stores.manage', 'stores' => 'stores.manage', 'users' => 'users.manage', 'roles' => 'roles.manage',
        'ai-usage' => 'marketing.manage', 'activity-log' => 'audit.view',
    ];

    /** Trang không qua CRUD: tiền tố tên route => quyền (khớp đúng tên hoặc "tiền tố.") */
    public const ADMIN_ROUTES = [
        'admin.hub' => 'marketing.manage', 'admin.mkt' => 'marketing.manage', 'admin.media' => 'marketing.manage',
        'admin.kolb' => 'kol.manage', 'admin.kol-import' => 'kol.manage',
        'admin.connectors' => 'connectors.manage', 'admin.company-settings' => 'stores.manage', 'admin.company-api-key' => 'stores.manage',
    ];

    public static function forResource(string $key): string
    {
        return self::ADMIN_RESOURCES[$key] ?? self::SUPER; // màn mới chưa khai báo → chỉ quản trị cấp cao
    }

    public static function forRoute(?string $name): string
    {
        foreach (self::ADMIN_ROUTES as $prefix => $perm) if ($name === $prefix || str_starts_with((string) $name, $prefix.'.')) return $perm;

        return self::SUPER; // route mới chưa khai báo → chỉ quản trị cấp cao
    }

    /** Đồng bộ danh mục + vai trò mặc định vào DB (chạy lại được). Vai trò đã sửa tay giữ nguyên quyền, trừ khi $resetDefaults. */
    public static function sync(bool $resetDefaults = false): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(self::CATALOG) as $code) Permission::findOrCreate($code, 'web');
        Permission::where('guard_name', 'web')->whereNotIn('name', array_keys(self::CATALOG))->delete();
        foreach (self::ROLES as $name => $def) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            $fresh = ! $role;
            $role ??= Role::create(['name' => $name, 'guard_name' => 'web']);
            if (($fresh || $resetDefaults) && $def['permissions'] !== ['*']) $role->syncPermissions($def['permissions']);
            if (! $role->label) $role->forceFill(['label' => $def['label']])->save();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function roleLabel(string $name): string
    {
        return self::ROLES[$name]['label'] ?? $name;
    }

    public static function isSuper(User $u): bool
    {
        return $u->role === 'admin' && $u->hasRole(self::SUPER);
    }
}
