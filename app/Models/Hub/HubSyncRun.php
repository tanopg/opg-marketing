<?php

namespace App\Models\Hub;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Content Hub: 1 lượt crawl (lịch / tay) — chạy qua job nhiều bước (start → collect → sync), log từng dòng */
class HubSyncRun extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['options' => 'array', 'stats' => 'array', 'collections' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public const TRIGGERS = ['schedule' => 'Tự động', 'manual' => 'Bấm tay'];
    public const STATUSES = ['running' => 'Đang chạy', 'success' => 'Xong', 'failed' => 'Lỗi'];

    public function user() { return $this->belongsTo(User::class); }

    public function line(string $msg): void
    {
        $this->log = ltrim(($this->log ?? '')."\n".now()->timezone('Asia/Ho_Chi_Minh')->format('H:i:s').' '.$msg);
        $this->save();
    }
}
