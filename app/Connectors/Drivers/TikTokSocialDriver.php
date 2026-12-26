<?php

namespace App\Connectors\Drivers;

use App\Models\Connector;
use App\Models\SocialDaily;
use App\Models\SocialPost;
use App\Support\Social\TikTokAccounts;
use Illuminate\Support\Carbon;

/**
 * Kênh TikTok qua TikTok API for Business — Accounts API  — chỉ admin sàn.
 * 1 kết nối = 1 app developer, nhiều kênh (mỗi kênh uỷ quyền 1 lần, lưu credentials['accounts']).
 * Kéo chỉ số kênh theo ngày + từng bài vào social_daily / social_posts (platform = tiktok) cho Marketing › Báo cáo.
 * TikTok không tách views organic / quảng cáo → chỉ ghi tổng (views), organic / ads để 0.
 */
class TikTokSocialDriver extends Driver
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function key(): string
    {
        return 'tiktok_social';
    }

    public function label(): string
    {
        return 'Kênh TikTok (Accounts API)';
    }

    public function description(): string
    {
        return 'Số liệu kênh TikTok: views, người xem, tương tác, xem hồ sơ, follow mới / tổng follow, từng video — cho Marketing › Báo cáo. Nhiều kênh trong 1 kết nối.';
    }

    public function group(): string
    {
        return 'marketing';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'app_id', 'label' => 'App ID', 'required' => true, 'help' => 'business-api.tiktok.com › My Apps › app › Basic Information. App phải có quyền "TikTok Accounts" (đã nộp đơn Accounts API và được duyệt).'],
            ['key' => 'app_secret', 'label' => 'Secret', 'secret' => true, 'required' => true],
            ['key' => 'auth_url', 'label' => 'TikTok account holder authorization URL', 'required' => true,
                'help' => 'Cùng trang Basic Information. Redirect URL khai trên app phải đúng link callback ghi ở tab Tổng quan của kết nối này.'],
        ];
    }

    public function settingFields(): array
    {
        return [['key' => 'days', 'label' => 'Số ngày kéo lại mỗi lần', 'default' => '7', 'help' => 'Tối đa 60 (giới hạn TikTok). Số theo ngày của TikTok trễ 24–48 giờ.']];
    }

    public function streams(): array
    {
        return ['social' => 'Số liệu kênh + video'];
    }

    /** @return array<string, array> open_id => account */
    public static function accounts(Connector $c): array
    {
        return (array) $c->cred('accounts', []);
    }

    /** Lưu lại 1 kênh (token mới / tên mới) vào khoá kết nối */
    public static function saveAccount(Connector $c, array $acc): void
    {
        $creds = $c->credentials ?? [];
        $creds['accounts'][$acc['open_id']] = $acc;
        $c->forceFill(['credentials' => $creds])->save();
    }

    public function test(Connector $c): string
    {
        $api = new TikTokAccounts($c);
        if (! self::accounts($c)) {
            throw new \RuntimeException('Chưa có kênh nào — bấm "Thêm kênh TikTok" rồi đăng nhập TikTok của kênh để uỷ quyền.');
        }
        $names = [];
        foreach (self::accounts($c) as $acc) {
            $acc = $api->fresh($acc);
            $p = $api->profile($acc);
            $acc['username'] = $p['username'] ?? ($acc['username'] ?? null);
            self::saveAccount($c, $acc);
            $names[] = '@'.($p['username'] ?? $acc['open_id']).' ('.number_format((int) ($p['followers_count'] ?? 0), 0, ',', '.').' follow)';
        }

        return 'Đọc được '.count($names).' kênh: '.implode(', ', $names).'.';
    }

    public function sync(Connector $c, string $stream): array
    {
        $stats = ['accounts' => 0, 'days' => 0, 'posts' => 0];
        $errors = [];

        foreach (self::accounts($c) as $acc) {
            try {
                $this->syncAccount($c, $acc, $stats);
            } catch (\Throwable $e) {
                $errors[] = '@'.($acc['username'] ?? $acc['open_id']).': '.$e->getMessage();
            }
        }
        if ($errors && ! $stats['accounts']) {
            throw new \RuntimeException(implode(' · ', $errors));
        }

        return ['accounts' => $stats['accounts'], 'posts' => $stats['posts'], 'days' => $stats['days'], 'updated' => $stats['days'] + $stats['posts']]
            + ($errors ? ['skipped' => implode(' · ', $errors)] : []);
    }

    /**
     * Kéo số 1 kênh (N ngày gần nhất + bài trong khoảng đó) vào social_daily / social_posts.
     * Dùng cho lượt đồng bộ và ngay sau khi thêm kênh (kênh mới có trên báo cáo luôn, không chờ lịch 06:45).
     *
     * @param  array{accounts: int, days: int, posts: int}  $stats
     */
    public function syncAccount(Connector $c, array $acc, array &$stats = ['accounts' => 0, 'days' => 0, 'posts' => 0]): void
    {
        $api = new TikTokAccounts($c);
        $days = max(1, min(60, (int) $c->setting('days', 7)));
        $until = now(self::TZ)->startOfDay()->subDay();
        $since = $until->copy()->subDays($days - 1);

        $acc = $api->fresh($acc);
        $p = $api->profile($acc, $since, $until);
        $acc['username'] = $p['username'] ?? ($acc['username'] ?? null);
        $acc['display_name'] = $p['display_name'] ?? ($acc['display_name'] ?? null);
        self::saveAccount($c, $acc);

        $stats['accounts']++;
        $cid = (string) $acc['open_id'];
        $name = '@'.($acc['username'] ?: $cid);

        $perDay = [];
        foreach ($api->videos($acc, $since->copy()->startOfDay()) as $v) {
            $at = Carbon::createFromTimestamp((int) $v['create_time'])->timezone(self::TZ);
            $kind = TikTokAccounts::kind($v);
            SocialPost::updateOrCreate(['connector_id' => $c->id, 'external_id' => (string) $v['item_id']], [
                'platform' => 'tiktok', 'channel_id' => $cid, 'channel_name' => $name, 'posted_at' => $at->copy()->utc(), 'kind' => $kind,
                'caption' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($v['caption'] ?? ''))), 0, 500) ?: null,
                'permalink' => mb_substr((string) ($v['share_url'] ?? ''), 0, 500) ?: null,
                'views' => (int) ($v['video_views'] ?? 0), 'views_organic' => 0, 'views_ads' => 0, 'reach' => (int) ($v['reach'] ?? 0),
                'reactions' => (int) ($v['likes'] ?? 0), 'comments' => (int) ($v['comments'] ?? 0), 'shares' => (int) ($v['shares'] ?? 0),
                'clicks' => (int) ($v['profile_views'] ?? 0), 'synced_at' => now(),
            ]);
            $d = $at->toDateString();
            $perDay[$d]['posts'] = ($perDay[$d]['posts'] ?? 0) + 1;
            $perDay[$d]['posts_'.$kind] = ($perDay[$d]['posts_'.$kind] ?? 0) + 1;
            $stats['posts']++;
        }

        foreach (array_unique(array_merge(array_keys($p['metrics']), array_keys($perDay))) as $d) {
            if ($d < $since->toDateString() || $d > $until->toDateString()) {
                continue;
            }
            $m = $p['metrics'][$d] ?? [];
            SocialDaily::updateOrCreate(['connector_id' => $c->id, 'platform' => 'tiktok', 'channel_id' => $cid, 'date' => $d], [
                'channel_name' => $name, 'views' => (int) ($m['video_views'] ?? 0), 'views_organic' => 0, 'views_ads' => 0,
                'reach' => (int) ($m['unique_video_views'] ?? 0), 'engagement' => (int) ($m['likes'] ?? 0) + (int) ($m['comments'] ?? 0) + (int) ($m['shares'] ?? 0),
                'page_visits' => (int) ($m['profile_views'] ?? 0), 'follows' => (int) ($m['daily_new_followers'] ?? 0),
                'followers' => isset($m['followers_count']) ? (int) $m['followers_count'] : null,
                'posts' => $perDay[$d]['posts'] ?? 0, 'posts_photo' => $perDay[$d]['posts_photo'] ?? 0, 'posts_video' => $perDay[$d]['posts_video'] ?? 0,
            ]);
            $stats['days']++;
        }
    }

    public function color(): string
    {
        return 'p-tag-gray';
    }
}
