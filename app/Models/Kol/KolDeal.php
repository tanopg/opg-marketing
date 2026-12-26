<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Booking KOL: deal với KOC (video / live): cát-xê, cam kết, đã giao, giai đoạn, thanh toán, SP */
class KolDeal extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['commitment' => 'array', 'payment' => 'array', 'product_ids' => 'array', 'start_date' => 'datetime', 'due_date' => 'datetime',
        'delivered_manual' => 'bool', 'cast_amount' => 'int', 'delivered' => 'int'];

    public const STAGES = ['proposed' => 'Đề xuất', 'negotiating' => 'Thương lượng', 'agreed' => 'Đã chốt', 'sample_shipping' => 'Đang gửi mẫu',
        'sample_received' => 'Đã nhận mẫu', 'delivering' => 'Đang giao', 'done' => 'Hoàn tất', 'cancelled' => 'Đã huỷ'];
    public const COLORS = ['proposed' => 'blue', 'negotiating' => 'orange', 'agreed' => 'green', 'sample_shipping' => 'blue', 'sample_received' => 'blue',
        'delivering' => 'orange', 'done' => 'green', 'cancelled' => 'gray'];
    public const OPEN = ['proposed', 'negotiating', 'agreed', 'sample_shipping', 'sample_received', 'delivering'];
    public const TYPES = ['video' => 'Video', 'live' => 'Livestream'];
    public const PAYMENT = ['unpaid' => 'Chưa trả', 'deposit' => 'Đã cọc', 'paid' => 'Đã trả đủ'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(KolCreator::class, 'kol_creator_id'); }
    public function invitation(): BelongsTo { return $this->belongsTo(KolInvitation::class, 'kol_invitation_id'); }
    public function package(): BelongsTo { return $this->belongsTo(KolPackage::class, 'kol_package_id'); }
    public function files(): HasMany { return $this->hasMany(KolDealFile::class); }
    public function samples(): HasMany { return $this->hasMany(KolSample::class); }

    /** Cam kết: "3 video" / "2 phiên × 2 giờ" */
    public function commitmentLabel(): string
    {
        $c = (array) $this->commitment;

        return $this->type === 'live' ? ($c['sessions'] ?? '?').' phiên'.(isset($c['hoursPerSession']) ? ' × '.$c['hoursPerSession'].' giờ' : '') : ($c['videos'] ?? '?').' video';
    }

    public function target(): int
    {
        $c = (array) $this->commitment;

        return (int) ($this->type === 'live' ? ($c['sessions'] ?? 0) : ($c['videos'] ?? 0));
    }
}
