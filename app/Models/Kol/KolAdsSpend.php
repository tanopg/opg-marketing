<?php

namespace App\Models\Kol;

use Illuminate\Database\Eloquent\Model;

/** Booking KOL: chi phí TikTok Ads theo ngày × nội dung (GMV Max video / LIVE / thẻ SP, quảng cáo thường) — thống kê thô */
class KolAdsSpend extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'kol_ads_spend';
    protected $guarded = ['id'];
    protected $casts = ['day' => 'date', 'cost' => 'int', 'gross_revenue' => 'int', 'orders' => 'int'];

    public const KINDS = ['item' => 'GMV Max · video', 'room' => 'GMV Max · LIVE', 'product_card' => 'GMV Max · thẻ SP', 'ad' => 'Quảng cáo thường'];
}
