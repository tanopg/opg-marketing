<?php

namespace App\Models\Kol;

use Illuminate\Database\Eloquent\Model;

/** Booking KOL: đơn affiliate cộng theo ngày × nội dung × creator × chương trình (thống kê thô, không gắn Audited) */
class KolContentStat extends Model
{
    public const UPDATED_AT = null;
    protected $guarded = ['id'];
    protected $casts = ['day' => 'date', 'orders' => 'int', 'gmv' => 'int', 'commission' => 'int', 'ads_commission' => 'int'];

    public const CONTENT_TYPES = ['VIDEO' => 'Video', 'LIVE' => 'Live', 'SHOWCASE' => 'Showcase', 'SHOP' => 'Trang shop', 'LINKSHARE' => 'Link chia sẻ',
        'PRE_LIVE' => 'Trước live', 'PROMOTION_PAGE' => 'Trang khuyến mãi'];
    public const PROGRAMS = ['campaign' => 'Chiến dịch TAP', 'target' => 'Hợp tác mục tiêu', 'open' => 'Hợp tác mở', 'none' => 'Không'];
}
