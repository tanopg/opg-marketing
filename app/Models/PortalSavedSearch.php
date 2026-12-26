<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tìm kiếm đã lưu ("Yêu thích") của thanh tìm kiếm danh sách : query = chuỗi tham số URL (s, cf, fl, adv, gb, sort…).
 * is_default: tự áp khi mở màn không có tham số; is_shared: mọi người dùng cùng cổng thấy (chỉ admin bật).
 */
class PortalSavedSearch extends Model
{
    use Concerns\Audited;

    protected $guarded = ['id'];

    protected $casts = ['is_default' => 'bool', 'is_shared' => 'bool'];

    public function user() { return $this->belongsTo(User::class); }

    /** Của tôi + được chia sẻ, cho 1 màn */
    public function scopeVisibleFor($q, string $portal, string $listKey, ?int $userId)
    {
        return $q->where('portal', $portal)->where('list_key', $listKey)->where(fn ($w) => $w->where('user_id', $userId)->orWhere('is_shared', true));
    }
}
