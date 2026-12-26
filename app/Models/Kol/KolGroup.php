<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: nhóm KOC đã lưu ("Nano KOC", "Mẹ và bé"…) — đơn vị gửi deal / tin hàng loạt ở bước 2 */
class KolGroup extends Model
{
    use Audited;

    protected $guarded = ['id'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }

    public function creatorCount(): int { return KolCreator::whereJsonContains('group_ids', $this->id)->count(); }
}
