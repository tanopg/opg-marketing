<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 1 bài trên kênh social, số liệu lũy kế tới lần đồng bộ gần nhất (Báo cáo social, 18/12/2026) */
class SocialPost extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['posted_at' => 'datetime', 'synced_at' => 'datetime'];

    public const KINDS = ['photo' => 'Ảnh', 'video' => 'Video / Reels', 'live' => 'Livestream', 'text' => 'Chữ / link'];

    public function connector() { return $this->belongsTo(Connector::class); }
}
