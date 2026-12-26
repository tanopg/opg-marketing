<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Thống kê dùng AI: 1 dòng / lần gọi. Ghi qua App\Support\AiUsage. */
class AiUsageLog extends Model
{
    public const UPDATED_AT = null;

    public const FEATURES = ['kol_draft' => 'Soạn nháp tin nhắn KOC'];
    public const MODES = ['llm' => 'Gọi AI', 'error' => 'Lỗi'];

    protected $guarded = ['id'];
    protected $casts = ['tools' => 'array', 'cost_usd' => 'float', 'created_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    public function getTotalTokensAttribute(): int
    {
        return (int) $this->input_tokens + (int) $this->output_tokens + (int) $this->cache_read_tokens + (int) $this->cache_write_tokens;
    }
}
