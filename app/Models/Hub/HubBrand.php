<?php

namespace App\Models\Hub;

use App\Models\Concerns\Audited;
use App\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/** Content Hub: brand theo dõi — hashtag để crawl, từ khoá để lọc bài liên quan (rỗng = dùng hashtag) */
class HubBrand extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['hashtags' => 'array', 'keywords' => 'array', 'is_active' => 'bool'];

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function posts(): HasMany { return $this->hasMany(HubPost::class, 'brand_id'); }

    /** Từ khoá lọc thực dùng */
    /** Từ khoá lọc bài của brand: keywords + hashtags (từ khoá gõ nhầm không làm mất cả brand — 15/12) */
    public function terms(): array { return array_values(array_unique(array_filter([...(array) $this->keywords, ...(array) $this->hashtags]))); }
}
