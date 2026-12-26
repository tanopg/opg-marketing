<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Gian hàng: nơi gắn kết nối Marketing, brand Content Hub và shop Booking KOL */
class Store extends Model
{
    use Concerns\Audited;

    protected $guarded = [];
    protected $casts = ['is_active' => 'bool'];

    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function products(): HasMany { return $this->hasMany(Product::class); }
}
