<?php

namespace App\Models\Kol;

use Illuminate\Database\Eloquent\Model;

/** Booking KOL: phiên LIVE trong báo cáo GMV Max (tên, giờ bắt đầu, thời lượng) — thống kê thô */
class KolAdsLive extends Model
{
    public const CREATED_AT = null;
    protected $guarded = ['id'];
    protected $casts = ['launched_at' => 'datetime'];
}
