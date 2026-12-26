<?php

namespace App\Portal\Resources;

use App\Auth\{Permissions, RoleGuard};
use App\Models\User;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\{Rule, ValidationException};
use Spatie\Permission\Models\Role;

/** Tài khoản cổng quản trị; quyền theo vai trò (AdminRoles) */
class AdminUsers extends Resource
{
    public string $title = 'Người Dùng';
    public string $singular = 'người dùng';
    public string $model = User::class;
    public array $forceFill = ['is_active'];
    public array $with = ['roles'];

    public function columns(): array
    {
        return [['name', 'Họ tên'], ['email', 'Email'], ['phone', 'SĐT'],
            ['admin_roles', 'Vai trò', 'text', 'sortable' => false, 'filterable' => false, 'value' => fn ($r) => $r->roles->map(fn ($x) => $x->label ?: $x->name)->implode(', ') ?: '—'],
            ['is_active', 'Hoạt động', 'bool'], ['created_at', 'Ngày tạo', 'date']];
    }

    public function fields(?Model $r): array
    {
        return [['name', 'Họ tên', 'text', 'required' => true], ['phone', 'Số điện thoại', 'text'], ['email', 'Email', 'email', 'required' => true],
            ['password', $r ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu', 'password', 'required' => ! $r, 'help' => 'Tối thiểu 8 ký tự'],
            ['is_active', 'Đang hoạt động (tắt = không đăng nhập được)', 'toggle', 'default' => true],
            ['must_change_password', 'Bắt đổi mật khẩu ở lần đăng nhập tới', 'toggle'],
            ...($this->user()->can('roles.manage') ? [['admin_roles', 'Vai trò', 'checkboxes', 'span' => 2,
                'options' => Role::where('guard_name', 'web')->orderBy('id')->get()->mapWithKeys(fn ($x) => [$x->name => $x->label ?: $x->name])->all(),
                'locked' => Role::with('permissions')->where('guard_name', 'web')->get()->reject(fn ($x) => RoleGuard::canAssign($this->user(), $x))->pluck('name')->all(),
                'value' => old('admin_roles', $r?->getRoleNames()->all() ?? [])]] : [])];
    }

    public function rules(?Model $r): array
    {
        return ['name' => 'required|string|max:120', 'phone' => ['nullable', 'regex:/^0\d{9}$/', Rule::unique('users', 'phone')->ignore($r?->id)],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($r?->id)],
            'password' => [$r ? 'nullable' : 'required', 'string', 'min:8'], 'is_active' => 'boolean', 'must_change_password' => 'boolean',
            'admin_roles' => 'nullable|array', 'admin_roles.*' => 'nullable|string|exists:roles,name'];
    }

    public function filters(): array
    {
        return [['key' => 'q', 'label' => 'Tên / email / SĐT', 'type' => 'search', 'columns' => ['name', 'email', 'phone']],
            ['key' => 'is_active', 'label' => 'Hoạt động', 'type' => 'select', 'options' => ['1' => 'Đang hoạt động', '0' => 'Đã tắt']],
            ['key' => 'created', 'label' => 'Ngày tạo', 'type' => 'date_range']];
    }

    public function detail(Model $r): array
    {
        return [['title' => 'Hồ sơ', 'cols' => true, 'fields' => [['Họ tên', $r->name], ['Email', $r->email], ['SĐT', $r->phone], ['Đang hoạt động', $r->is_active, 'bool'],
            ['Vai trò', $r->roles->map(fn ($x) => $x->label ?: $x->name)->implode(', ') ?: '—'], ['Đổi mật khẩu lúc', $r->password_changed_at, 'datetime']]]];
    }

    public function prepare(array $d, ?Model $r): array
    {
        // Chỉ Quản trị cấp cao được sửa tài khoản Quản trị cấp cao (chống chiếm quyền qua đổi mật khẩu / email)
        if ($r && ! $r->is($this->user()) && ! RoleGuard::canManageUser($this->user(), $r)) throw ValidationException::withMessages(['email' => 'Tài khoản này có quyền cao hơn bạn, không sửa được.']);
        if ($r?->is($this->user()) && array_key_exists('is_active', $d) && ! $d['is_active']) throw ValidationException::withMessages(['is_active' => 'Không thể tự ngừng hoạt động tài khoản của mình.']);
        $this->rolesInput = array_key_exists('admin_roles', $d) ? array_values(array_filter($d['admin_roles'] ?? [])) : null;
        unset($d['admin_roles']);
        if ($this->rolesInput !== null && $this->user()->can('roles.manage')) RoleGuard::check($this->user(), $r, $this->rolesInput);
        else $this->rolesInput = null;
        if (empty($d['password'])) unset($d['password']);

        return $d;
    }

    private ?array $rolesInput = null;

    public function afterSave(Model $record, array $data, bool $created): void
    {
        if ($this->rolesInput !== null) {
            $before = $created ? [] : $record->roles()->pluck('name')->sort()->values()->all();
            $record->syncRoles(RoleGuard::check($this->user(), $record, $this->rolesInput));
            $after = $record->roles()->pluck('name')->sort()->values()->all();
            if ($before !== $after) { // nhật ký hoạt động: gán / gỡ vai trò
                $names = fn ($rs) => implode(', ', array_map(fn ($n) => Permissions::roleLabel($n), $rs)) ?: '(không)';
                \App\Support\Audit::log('Đổi vai trò của '.$record->name.': '.$names($before).' → '.$names($after), $record, ['admin_roles' => $names($before)], ['admin_roles' => $names($after)], 'roles', 'roles');
            }
        }
    }
}
