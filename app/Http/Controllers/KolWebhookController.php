<?php

namespace App\Http\Controllers;

use App\Jobs\KolSyncJob;
use App\Models\Kol\KolShop;
use App\Support\Kol\KolApi;
use Illuminate\Http\Request;

/**
 * Webhook TikTok Shop của Booking KOL : tin IM mới (33), shop huỷ uỷ quyền (6), uỷ quyền sắp hết hạn (7). Chữ ký header
 * `Authorization` = hex HMAC-SHA256(app_secret, app_key + body thô) theo app affiliate của shop (khoá trong kol_shops, mã hoá). Sai chữ ký → 401;
 * shop lạ / chưa live → 200 bỏ qua. Trùng tts_notification_id → bỏ (sự kiện `webhook` khoá duy nhất). Không lưu nội dung tin trong nhật ký.
 */
class KolWebhookController extends Controller
{
    public function __invoke(Request $r)
    {
        $raw = $r->getContent();
        $p = json_decode($raw, true);
        $shop = is_array($p) && ! empty($p['shop_id']) ? KolShop::where('shop_id', (string) $p['shop_id'])->first() : null;
        if (! $shop) return response()->json(['ok' => true]);
        $sig = strtolower(trim((string) $r->header('Authorization')));
        if (! $shop->app_key || ! $shop->app_secret || $sig === '' || ! hash_equals(hash_hmac('sha256', $shop->app_key.$raw, $shop->app_secret), $sig)) {
            return response()->json(['ok' => false], 401);
        }
        $type = (int) ($p['type'] ?? 0);
        $nid = (string) ($p['tts_notification_id'] ?? '');
        if (! $shop->live) return response()->json(['ok' => true]);
        if (! KolApi::event($shop, 'webhook', ['type' => $type], $nid !== '' ? $nid : null)) return response()->json(['ok' => true]); // trùng
        match ($type) {
            33 => ($conv = (string) ($p['data']['conversation_id'] ?? '')) !== ''
                ? KolSyncJob::dispatch($shop->id, 'messages', false, [$conv => (string) ($p['data']['sender']['sender_im_user_id'] ?? '') ?: null]) : null,
            6 => KolApi::disconnect($shop, 'TikTok báo shop đã huỷ uỷ quyền app'),
            7 => KolApi::event($shop, 'auth_expiring', ['expirationTime' => (string) ($p['data']['expiration_time'] ?? '')]),
            default => null,
        };

        return response()->json(['ok' => true]);
    }
}
