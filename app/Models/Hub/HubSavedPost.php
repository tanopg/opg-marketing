<?php

namespace App\Models\Hub;

use Illuminate\Database\Eloquent\Model;

/** Content Hub: bài đã lưu của từng người (hệ cũ lưu ở trình duyệt; hệ thống lưu DB) */
class HubSavedPost extends Model
{
    protected $guarded = ['id'];

    public function post() { return $this->belongsTo(HubPost::class, 'hub_post_id'); }
}
