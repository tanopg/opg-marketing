<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Booking KOL: agency / MCN mang KOC tới (phí theo % GMV / deal / tháng) */
class KolPartner extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['mcn_names' => 'array', 'campaign_ids' => 'array'];

    public const KINDS = ['agency' => 'Agency', 'mcn' => 'MCN'];
    public const FEE_TYPES = ['none' => 'Không phí', 'gmv_percent' => '% GMV', 'per_deal' => 'Theo deal', 'monthly' => 'Theo tháng'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function creators(): HasMany { return $this->hasMany(KolCreator::class); }

    public function feeLabel(): string
    {
        return match ($this->fee_type) {
            'gmv_percent' => KolProduct::rate($this->fee_value).' GMV',
            'per_deal' => vnd((int) $this->fee_value).' / deal',
            'monthly' => vnd((int) $this->fee_value).' / tháng',
            default => 'Không phí',
        };
    }
}
