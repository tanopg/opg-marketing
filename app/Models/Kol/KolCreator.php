<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use App\Models\KolDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Booking KOL: 1 KOC TikTok của 1 shop (open id TikTok). metrics = chỉ số marketplace (tiền VND, tỉ lệ 1/100 %); followers / gmv30d tách ra để
 * sắp xếp. kol_directory_id = Danh bạ KOL khi khớp handle tiktok.
 */
class KolCreator extends Model
{
    use Audited;

    public array $auditExcept = ['metrics', 'followers', 'gmv30d', 'eligibility_at'];
    protected $guarded = ['id'];
    protected $casts = ['metrics' => 'array', 'group_ids' => 'array', 'saved_at' => 'datetime', 'eligibility_at' => 'datetime', 'followers' => 'int', 'gmv30d' => 'int'];

    public const ELIGIBILITY = ['ok' => 'Hợp lệ', 'not_eligible' => 'Không hợp lệ', 'unknown' => 'Chưa rõ'];
    /** Nhãn chỉ số marketplace: [nhãn, kiểu] — money (VND), rate (1/100 %), number */
    public const METRICS = [
        'followers' => ['Người theo dõi', 'number'], 'gmv30d' => ['GMV 30 ngày', 'money'], 'videoGmv' => ['GMV video', 'money'], 'liveGmv' => ['GMV live', 'money'],
        'unitsSold' => ['Sản phẩm bán', 'number'], 'gpm' => ['GPM', 'money'], 'videoGpm' => ['GPM video', 'money'], 'liveGpm' => ['GPM live', 'money'],
        'avgGmvPerBuyer' => ['GMV / người mua', 'money'], 'avgCommissionRate' => ['Hoa hồng TB', 'rate'], 'ecVideos' => ['Video bán hàng', 'number'],
        'ecLives' => ['Live bán hàng', 'number'], 'promotedProducts' => ['SP đã quảng bá', 'number'], 'brandCollabs' => ['Hợp tác brand', 'number'],
        'postRate' => ['Tỉ lệ đăng', 'rate'], 'engagementRate' => ['Tương tác video', 'rate'], 'liveEngagementRate' => ['Tương tác live', 'rate'],
        'avgVideoViews' => ['Xem TB / video', 'number'], 'avgVideoLikes' => ['Thích TB / video', 'number'], 'avgVideoComments' => ['Bình luận TB / video', 'number'],
        'avgVideoShares' => ['Chia sẻ TB / video', 'number'], 'avgLiveViews' => ['Xem TB / live', 'number'], 'avgLiveLikes' => ['Thích TB / live', 'number'],
        'avgLiveComments' => ['Bình luận TB / live', 'number'], 'avgLiveShares' => ['Chia sẻ TB / live', 'number'],
    ];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
    public function partner(): BelongsTo { return $this->belongsTo(KolPartner::class, 'kol_partner_id'); }
    public function directory(): BelongsTo { return $this->belongsTo(KolDirectory::class, 'kol_directory_id'); }
    public function deals(): HasMany { return $this->hasMany(KolDeal::class); }
    public function invitations(): HasMany { return $this->hasMany(KolInvitation::class); }
    public function samples(): HasMany { return $this->hasMany(KolSample::class); }
    public function conversations(): HasMany { return $this->hasMany(KolConversation::class); }

    public function name(): string { return $this->nickname ?: ($this->username ? '@'.$this->username : $this->creator_user_id); }

    public function profileUrl(): ?string { return $this->username ? 'https://www.tiktok.com/@'.rawurlencode($this->username) : null; }

    public function metric(string $key): mixed { return $this->metrics[$key] ?? null; }

    /** Giá trị chỉ số đã định dạng */
    public static function formatMetric(string $key, mixed $v): string
    {
        if ($v === null || $v === '') return '—';

        return match (self::METRICS[$key][1] ?? 'number') {
            'money' => vnd((int) $v),
            'rate' => KolProduct::rate((int) $v),
            default => number_format((float) $v, 0, ',', '.'),
        };
    }

    public function groups(): \Illuminate\Support\Collection
    {
        return $this->group_ids ? KolGroup::whereIn('id', $this->group_ids)->orderBy('name')->get() : collect();
    }
}
