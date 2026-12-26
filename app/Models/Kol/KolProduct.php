<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Booking KOL: SP TikTok đưa vào affiliate (hoa hồng mặc định / trần / sàn theo 1/100 %, giá vốn mẫu); product_id = SP hệ thống qua kết nối */
class KolProduct extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['on_sale' => 'bool', 'price' => 'int', 'default_rate' => 'int', 'min_rate' => 'int', 'max_rate' => 'int', 'sample_cost' => 'int'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function samples(): HasMany { return $this->hasMany(KolSample::class); }

    /** 1500 → "15%" (đơn vị TikTok 1/100 %) */
    public static function rate(?int $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v / 100, 2, ',', '.'), '0'), ',').'%';
    }
}
