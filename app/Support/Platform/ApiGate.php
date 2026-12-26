<?php

namespace App\Support\Platform;

use App\Models\Connector;
use Illuminate\Support\Facades\Cache;

/**
 * Giới hạn tốc độ chung cho mọi lần gọi API sàn (G36, 16/12/2026;).
 *
 * - Xô theo app × shop (TikTok tính giới hạn theo app + shop): kết nối hệ thống "tiktok:c{id}" / "shopee:c{id}", Booking KOL (app affiliate riêng) "tiktok:kol{id}".
 * - Cửa sổ 1 giây trong cache (Redis trên demo). Làn TƯƠNG TÁC (mặc định: đơn, tem, chat, KOL, người bấm) dùng cả xô, đầy thì chờ tối đa
 *   interactive_wait_ms rồi vẫn gọi — không chặn vận hành. Làn NỀN (ApiGate::background(fn): KM sàn, ảnh chụp đêm, gắn KM, đánh giá) chỉ dùng
 *   background_share của xô, giây trước bận thì nhường; chờ quá background_wait_ms hoặc đang nghỉ 429 → ném RateLimited để vòng lặp dừng.
 * - Gặp 429 / mã giới hạn: cờ nghỉ chung cho xô N giây (Retry-After nếu có); ghi nhật ký kết nối tối đa 1 dòng / phút.
 * - Đếm theo giờ (lượt gọi hệ thống / KOL, 429, lượt nền phải nhường) cho panel "Sức khoẻ API sàn". Lỗi cache không bao giờ chặn lần gọi.
 */
class ApiGate
{
    private static string $lane = 'interactive';

    /** Chạy $fn ở làn nền (việc chạy nền nhường việc vận hành) */
    public static function background(callable $fn): mixed
    {
        $old = self::$lane;
        self::$lane = 'background';
        try {
            return $fn();
        } finally {
            self::$lane = $old;
        }
    }

    public static function lane(): string { return self::$lane; }

    private static function cfg(string $provider): array
    {
        return (array) config('opg.platform_api.rate.'.$provider, []) + ['per_second' => 8, 'background_share' => 0.5, 'busy_share' => 0.8, 'cooldown' => 60,
            'interactive_wait_ms' => 2000, 'background_wait_ms' => 5000];
    }

    public static function bucketFor(Connector $c): string { return $c->provider.':c'.$c->id; }

    /**
     * Xin 1 lượt gọi. $source: opg | kol (đếm riêng). Làn nền có thể ném RateLimited.
     */
    public static function take(string $provider, string $bucket, ?int $connectorId, string $source = 'opg'): void
    {
        if (app()->runningUnitTests() && ! config('opg.platform_api.rate.in_tests')) return;
        $cfg = self::cfg($provider);
        $bg = self::$lane === 'background';
        try {
            $cool = (int) Cache::get('apigate:cool:'.$bucket, 0);
            if ($cool > time()) {
                if ($bg) {
                    self::stat($connectorId, 'deferred');
                    throw new RateLimited('Sàn đang giới hạn tốc độ (too many requests) — việc nền tạm nghỉ '.($cool - time()).' giây.');
                }
                usleep(min(1000, ($cool - time()) * 1000) * 1000); // vận hành: chờ ngắn rồi vẫn gọi
            }
            $per = max(1, (int) $cfg['per_second']);
            $limit = $bg ? max(1, (int) floor($per * (float) $cfg['background_share'])) : $per;
            $maxWait = (int) ($bg ? $cfg['background_wait_ms'] : $cfg['interactive_wait_ms']);
            $waited = 0;
            while (true) {
                $sec = time();
                $key = 'apigate:w:'.$bucket.':'.$sec;
                $busyPrev = $bg && (int) Cache::get('apigate:w:'.$bucket.':'.($sec - 1), 0) >= $per * (float) $cfg['busy_share'];
                if (! $busyPrev) {
                    Cache::add($key, 0, 5);
                    $n = (int) Cache::increment($key);
                    if ($n <= $limit) break;
                    Cache::decrement($key); // không giữ chỗ khi phải chờ
                }
                if ($waited >= $maxWait) {
                    if ($bg) {
                        self::stat($connectorId, 'deferred');
                        throw new RateLimited('Xô gọi API sàn đang đầy (too many requests) — việc nền nhường việc vận hành, lượt sau làm tiếp.');
                    }
                    break; // vận hành: quá hạn chờ thì vẫn gọi
                }
                if ($bg && $waited === 0) self::stat($connectorId, 'yielded');
                $ms = 1000 - (int) (fmod(microtime(true), 1) * 1000) + random_int(5, 60);
                usleep($ms * 1000);
                $waited += $ms;
            }
        } catch (RateLimited $e) {
            throw $e;
        } catch (\Throwable) {
            // cache lỗi → không chặn lần gọi
        }
        self::stat($connectorId, $source === 'kol' ? 'kol' : 'calls');
    }

