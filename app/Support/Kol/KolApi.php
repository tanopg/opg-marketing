<?php

namespace App\Support\Kol;

use App\Models\Kol\{KolEvent, KolShop};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Http};

/**
 * TikTok Shop Partner API cho Booking KOL : app affiliate RIÊNG của từng shop (khoá + token mã hoá trong kol_shops), không dùng
 * chung app / token với kết nối TikTok của hệ thống (TikTokClient — app khác). Ký HMAC-SHA256 như TikTokClient; GET thử lại khi lỗi mạng / 5xx;
 * ghi (POST / PUT / DELETE ngoài danh sách đọc) không bao giờ tự thử lại (tránh gửi trùng lời mời / tin) và chỉ chạy khi shop `live`
 * (hệ thống là hệ chạy thật) — trước lúc chuyển hẳn chỉ đọc. HTTP 429: không thử lại (tài liệu TikTok: thử lại ngay dễ bị chặn lâu hơn — bỏ 19/12), nghỉ 60 giây cho API đó của shop. Lỗi ghi vào kol_events (không có token / URL).
 */
class KolApi
{
    public const BASE = 'https://open-api.tiktokglobalshop.com';
    public const AUTH_BASE = 'https://auth.tiktok-shops.com';

    /** POST chỉ để đọc (tìm / truy vấn / kiểm tra) — được gọi cả khi shop chưa live */
    private const READ_POST = '#/(search|query|check|filter)$#';

    /** Đường dẫn ghi được phép của module (affiliate + đăng ký webhook) */
    private const WRITE_PATHS = '#^(/affiliate_seller/|/event/202309/webhooks$)#';

    /** Cho phép ghi khi shop chưa live — chỉ lệnh kiểm tra ghi an toàn (opg:kol-verify-write) bật */
    public static bool $shadowWrite = false;

    public static function sign(string $path, array $query, string $body, string $secret): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $s = $path;
        foreach ($query as $k => $v) $s .= $k.$v;

