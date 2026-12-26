<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

/** Booking KOL: chi phí ads nhập tay cho 1 video / LIVE (Spark Ads… không có trong API) */
class KolContentCost extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['ads_cost' => 'int'];
}
