<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: 1 tin IM (vào: KOC; ra: người / AI). content theo loại: TEXT {content}, IMAGE {url}, PRODUCT_CARD {product_id}… */
class KolMessage extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['content' => 'array', 'sent_at' => 'datetime'];

    public const TYPES = ['TEXT' => 'Tin nhắn', 'IMAGE' => 'Ảnh', 'PRODUCT_CARD' => 'Thẻ sản phẩm', 'NOTIFICATION' => 'Thông báo',
        'TARGET_COLLABORATION_CARD' => 'Thẻ lời mời hợp tác', 'FREE_SAMPLE_CARD' => 'Thẻ mẫu miễn phí'];
    public const SENDERS = ['creator' => 'KOC', 'human' => 'Nhân viên', 'ai' => 'AI'];

    public function conversation(): BelongsTo { return $this->belongsTo(KolConversation::class, 'kol_conversation_id'); }

    public function text(): ?string
    {
        $c = (array) $this->content;

        return isset($c['content']) && is_string($c['content']) ? $c['content'] : null;
    }
}
