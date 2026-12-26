<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Chặn leo thang quyền khi gán vai trò / sửa vai trò (mẫu Saleor: chỉ cấp được quyền mình đang có;
 * Keycloak/Filament Shield: super-admin chỉ do super-admin cấp, không tự sửa quyền của mình, không bỏ super-admin cuối cùng).
 */
final class RoleGuard
{
    /** Quyền $actor được phép cấp cho người khác */
    public static function grantable(User $actor): array
    {
        $all = array_keys(Permissions::CATALOG);

        return Permissions::isSuper($actor) ? $all : array_values(array_intersect($all, $actor->getAllPermissions()->pluck('name')->all()));
    }

    public static function assertPermissions(User $actor, array $perms): void
    {
        $over = array_diff($perms, self::grantable($actor));
        if ($over) throw ValidationException::withMessages(['permissions' => 'Không thể cấp quyền bạn không có: '.implode(', ', $over).'.']);
    }

    public static function canAssign(User $actor, Role $role): bool
    {
        if ($role->name === Permissions::SUPER) return Permissions::isSuper($actor);

        return ! array_diff($role->permissions->pluck('name')->all(), self::grantable($actor));
    }

    /** Gán vai trò admin cho $target (đã kiểm leo thang); $names rỗng = gỡ hết */
    public static function syncRoles(User $actor, User $target, array $names): void
    {
        $target->syncRoles(self::check($actor, $target, $names));
    }

    /** Kiểm leo thang trước khi lưu; trả về danh sách Role hợp lệ. $target null = tài khoản mới */
    public static function check(User $actor, ?User $target, array $names): \Illuminate\Support\Collection
    {
        $names = array_values(array_unique(array_filter($names)));
        $current = $target?->exists ? $target->getRoleNames()->all() : [];
        if ($target && $actor->is($target) && array_diff($current, $names) + array_diff($names, $current)) {
            throw ValidationException::withMessages(['admin_roles' => 'Không thể tự đổi vai trò của chính mình.']);
        }
        $roles = Role::with('permissions')->whereIn('name', $names)->where('guard_name', 'web')->get();
        foreach ($roles as $role) {
            if (! in_array($role->name, $current, true) && ! self::canAssign($actor, $role)) {
                throw ValidationException::withMessages(['admin_roles' => 'Bạn không được gán vai trò "'.($role->label ?: $role->name).'".']);
            }
        }
        foreach (array_diff($current, $names) as $removed) {
            $r = Role::with('permissions')->where('name', $removed)->first();
            if ($r && ! self::canAssign($actor, $r)) throw ValidationException::withMessages(['admin_roles' => 'Bạn không được gỡ vai trò "'.($r->label ?: $r->name).'".']);
        }
        if (in_array(Permissions::SUPER, $current, true) && ! in_array(Permissions::SUPER, $names, true) && self::superCount() <= 1) {
            throw ValidationException::withMessages(['admin_roles' => 'Phải còn ít nhất một Quản trị cấp cao.']);
        }
        return $roles;
    }

    /** Được sửa tài khoản $target không: mọi vai trò của nó phải nằm trong quyền $actor cấp được (chống chiếm tài khoản quyền cao hơn) */
    public static function canManageUser(User $actor, User $target): bool
    {
        if (Permissions::isSuper($actor)) return true;

        return $target->roles()->with('permissions')->get()->every(fn (Role $r) => self::canAssign($actor, $r));
    }

    public static function superCount(): int
    {
        return User::role(Permissions::SUPER)->where('role', 'admin')->count();
    }
}
