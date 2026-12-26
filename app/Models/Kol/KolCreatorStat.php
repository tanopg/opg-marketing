<?php

namespace App\Models\Kol;

use Illuminate\Database\Eloquent\Model;

/** Booking KOL: số liệu đơn affiliate gộp theo KOC × kỳ (thống kê thô, không gắn Audited) */
class KolCreatorStat extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['videos' => 'int', 'lives' => 'int', 'orders' => 'int', 'gmv' => 'int', 'commission' => 'int'];
}