    /** Sàn báo vượt giới hạn: đặt cờ nghỉ chung cho xô + đếm + ghi nhật ký kết nối (≤ 1 dòng / phút) */
    public static function tripped(string $provider, string $bucket, ?int $connectorId, ?int $retryAfter = null, string $detail = ''): void
    {
        try {
            $secs = max(5, $retryAfter ?: (int) self::cfg($provider)['cooldown']);
            Cache::put('apigate:cool:'.$bucket, time() + $secs, $secs + 5);
            self::stat($connectorId, 'r429');
            if ($connectorId && Cache::add('apigate:logged:'.$bucket, 1, 60)) {
                Connector::find($connectorId)?->log('ratelimit', 'Sàn báo vượt giới hạn tốc độ ('.$bucket.') — việc nền nghỉ '.$secs.' giây'.($detail !== '' ? ': '.mb_substr($detail, 0, 200) : ''), 'warning');
            }
        } catch (\Throwable) {
        }
    }

    /** Thông điệp / mã lỗi là giới hạn tốc độ? (HTTP 429, TikTok 36009010, Shopee error_rate_limit…) */
    public static function isRateLimit(string $message, int $status = 0): bool
    {
        return $status === 429 || (bool) preg_match('/rate.?limit|too many|\b429\b|frequen|exceed.*(limit|quota)|36009010/i', $message);
    }

    // ---------------- Đếm theo giờ ----------------

    public const FIELDS = ['calls', 'kol', 'r429', 'yielded', 'deferred'];

    private static function stat(?int $connectorId, string $field): void
    {
        if (! $connectorId) return;
        try {
            $key = 'apigate:st:'.$connectorId.':'.now()->format('YmdH').':'.$field;
            Cache::add($key, 0, 26 * 3600);
            Cache::increment($key);
        } catch (\Throwable) {
        }
    }

    /**
     * Tổng N giờ gần nhất theo kết nối: [connector_id => [calls, kol, r429, yielded, deferred, cooling (giây còn nghỉ)]]
     * @param list<int> $connectorIds
     */
    public static function health(array $connectorIds, int $hours = 24): array
    {
        $keys = [];
        foreach ($connectorIds as $id) {
            for ($h = 0; $h < $hours; $h++) {
                $hk = now()->subHours($h)->format('YmdH');
                foreach (self::FIELDS as $f) $keys[] = 'apigate:st:'.$id.':'.$hk.':'.$f;
            }
        }
        $vals = $keys ? Cache::many($keys) : [];
        $out = [];
        foreach ($connectorIds as $id) $out[$id] = array_fill_keys(self::FIELDS, 0);
        foreach ($vals as $k => $v) {
            [, , $id, , $f] = explode(':', $k);
            $out[(int) $id][$f] += (int) $v;
        }
        foreach ($connectorIds as $id) {
            $c = Connector::find($id);
            $cool = $c ? (int) Cache::get('apigate:cool:'.self::bucketFor($c), 0) : 0;
            $out[$id]['cooling'] = max(0, $cool - time());
        }

        return $out;
    }
}
