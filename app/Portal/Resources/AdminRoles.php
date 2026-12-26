<?php

namespace App\Portal\Resources;

use App\Auth\{Permissions, RoleGuard};
use App\Portal\Resource;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Validation\{Rule, ValidationException};
use Spatie\Permission\Models\Role;

/** Vai trò cổng Quản trị: tick quyền theo nhóm; chỉ cấp được quyền mình có; super-admin cố định mọi quyền */
class AdminRoles extends Resource
{
    public string $title = 'Vai Trò & Phân Quyền';
    public string $singular = 'vai trò';
    public string $model = Role::class;
    public string $defaultSort = 'id';
    public array $with = ['permissions'];

    public function query(): Builder
    {
        return Role::query()->where('guard_name', 'web')->withCount('users');
    }

    public function columns(): array
    {
        return [['label', 'Vai trò', 'text', 'class' => 'font-semibold', 'value' => fn ($r) => $r->label ?: $r->name], ['name', 'Mã'],
            ['perms', 'Quyền', 'text', 'value' => fn ($r) => $r->name === Permissions::SUPER ? 'Toàn quyền' : $r->permissions->count().' / '.count(Permissions::CATALOG)],
            ['users_count', 'Số tài khoản'], ['description', 'Ghi chú']];
    }

    public function fields(?Model $r): array
    {
        $super = $r?->name === Permissions::SUPER;
        $grantable = RoleGuard::grantable($this->user());

        return [['label', 'Tên vai trò', 'text', 'required' => true], ['name', 'Mã', 'text', 'required' => true, 'help' => 'Chữ thường, không dấu (vd: booking-kol)'],
            ['description', 'Ghi chú', 'text', 'span' => 2],
            ['permissions', $super ? 'Quyền (Quản trị cấp cao luôn có toàn quyền)' : 'Quyền', 'checkboxes', 'span' => 2,
                'options' => collect(Permissions::CATALOG)->map(fn ($d) => $d[1])->all(), 'groups' => collect(Permissions::CATALOG)->map(fn ($d) => $d[0])->all(),
                'locked' => $super ? array_keys(Permissions::CATALOG) : array_values(array_diff(array_keys(Permissions::CATALOG), $grantable)),
                'value' => $super ? array_keys(Permissions::CATALOG) : old('permissions', $r?->permissions->pluck('name')->all() ?? [])]];
    }

    public function rules(?Model $r): array
    {
        return ['label' => 'required|string|max:80', 'description' => 'nullable|string|max:255',
            'name' => ['required', 'regex:/^[a-z0-9-]+$/', 'max:40', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($r?->id)],
            'permissions' => 'nullable|array', 'permissions.*' => ['nullable', Rule::in(array_keys(Permissions::CATALOG))]];
    }

    public function prepare(array $d, ?Model $r): array
    {
        if ($r?->name === Permissions::SUPER && $d['name'] !== Permissions::SUPER) throw ValidationException::withMessages(['name' => 'Không đổi mã vai trò Quản trị cấp cao.']);
        if ($r && $r->name !== Permissions::SUPER && ! RoleGuard::canAssign($this->user(), $r)) throw ValidationException::withMessages(['permissions' => 'Vai trò này có quyền bạn không có, không sửa được.']);
        if ($r && $this->user()->hasRole($r->name) && ! Permissions::isSuper($this->user())) throw ValidationException::withMessages(['permissions' => 'Không sửa vai trò bạn đang giữ.']);
        $perms = array_values(array_filter($d['permissions'] ?? []));
        if ($r?->name !== Permissions::SUPER) RoleGuard::assertPermissions($this->user(), $perms);
        $this->pending = $perms;
        $this->before = $r ? ['label' => $r->label, 'name' => $r->name, 'description' => $r->description, 'permissions' => $r->permissions->pluck('name')->sort()->values()->all()] : [];
        unset($d['permissions']);
        $d['guard_name'] = 'web';

        return $d;
    }

    private array $pending = [];
    private array $before = [];

    public function afterSave(Model $record, array $data, bool $created): void
    {
        if ($record->name !== Permissions::SUPER) $record->syncPermissions($this->pending);
        // nhật ký hoạt động (Role là model của gói spatie/permission, không gắn Audited) — ghi tay cũ → mới, quyền theo mô tả
        $after = ['label' => $record->label, 'name' => $record->name, 'description' => $record->description, 'permissions' => $record->load('permissions')->permissions->pluck('name')->sort()->values()->all()];
        $label = fn ($ps) => implode(', ', array_map(fn ($p) => Permissions::CATALOG[$p][1] ?? $p, $ps)) ?: '(không quyền)';
        $old = $new = [];
        foreach ($after as $k => $v) {
            if (($this->before[$k] ?? null) === $v) continue;
            $old[$k] = $k === 'permissions' ? (isset($this->before[$k]) ? $label($this->before[$k]) : null) : ($this->before[$k] ?? null);
            $new[$k] = $k === 'permissions' ? $label($v) : $v;
        }
        if ($old || $new) {
            $added = array_diff($after['permissions'], $this->before['permissions'] ?? []);
            $removed = array_diff($this->before['permissions'] ?? [], $after['permissions']);
            \App\Support\Audit::log(($created ? 'Tạo vai trò ' : 'Sửa vai trò ').($record->label ?: $record->name).($added ? ' · thêm quyền: '.$label($added) : '').($removed ? ' · bỏ quyền: '.$label($removed) : ''),
                $record, $created ? [] : $old, $new, $created ? 'created' : 'roles', 'roles');
        }
    }

    public function actions(): array
    {
        return ['remove' => ['Xoá', 'danger', 'confirm' => 'Xoá vai trò này?',
            'visible' => fn ($r) => $r->name !== Permissions::SUPER && ! $r->users_count && RoleGuard::canAssign($this->user(), $r),
            'handle' => function ($r) {
                abort_if($r->users()->exists(), 422, 'Vai trò còn tài khoản.');
                $r->delete();
                \App\Support\Audit::log('Xoá vai trò '.($r->label ?: $r->name), $r, ['name' => $r->name, 'label' => $r->label], [], 'deleted', 'roles');

                return 'Đã xoá vai trò.';
            }]];
    }
}
