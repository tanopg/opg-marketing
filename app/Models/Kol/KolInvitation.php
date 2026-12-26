<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Booking KOL: lời mời hợp tác mục tiêu (target collaboration) gửi KOC — SP + % hoa hồng, mẫu miễn phí, deal kèm */
class KolInvitation extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['products' => 'array', 'pending_deals' => 'array', 'free_sample' => 'bool', 'sample_approval_exempt' => 'bool', 'showcase_count' => 'int'];

    public const STATUSES = ['sending' => 'Đang gửi', 'sent' => 'Đã gửi', 'failed' => 'Lỗi', 'removed' => 'Đã gỡ', 'unknown' => 'Chưa rõ'];
    public const COLORS = ['sending' => 'blue', 'sent' => 'green', 'failed' => 'red', 'removed' => 'gray', 'unknown' => 'orange'];
    public const SOURCES = ['system' => 'Gửi từ hệ thống', 'seller_center' => 'Seller Center'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(KolCreator::class, 'kol_creator_id'); }
    public function deals(): HasMany { return $this->hasMany(KolDeal::class); }
    public function samples(): HasMany { return $this->hasMany(KolSample::class); }
}
