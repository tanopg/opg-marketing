<?php

namespace App\Models\Kol;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: gói deal mẫu (video / live): điều kiện chỉ số KOC, điều khoản (số video, số phiên × giờ, cát-xê), tin nhắn mẫu */
class KolPackage extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['enabled' => 'bool', 'conditions' => 'array', 'terms' => 'array'];

    public const TYPES = ['video' => 'Video', 'live' => 'Livestream'];
    public const TERMS = ['videos' => 'Số video', 'sessions' => 'Số phiên live', 'hoursPerSession' => 'Giờ / phiên', 'castPerSession' => 'Cát-xê / phiên',
        'castPerVideo' => 'Cát-xê / video', 'castAmount' => 'Cát-xê', 'rateOverride' => 'Hoa hồng riêng', 'dueDays' => 'Hạn (ngày)'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
}
