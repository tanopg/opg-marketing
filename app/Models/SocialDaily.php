<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Số liệu 1 kênh social trong 1 ngày (Báo cáo social, 18/12/2026) — ghi bởi driver kết nối (MetaDriver) */
class SocialDaily extends Model
{
    protected $table = 'social_daily';

    protected $guarded = ['id'];

    // date để chuỗi Y-m-d (không cast) để updateOrCreate khớp đúng trên mọi DB

    public function connector() { return $this->belongsTo(Connector::class); }
}