        return hash_hmac('sha256', $secret.$s.$body.$secret, $secret);
    }

    public static function isWrite(string $method, string $path): bool
    {
        return $method !== 'GET' && ! preg_match(self::READ_POST, $path);
    }

    /**
     * Gọi 1 API, trả `data`. $opts: im (tính 1 request IM), creds (token chưa lưu: ['access_token' => …]), cipher (false = không gửi shop_cipher).
     *
     * @throws KolApiException
     */
    public static function call(KolShop $shop, string $method, string $path, array $query = [], mixed $body = null, array $opts = []): array
    {
        $method = strtoupper($method);
        $token = $opts['creds']['access_token'] ?? ($shop->tokens['access_token'] ?? null);
        if (! $shop->app_key || ! $shop->app_secret || ! $token) throw new KolApiException(KolApiException::NOT_CONNECTED, 'not connected', userMessage: 'Shop chưa có khoá / token TikTok');
        if (self::isWrite($method, $path)) {
            if (! preg_match(self::WRITE_PATHS, $path)) throw new KolApiException(-3, 'blocked', userMessage: 'Đã chặn: Booking KOL không gọi API ghi này ('.$method.' '.$path.')');
            if (! $shop->live && ! self::$shadowWrite) throw new KolApiException(-3, 'shadow', userMessage: 'Shop chưa bật chạy thật: chỉ đọc, chưa thao tác được');
        }
        $limitKey = 'kol:rl:'.$shop->id.':'.$method.' '.preg_replace('#/[A-Za-z0-9_-]{30,}$#', '/:id', $path);
        if (($until = Cache::get($limitKey)) && $until > time()) throw new KolApiException(429, 'cooldown', userMessage: 'TikTok đang giới hạn số lần gọi, thử lại sau '.($until - time()).' giây');
        if (! empty($opts['im'])) self::event($shop, 'im_request', ['method' => $method, 'path' => $path]);

        $json = $body === null ? '' : json_encode($body === [] ? new \stdClass : $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $idempotent = ! self::isWrite($method, $path);
        $last = null;
        for ($attempt = 0; $attempt <= 3; $attempt++) {
            $q = array_filter($query, fn ($v) => $v !== null && $v !== '') + ['app_key' => $shop->app_key, 'timestamp' => time()];
            if (($opts['cipher'] ?? true) && $shop->shop_cipher && ! preg_match('#^/(authorization|seller)/#', $path)) $q['shop_cipher'] = $shop->shop_cipher;
            $q = array_map('strval', $q);
            $q['sign'] = self::sign($path, $q, $json, $shop->app_secret);
            \App\Support\Platform\ApiGate::take('tiktok', 'tiktok:kol'.$shop->id, $shop->connector_id, 'kol'); // chỉ đếm + chờ xô (≤ 2 s), không đổi luồng
            try {
                $req = Http::timeout(30)->withHeaders(['x-tts-access-token' => $token]);
                $url = self::BASE.$path.'?'.http_build_query($q);
                $res = $json !== '' ? $req->withBody($json, 'application/json')->send($method, $url) : $req->send($method, $url);
            } catch (\Throwable $e) {
                // không đưa thông điệp gốc (có URL) ra ngoài
                $last = new KolApiException(KolApiException::NETWORK, 'network error ('.class_basename($e).')', userMessage: 'Lỗi mạng khi gọi TikTok');
                if ($idempotent && $attempt < 3) { usleep((2 ** $attempt) * 500_000); continue; }
                break;
            }
            if ($res->status() === 429) {
                $b = (array) $res->json();
                $sub = (int) ($b['code'] ?? 0);
                $rid = (string) ($b['request_id'] ?? '') ?: ($res->header('x-tt-logid') ?: null);
                $last = new KolApiException(429, 'HTTP 429'.($sub ? ' ('.$sub.')' : ''), $rid, KolApiException::TEXT[$sub] ?? null);
                if ($sub && $rid) $last->userMessage .= ' (mã yêu cầu '.$rid.')';
                Cache::put($limitKey, time() + max(60, (int) $res->header('retry-after')), 120);
                \App\Support\Platform\ApiGate::tripped('tiktok', 'tiktok:kol'.$shop->id, $shop->connector_id, max(60, (int) $res->header('retry-after')), 'Booking KOL '.$path);
                break;
            }
            if ($res->status() >= 500) {
                $last = new KolApiException($res->status(), 'HTTP '.$res->status());
                if ($idempotent && $attempt < 3) { usleep((2 ** $attempt) * 500_000); continue; }
                break;
            }
            $d = $res->json();
            if (! is_array($d)) { $last = new KolApiException($res->status(), 'non-JSON response'); break; }
            $code = (int) ($d['code'] ?? -1);
            if ($code === 0) return is_array($d['data'] ?? null) ? $d['data'] : [];
            $last = new KolApiException($code, mb_substr((string) ($d['message'] ?? ''), 0, 300), $d['request_id'] ?? null);
            if ($code === 36009003 && $attempt < 3) { usleep((2 ** $attempt) * 500_000); continue; }
            break;
        }
        $last ??= new KolApiException(-1, 'unreachable');
        self::event($shop, 'tiktok_error', ['method' => $method, 'path' => $path, 'code' => $last->tiktokCode, 'message' => $last->getMessage(), 'requestId' => $last->requestId]);
        if ($last->tiktokCode === KolApiException::QUOTA) self::event($shop, 'quota_reached', ['method' => $method, 'path' => $path], self::vnDay());
        throw $last;
    }

    /** Ngày VN (khoá sự kiện theo ngày) */
    public static function vnDay(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d');
    }

    /** Ghi 1 sự kiện kol_events; ref trùng (shop, loại, ref) → false (dùng làm khoá chạy 1 lần) */
    public static function event(KolShop $shop, string $kind, array $data = [], ?string $ref = null): bool
    {
        try {
            KolEvent::create(['kol_shop_id' => $shop->id, 'kind' => mb_substr($kind, 0, 40), 'ref' => $ref !== null ? mb_substr($ref, 0, 191) : null, 'data' => $data]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /** Số request IM hôm nay (giờ VN) */
    public static function imToday(KolShop $shop): int
    {
        return KolEvent::where('kol_shop_id', $shop->id)->where('kind', 'im_request')->where('created_at', '>=', now('Asia/Ho_Chi_Minh')->startOfDay()->timezone(config('app.timezone')))->count();
    }

    public static function quotaReached(KolShop $shop): bool
    {
        return KolEvent::where('kol_shop_id', $shop->id)->where('kind', 'quota_reached')->where('ref', self::vnDay())->exists();
    }

    // ---------------------------------------------------------------- token

    /** Gọi máy chủ uỷ quyền (khoá app trong query): lỗi mạng không bao giờ lộ URL */
    private static function auth(KolShop $shop, string $path, array $params): array
    {
        try {
            $res = Http::timeout(30)->get(self::AUTH_BASE.$path, $params + ['app_key' => $shop->app_key, 'app_secret' => $shop->app_secret]);
        } catch (\Throwable $e) {
            throw new KolApiException(KolApiException::NETWORK, 'network error ('.class_basename($e).')', userMessage: 'Lỗi mạng khi gọi TikTok');
        }
        $d = $res->json();
        if (! is_array($d) || ($d['code'] ?? -1) !== 0 || empty($d['data'])) throw new KolApiException((int) ($d['code'] ?? $res->status()), mb_substr((string) ($d['message'] ?? 'token request failed'), 0, 200), $d['request_id'] ?? null);

        return $d['data'];
    }

    /** Lưu bộ token mới (mã hoá) + hạn */
    public static function saveTokens(KolShop $shop, array $t): void
    {
        $shop->tokens = ['access_token' => (string) $t['access_token'], 'refresh_token' => (string) $t['refresh_token']];
        $shop->token_expires_at = Carbon::createFromTimestamp((int) $t['access_token_expire_in'], config('app.timezone'));
        $shop->refresh_expires_at = Carbon::createFromTimestamp((int) $t['refresh_token_expire_in'], config('app.timezone'));
        $shop->token_refreshed_at = now();
        if (! empty($t['granted_scopes'])) $shop->granted_scopes = array_values((array) $t['granted_scopes']);
        $shop->saveQuietly();
    }

    /**
     * Làm mới token khi còn < 6 giờ. CHỈ shop live (hệ cũ đã ngừng làm mới — 1 app chỉ 1 hệ giữ token). Token làm mới hết hạn / TikTok từ chối
     * kiểu uỷ quyền → mất kết nối; lỗi mạng giữ nguyên. Trả 'ok' | 'refreshed' | 'skipped' | 'disconnected'.
     */
    public static function refreshIfDue(KolShop $shop, bool $force = false): string
    {
        if (! $shop->live || ! $shop->hasCredentials()) return 'skipped';
        if ($shop->refresh_expires_at && $shop->refresh_expires_at->isPast()) {
            self::disconnect($shop, 'Token làm mới đã hết hạn: cần chủ shop uỷ quyền lại');

            return 'disconnected';
        }
        if (! $force && $shop->token_expires_at && $shop->token_expires_at->gt(now()->addHours(6))) return 'ok';
        try {
            self::saveTokens($shop, self::auth($shop, '/api/v2/token/refresh', ['refresh_token' => $shop->tokens['refresh_token'] ?? '', 'grant_type' => 'refresh_token']));
            Cache::forget('kol:refresh-fail:'.$shop->id);
            self::event($shop, 'token_refreshed', ['expires' => $shop->token_expires_at?->toDateTimeString()]);

            return 'refreshed';
        } catch (KolApiException $e) {
            $fails = Cache::increment('kol:refresh-fail:'.$shop->id);
            $auth = in_array($e->tiktokCode, [105002, 105003, 105004, 105007, 36004004], true) || preg_match('/refresh[_ ]?token|expired|invalid.*token|deauthori[sz]/i', $e->getMessage());
            self::event($shop, 'sync_error', ['job' => 'token_refresh', 'code' => $e->tiktokCode, 'message' => $e->getMessage(), 'fails' => $fails]);
            if ($e->tiktokCode !== KolApiException::NETWORK && ($auth || $fails >= 3)) {
                self::disconnect($shop, 'Làm mới token thất bại ('.$e->tiktokCode.'): cần chủ shop uỷ quyền lại');

                return 'disconnected';
            }
            throw $e;
        }
    }

    public static function disconnect(KolShop $shop, string $reason): void
    {
        $shop->forceFill(['status' => 'disconnected'])->save();
        self::event($shop, 'disconnected', ['reason' => $reason]);
        \App\Support\Audit::log('Booking KOL: shop '.$shop->label().' mất kết nối TikTok — '.$reason, $shop, event: 'status');
    }

    // ---------------------------------------------------------------- quyền

    /** 1 lần đọc nhẹ cho mỗi nhóm quyền (như hệ cũ) */
    public const SCOPE_PROBES = [
        'affiliate_collaboration' => ['GET', '/affiliate_seller/202607/creator_outreach/quota', [], null],
        'creator_marketplace' => ['POST', '/affiliate_seller/202608/marketplace_creators/search', ['page_size' => 12], []],
        'affiliate_messages' => ['GET', '/affiliate_seller/202412/conversations', ['page_size' => 1], null],
        'product' => ['POST', '/product/202502/products/search', ['page_size' => 1], ['status' => 'ACTIVATE']],
    ];
    public const SCOPE_LABELS = ['affiliate_collaboration' => 'Lời mời hợp tác', 'creator_marketplace' => 'Tìm KOC (marketplace)', 'affiliate_messages' => 'Nhắn tin KOC', 'product' => 'Sản phẩm'];

    /** @return array<string, 'ok'|'missing'|'error'> */
    public static function checkScopes(KolShop $shop): array
    {
        $out = [];
        foreach (self::SCOPE_PROBES as $key => [$m, $path, $q, $body]) {
            try {
                self::call($shop, $m, $path, $q, $body);
                $out[$key] = 'ok';
            } catch (KolApiException $e) {
                $out[$key] = in_array($e->tiktokCode, [105005, 105001, 36004001], true) || preg_match('/scope|permission|unauthori[sz]ed/i', $e->getMessage()) ? 'missing' : 'error';
            }
        }
        $shop->forceFill(['scope_check' => $out, 'scope_checked_at' => now()])->saveQuietly();

        return $out;
    }
}
