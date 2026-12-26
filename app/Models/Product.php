<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sản phẩm rút gọn: chỉ các trường Marketing cần (tên, giá, mô tả, ảnh, link) — nguồn ảnh khi soạn bài và link theo dõi,
 * và để ghép với SP TikTok của Booking KOL.
 */
class Product extends Model
{
    use Concerns\Audited;

    protected $guarded = [];
    protected $casts = ['images' => 'array', 'is_active' => 'bool'];

    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }

    /** SP dùng được cho marketing: đang bật */
    public function scopeStorefront(Builder $q): Builder { return $q->where('products.is_active', true); }
    public function scopeActive(Builder $q): Builder { return $q->where('products.is_active', true); }

    public function getFinalPriceAttribute(): int { return (int) ($this->sale_price ?: $this->price); }

    /** Link trang bán của SP (nhập tay ở màn Sản phẩm) */
    public function url(): ?string { return $this->product_url ?: null; }
}
