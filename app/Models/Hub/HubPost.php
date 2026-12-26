<?php

namespace App\Models\Hub;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Content Hub: 1 bài social (crawl). Ẩn / hiện bằng tay ghi nhật ký qua Audit::log (crawl cập nhật số liệu thì không — quá nhiều) */
class HubPost extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['media' => 'array', 'media_local' => 'array', 'hashtags' => 'array', 'raw' => 'array', 'published_at' => 'datetime',
        'views' => 'int', 'likes' => 'int', 'comments' => 'int', 'shares' => 'int', 'duration' => 'int'];

    public const PLATFORMS = ['tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'shopee' => 'Shopee'];
    /** Kênh crawl được qua dịch vụ marketing (Shopee trên dịch vụ marketing là đánh giá, không có bài — chỉ còn bài cũ nhập từ hệ cũ / Apify) */
    public const CRAWL_PLATFORMS = ['tiktok', 'instagram', 'facebook', 'x', 'threads', 'pinterest'];
    public const REASONS = ['no_keyword' => 'Không nhắc brand', 'blocked_author' => 'Tác giả bị chặn', 'manual' => 'Ẩn tay'];

    public function brand(): BelongsTo { return $this->belongsTo(HubBrand::class, 'brand_id'); }

    public function scopeVisible($q) { return $q->whereNull('excluded_reason'); }

    public function thumb(): ?string { return $this->thumbnail_local ?: $this->thumbnail_url; }

    /** Ảnh gallery: bản đã tải về nếu có, không thì link gốc; bài ảnh không có gallery thì dùng ảnh bìa */
    public function gallery(): array
    {
        $local = (array) ($this->media_local ?? []);
        $g = array_values(array_filter(array_map(fn ($u, $i) => $local[$i] ?? $u, (array) ($this->media ?? []), array_keys((array) ($this->media ?? [])))));
        if (! $g && $this->media_type !== 'video' && $this->thumb()) $g = [$this->thumb()];

        return $g;
    }

    /** Tỷ lệ tương tác % (likes + comments + shares) / views */
    public function er(): ?float
    {
        return $this->views > 0 ? round(($this->likes + $this->comments + $this->shares) / $this->views * 100, 1) : null;
    }
}
