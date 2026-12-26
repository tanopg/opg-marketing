<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lịch sử liên hệ 1 KOL trong Danh Bạ KOL: ngày, người ghi , kênh, kết quả, ghi chú */
class KolDirectoryContact extends Model
{
    use Concerns\Audited;

    public const CHANNELS = ['phone' => 'Gọi điện', 'zalo' => 'Zalo', 'email' => 'Email', 'social' => 'Nhắn tin mạng xã hội', 'meeting' => 'Gặp trực tiếp', 'other' => 'Khác'];
    public const OUTCOMES = ['talked' => 'Đã trao đổi', 'no_answer' => 'Không liên lạc được', 'interested' => 'Quan tâm', 'follow_up' => 'Hẹn liên hệ lại', 'declined' => 'Từ chối', 'onboarded' => 'Đã hợp tác', 'do_not_contact' => 'Không liên hệ nữa'];

    protected $guarded = ['id'];
    protected $casts = ['contacted_at' => 'datetime'];

    public function kol() { return $this->belongsTo(KolDirectory::class, 'kol_directory_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function store() { return $this->belongsTo(Store::class); }
}
