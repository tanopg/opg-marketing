<?php

namespace App\Models\Kol;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Booking KOL: nhật ký của hệ cũ (webhook, lỗi TikTok, job, thao tác người / AI) — thô, không gắn Audited */
class KolEvent extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['data' => 'array'];

    public const KINDS = ['connected' => 'Kết nối shop', 'webhook_registered' => 'Đăng ký webhook', 'tiktok_error' => 'Lỗi API TikTok', 'history_import_done' => 'Nhập lịch sử chat xong',
        'job_run' => 'Chạy job', 'sync_error' => 'Lỗi đồng bộ', 'outreach_sync' => 'Đồng bộ lời mời', 'compass_task' => 'Báo cáo Compass', 'invitation_send' => 'Gửi lời mời',
        'im_request' => 'Gọi API IM', 'human_message' => 'Nhân viên nhắn', 'webhook' => 'Webhook', 'invitations_import' => 'Nhập lời mời Seller Center',
        'compass_unparsed' => 'Báo cáo Compass lỗi đọc', 'ads_sync_failed' => 'Lỗi đồng bộ Ads', 'conversation_status' => 'Đổi trạng thái hội thoại',
        'history_imported' => 'Nhập lịch sử chat', 'ads_connected' => 'Kết nối TikTok Ads', 'performance_refresh' => 'Làm mới hiệu quả', 'orders_recount' => 'Đếm lại đơn',
        'orders_recount_v2' => 'Đếm lại đơn (v2)', 'app_changed' => 'Đổi app TikTok', 'ads_regular_failed' => 'Lỗi Ads thường'];
    public const ERRORS = ['tiktok_error', 'sync_error', 'ads_sync_failed', 'ads_regular_failed', 'compass_unparsed'];

    public function shop(): BelongsTo { return $this->belongsTo(KolShop::class, 'kol_shop_id'); }
}
