<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/** Tài khoản đăng nhập cổng quản trị (role = admin); quyền theo vai trò Spatie, xem App\Auth\Permissions */
class User extends Authenticatable
{
    use Concerns\Audited;
    use HasRoles, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'avatar_url', 'must_change_password', 'password_changed_at'];
    protected $hidden = ['password', 'remember_token'];
    protected $attributes = ['role' => 'admin', 'is_active' => true, 'must_change_password' => false];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean', 'password_changed_at' => 'datetime'];
    }

    public function notifications()
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
}
