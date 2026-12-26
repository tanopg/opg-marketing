<?php

namespace App\Models\Kol;

use App\Models\Company;
use App\Models\Concerns\Audited;
use App\Models\Connector;
use App\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Booking KOL : 1 shop TikTok của module Booking KOL — ghép kết nối / gian hàng / công ty hệ thống theo shop id.
 * Bước 2: khoá app, token TikTok Shop / Ads lưu MÃ HOÁ (cast encrypted), ẩn khỏi toArray / nhật ký; `live` = hệ thống giữ token và chạy đồng bộ.
 */
class KolShop extends Model
{
    use Audited;

    public array $auditExcept = ['imported_at', 'ads_synced_at', 'token_expires_at', 'refresh_expires_at', 'token_refreshed_at', 'scope_checked_at'];
    protected $guarded = ['id'];
    protected $hidden = ['app_key', 'app_secret', 'tokens', 'shop_cipher', 'ads_tokens', 'ads_app'];
    protected $casts = ['granted_scopes' => 'array', 'scoring' => 'array', 'guardrails' => 'array', 'sensitive_words' => 'array', 'seller_contact' => 'array',
        'ads_advertisers' => 'array', 'connected_at' => 'datetime', 'first_connected_at' => 'datetime', 'webhook_registered_at' => 'datetime',
        'ads_connected_at' => 'datetime', 'ads_synced_at' => 'datetime', 'imported_at' => 'datetime',
        'app_key' => 'encrypted', 'app_secret' => 'encrypted', 'tokens' => 'encrypted:array', 'shop_cipher' => 'encrypted', 'ads_tokens' => 'encrypted:array', 'ads_app' => 'encrypted:array',
        'token_expires_at' => 'datetime', 'refresh_expires_at' => 'datetime', 'token_refreshed_at' => 'datetime', 'scope_check' => 'array', 'scope_checked_at' => 'datetime',
        'credentials_at' => 'datetime', 'live' => 'bool', 'live_at' => 'datetime'];

    public const STATUSES = ['connected' => 'Đã kết nối', 'disconnected' => 'Chưa kết nối', 'error' => 'Lỗi'];

    public function connector(): BelongsTo { return $this->belongsTo(Connector::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creators(): HasMany { return $this->hasMany(KolCreator::class); }

    /** Tên hiện: brand (nếu có) · tên shop TikTok */
    public function label(): string { return $this->brand_name ?: ($this->store?->name ?: (string) $this->shop_name); }

    /** Có đủ khoá app + token để gọi API TikTok Shop */
    public function hasCredentials(): bool { return $this->app_key && $this->app_secret && ($this->tokens['access_token'] ?? null); }

    /** 4 ký tự cuối (đối chiếu, không lộ giá trị) */
    public static function last4(?string $v): string { return $v ? '…'.substr($v, -4) : '—'; }

    /** Shop hệ thống đang chạy thật (giữ token, đồng bộ theo lịch) */
    public function scopeLive($q) { return $q->where('live', true); }

    /** [id => nhãn] cho bộ lọc */
    public static function options(): array
    {
        return self::with('store:id,name')->orderByRaw('coalesce(position, 0)')->orderBy('id')->get()->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all();
    }
}
