<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: đơn xin mẫu miễn phí của KOC trên TikTok (sample application) — trạng thái theo TikTok, tracking = ảnh chụp lúc đồng bộ */
class KolSample extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['tracking' => 'array', 'received_at' => 'datetime'];

    public const STATUSES = ['PENDING' => 'Chờ duyệt', 'AWAITING_SHIPMENT' => 'Chờ gửi mẫu', 'SHIPPED' => 'Đang giao', 'CONTENT_PENDING' => 'Đã nhận, chờ nội dung',
        'COMPLETED' => 'Hoàn tất', 'OPS_COMPLETED' => 'Hoàn tất', 'REJECT_CANCELLED' => 'Đã từ chối', 'OVERDUE_CANCELLED' => 'Quá hạn duyệt',
        'UNFULFILL_CANCELLED' => 'Không làm nội dung', 'DEL_OPEN_COLLAB' => 'Đã xoá hợp tác mở', 'SELLER_NOT_SHIP_CANCELLED' => 'Shop không gửi mẫu',
        'WITHDRAW_CANCELLED' => 'KOC rút yêu cầu', 'UNFULFILLABLE_CANCELLED' => 'Không thể làm nội dung', 'OPS_CANCELLED' => 'TikTok huỷ', 'OPS_FAILED' => 'TikTok đánh thất bại'];
    public const COLORS = ['PENDING' => 'orange', 'AWAITING_SHIPMENT' => 'blue', 'SHIPPED' => 'blue', 'CONTENT_PENDING' => 'green', 'COMPLETED' => 'green', 'OPS_COMPLETED' => 'green',
        'OVERDUE_CANCELLED' => 'red', 'UNFULFILL_CANCELLED' => 'red', 'SELLER_NOT_SHIP_CANCELLED' => 'red', 'OPS_FAILED' => 'red'];
    /** Đang cần xử lý (Việc cần làm) */
    public const OPEN = ['PENDING', 'AWAITING_SHIPMENT', 'SHIPPED', 'CONTENT_PENDING'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(KolCreator::class, 'kol_creator_id'); }
    public function invitation(): BelongsTo { return $this->belongsTo(KolInvitation::class, 'kol_invitation_id'); }
    public function deal(): BelongsTo { return $this->belongsTo(KolDeal::class, 'kol_deal_id'); }
    public function product(): BelongsTo { return $this->belongsTo(KolProduct::class, 'kol_product_id'); }

    public function productTitle(): ?string { return $this->product?->name ?: ($this->tracking['productTitle'] ?? null); }
}
