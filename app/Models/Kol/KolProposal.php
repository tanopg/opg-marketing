<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: đề xuất đổi hoa hồng / điều khoản deal (AI, quy tắc, người) chờ người duyệt */
class KolProposal extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['value' => 'array', 'decided_at' => 'datetime'];

    public const STATUSES = ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Từ chối'];

    public function invitation(): BelongsTo { return $this->belongsTo(KolInvitation::class, 'kol_invitation_id'); }
    public function deal(): BelongsTo { return $this->belongsTo(KolDeal::class, 'kol_deal_id'); }
}
