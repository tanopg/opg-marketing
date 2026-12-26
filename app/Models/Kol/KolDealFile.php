<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: file hợp đồng / biên bản của deal */
class KolDealFile extends Model
{
    use Audited;

    protected $guarded = ['id'];

    public function deal(): BelongsTo { return $this->belongsTo(KolDeal::class, 'kol_deal_id'); }
}
