<?php

namespace App\Support\Social;

use App\Models\Connector;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok API for Business — Accounts API  cho kết nối "Kênh TikTok".
 * App developer (App ID + Secret) có quyền "TikTok Accounts"; mỗi kênh uỷ quyền 1 lần qua link uỷ quyền của app
 * → auth_code → /tt_user/oauth2/token/ (access token 1 ngày, refresh token 1 năm, open_id = business_id).
 * Kênh lưu trong credentials['accounts'][open_id] (mã hoá cùng khoá kết nối).
 */
class TikTokAccounts
{
    public const BASE = 'https://business-api.tiktok.com/open_api/v1.3/';

    /** Chỉ số kênh theo ngày (UTC, trễ 24–48 giờ, xem lại tối đa 60 ngày) */
    public const PROFILE_FIELDS = ['username', 'display_name', 'followers_count', 'video_views', 'unique_video_views', 'profile_views',
        'likes', 'comments', 'shares', 'daily_new_followers', 'daily_lost_followers', 'engaged_audience'];

    /** Chỉ số từng bài (lũy kế từ lúc đăng) */
    public const VIDEO_FIELDS = ['item_id', 'create_time', 'media_type', 'caption', 'share_url', 'is_ad', 'video_views', 'reach', 'likes', 'comments', 'shares', 'profile_views', 'new_followers'];

    public function __construct(private Connector $c) {}

    /** URL callback đăng ký trên app TikTok (TikTok bắt buộc https, kết thúc bằng "/", không query) */
    public static function redirectUri(): string
    {
        return rtrim(route('connectors.tiktok-social.callback'), '/').'/';
    }

    /** Link uỷ quyền: link "TikTok account holder authorization URL" của app + state chống CSRF + luôn hiện màn chọn quyền */
    public function authorizeUrl(string $state): string
    {
        $base = trim((string) $this->c->cred('auth_url'));
        if (! str_starts_with($base, 'https://')) {
            throw new RuntimeException('Chưa dán "TikTok account holder authorization URL" của app vào ô khoá kết nối.');
        }
        $base = preg_replace('/([?&])(state|disable_auto_auth)=[^&]*/', '$1', $base);

        return rtrim($base, '?&').(str_contains($base, '?') ? '&' : '?').http_build_query(['state' => $state, 'disable_auto_auth' => 1]);
    }

    private function app(): array
    {
        $id = (string) $this->c->cred('app_id');
        $secret = (string) $this->c->cred('app_secret');
        if ($id === '' || $secret === '') {
            throw new RuntimeException('Chưa điền App ID / Secret của app TikTok.');
        }

        return ['client_id' => $id, 'client_secret' => $secret];
    }

    private function check(Response $res): array
    {
        $j = $res->json() ?? [];
        if ($res->failed() || (int) ($j['code'] ?? -1) !== 0) {
            throw new RuntimeException('TikTok: '.($j['message'] ?? 'HTTP '.$res->status()).(isset($j['code']) ? ' (mã '.$j['code'].')' : ''), (int) ($j['code'] ?? 0));
        }

        return $j['data'] ?? [];
    }

    private function post(string $path, array $body): array
    {
        return $this->check(Http::acceptJson()->asJson()->timeout(30)->connectTimeout(8)->post(self::BASE.$path, $body));
    }

    public function get(string $path, string $token, array $q): array
    {
        return $this->check(Http::acceptJson()->withHeaders(['Access-Token' => $token])->timeout(40)->connectTimeout(8)
            ->retry(2, 800, throw: false)->get(self::BASE.$path, $q));
    }

    /** Đổi auth_code → token + open_id, dạng lưu trong credentials['accounts'] */
    public function exchange(string $code): array
    {
        return self::account($this->post('tt_user/oauth2/token/', $this->app() + ['grant_type' => 'authorization_code', 'auth_code' => $code, 'redirect_uri' => self::redirectUri()]));
    }

    private static function account(array $d): array
    {
        if (empty($d['access_token']) || empty($d['open_id'])) {
            throw new RuntimeException('TikTok không trả token / open_id.');
        }

        return ['open_id' => (string) $d['open_id'], 'access_token' => (string) $d['access_token'], 'refresh_token' => (string) ($d['refresh_token'] ?? ''),
            'expires_at' => now()->addSeconds((int) ($d['expires_in'] ?? 86400))->toIso8601String(),
            'refresh_expires_at' => now()->addSeconds((int) ($d['refresh_token_expires_in'] ?? 31536000))->toIso8601String(),
            'scope' => (string) ($d['scope'] ?? '')];
    }

    /** Token còn < 2 giờ thì làm mới (access token chỉ sống 1 ngày); trả account đã cập nhật */
    public function fresh(array $acc): array
    {
        if (Carbon::parse($acc['expires_at'] ?? '2000-01-01')->gt(now()->addHours(2))) {
            return $acc;
        }
        if (($acc['refresh_token'] ?? '') === '') {
            throw new RuntimeException('Kênh '.($acc['username'] ?? $acc['open_id']).' hết hạn uỷ quyền — thêm lại kênh.');
        }
        $new = self::account($this->post('tt_user/oauth2/refresh_token/', $this->app() + ['grant_type' => 'refresh_token', 'refresh_token' => $acc['refresh_token']]));

        return array_merge($acc, $new);
    }

    /** Hồ sơ + chỉ số theo ngày: ['username', 'display_name', 'followers_count', 'metrics' => [Y-m-d => [...]]] */
    public function profile(array $acc, ?Carbon $since = null, ?Carbon $until = null): array
    {
        $q = ['business_id' => $acc['open_id'], 'fields' => json_encode($since ? self::PROFILE_FIELDS : ['username', 'display_name', 'followers_count'])];
        if ($since) {
            $q += ['start_date' => $since->toDateString(), 'end_date' => $until->toDateString()];
        }
        $d = $this->get('business/get/', $acc['access_token'], $q);
        $d['metrics'] = collect($d['metrics'] ?? [])->keyBy('date')->all();

        return $d;
    }

    /** Bài đăng từ $since tới nay (mới → cũ), tối đa $max bài */
    public function videos(array $acc, Carbon $since, int $max = 300): array
    {
        $out = [];
        $cursor = null;
        do {
            $d = $this->get('business/video/list/', $acc['access_token'], array_filter(['business_id' => $acc['open_id'],
                'fields' => json_encode(self::VIDEO_FIELDS), 'max_count' => 20, 'cursor' => $cursor]));
            $old = false;
            foreach ($d['videos'] ?? [] as $v) {
                if ((int) ($v['create_time'] ?? 0) < $since->timestamp) {
                    $old = true;

                    continue;
                }
                $out[] = $v;
            }
            $cursor = $d['cursor'] ?? null;
        } while (! $old && ! empty($d['has_more']) && $cursor && count($out) < $max);

        return $out;
    }

    public static function kind(array $v): string
    {
        $t = strtoupper((string) ($v['media_type'] ?? ''));

        return str_contains($t, 'PHOTO') || str_contains($t, 'IMAGE') || str_contains($t, 'CAROUSEL') ? 'photo' : 'video';
    }
}
