<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Booking KOL: hội thoại IM shop ↔ KOC trên TikTok (AI trả lời, cần trả lời, chuyển người) */
class KolConversation extends Model
{
    use Audited;

    public array $auditExcept = ['last_message_at', 'last_message_preview', 'unread', 'ai_turn_count', 'ai_locked_until'];
    protected $guarded = ['id'];
    protected $casts = ['ai_enabled' => 'bool', 'needs_reply' => 'bool', 'escalated' => 'bool', 'starred' => 'bool', 'archived' => 'bool',
        'last_message_at' => 'datetime', 'ai_locked_until' => 'datetime', 'unread' => 'int'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(KolCreator::class, 'kol_creator_id'); }
    public function messages(): HasMany { return $this->hasMany(KolMessage::class)->orderBy('sent_at')->orderBy('id'); }

    public function name(): string { return $this->creator?->name() ?: ($this->username ? '@'.$this->username : 'Hội thoại #'.$this->id); }
}
