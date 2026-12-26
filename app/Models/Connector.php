<?php

namespace App\Models;

use App\Connectors\Connectors;
use App\Connectors\Drivers\Driver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Kết nối của 1 shop tới hệ thống ngoài. store_id null = kết nối chung của hệ thống.
 * credentials: JSON mã hoá (token, secret); settings: cài đặt riêng kết nối (theo ô driver khai báo).
 */
class Connector extends Model
{
    use Concerns\Audited;

    /** Không ghi nhật ký các cột này (đổi liên tục, đã có sổ riêng) */
    public array $auditExcept = ['cursors', 'token_expires_at', 'refresh_expires_at'];

    public const STATUSES = ['active' => 'Đang chạy', 'paused' => 'Tạm dừng', 'error' => 'Lỗi'];

    protected $guarded = ['id'];
    protected $hidden = ['credentials'];
    protected $casts = ['credentials' => 'encrypted:array', 'settings' => 'array', 'cursors' => 'array', 'last_result' => 'array',
        'token_expires_at' => 'datetime', 'refresh_expires_at' => 'datetime', 'last_run_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (Connector $c) => $c->uuid ??= (string) Str::uuid());
    }

    public function store() { return $this->belongsTo(Store::class); }
    public function logs() { return $this->hasMany(ConnectorLog::class); }

    public function driver(): Driver
    {
        return Connectors::driver($this->provider);
    }

    public function cred(string $key, mixed $default = null): mixed
    {
        return ($this->credentials ?? [])[$key] ?? $default;
    }

    /** Cài đặt của kết nối, thiếu thì lấy mặc định driver khai báo */
    public function setting(string $key, mixed $default = null): mixed
    {
        $v = ($this->settings ?? [])[$key] ?? null;
        if ($v !== null && $v !== '') return $v;
        foreach ($this->driver()->settingFields() as $f) if ($f['key'] === $key) return $f['default'] ?? $default;

        return $default;
    }

    public function flag(string $key): bool
    {
        return in_array((string) $this->setting($key), ['1', 'on', 'true'], true);
    }

    public function cursor(string $stream): ?string
    {
        return ($this->cursors ?? [])[$stream] ?? null;
    }

    public function setCursor(string $stream, ?string $value): void
    {
        $this->forceFill(['cursors' => array_merge($this->cursors ?? [], [$stream => $value])])->save();
    }

    public function isActive(): bool { return $this->status !== 'paused'; }

    public function log(string $operation, string $message, string $level = 'info', array $context = []): void
    {
        $this->logs()->create(['operation' => $operation, 'level' => $level, 'message' => mb_substr($message, 0, 1000), 'context' => $context ?: null, 'created_at' => now()]);
    }
}
