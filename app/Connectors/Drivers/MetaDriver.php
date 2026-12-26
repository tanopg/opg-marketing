<?php

namespace App\Connectors\Drivers;

use App\Models\{Connector, SocialDaily, SocialPost};
use App\Support\Social\MetaGraph;
use Illuminate\Support\Carbon;

/**
 * Kết nối Facebook Page qua Meta Graph API  — chỉ admin sàn.
 * Kéo số liệu organic + ads của Page theo ngày và từng bài vào social_daily / social_posts cho tab Marketing › Báo cáo,
 * kèm tài khoản Instagram doanh nghiệp gắn với từng Page (cùng token, thêm quyền instagram_basic + instagram_manage_insights).
 */
class MetaDriver extends Driver
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function key(): string { return 'meta'; }

    public function label(): string { return 'Facebook Page (Graph API)'; }

    public function description(): string { return 'Số liệu Fanpage và Instagram gắn với Page: views (organic / quảng cáo với Facebook), người xem, tương tác, truy cập trang, follow, từng bài — cho Marketing › Báo cáo.'; }

    public function group(): string { return 'marketing'; }

    public function credentialFields(): array
    {
        return [
            ['key' => 'token', 'label' => 'Access token', 'secret' => true, 'required' => true,
                'help' => 'Token System User (không hết hạn) hoặc token người dùng dài hạn của app Meta, có quyền pages_show_list, pages_read_engagement, read_insights, pages_read_user_content (thêm instagram_basic, instagram_manage_insights để lấy Instagram gắn với Page) và được tick các Page cần báo cáo.'],
            ['key' => 'app_id', 'label' => 'App ID (tuỳ chọn)', 'help' => 'Điền cùng App Secret để hệ thống tự gia hạn token người dùng trước khi hết hạn.'],
            ['key' => 'app_secret', 'label' => 'App Secret (tuỳ chọn)', 'secret' => true],
        ];
    }

    public function settingFields(): array
    {
        return [
            ['key' => 'pages', 'label' => 'ID Page cần lấy', 'help' => 'Cách nhau dấu phẩy. Trống = mọi Page token đọc được.'],
            ['key' => 'days', 'label' => 'Số ngày kéo lại mỗi lần', 'default' => '7', 'help' => 'Số bài và số theo ngày của N ngày gần nhất được kéo lại (bài cũ vẫn tăng views).'],
        ];
    }

    public function streams(): array { return ['social' => 'Số liệu Page + bài']; }

    public function test(Connector $c): string
    {
        $g = new MetaGraph($c);
        $ext = rescue(fn () => $g->extend(), null, false);
        $pages = $g->pages();
        if (! $pages) throw new \RuntimeException('Token không đọc được Page nào — kiểm tra quyền pages_show_list và đã tick Page khi cấp quyền cho app.');

        $ig = array_map(fn ($p) => '@'.$p['ig']['username'], array_filter($pages, fn ($p) => $p['ig'] ?? null));

        return 'Đọc được '.count($pages).' Page: '.implode(', ', array_column($pages, 'name')).'.'.($ig ? ' Instagram: '.implode(', ', $ig).'.' : '').($ext ? ' '.$ext : '');
    }

    public function sync(Connector $c, string $stream): array
    {
        $g = new MetaGraph($c);
        rescue(fn () => $g->extend(), null, true); // gia hạn token nếu có app_id + secret; lỗi gia hạn không chặn đồng bộ
        $days = max(1, min(90, (int) $c->setting('days', 7)));
        $until = now(self::TZ)->startOfDay();
        $since = $until->copy()->subDays($days);
        $stats = ['pages' => 0, 'days' => 0, 'posts' => 0, 'instagram' => 0, 'skipped' => []];

        foreach ($g->pages() as $pid => $page) {
            $stats['pages']++;
            $perDay = [];
            foreach ($g->posts($pid, $page['token'], $since) as $p) {
                $at = Carbon::parse($p['created_time'])->timezone(self::TZ);
                if ($at->lt($since)) continue;
                $kind = $this->savePost($c, $pid, $page['name'], $p);
                $d = $at->toDateString();
                $perDay[$d]['posts'] = ($perDay[$d]['posts'] ?? 0) + 1;
                if ($kind === 'photo') $perDay[$d]['posts_photo'] = ($perDay[$d]['posts_photo'] ?? 0) + 1;
                if (in_array($kind, ['video', 'live'], true)) $perDay[$d]['posts_video'] = ($perDay[$d]['posts_video'] ?? 0) + 1;
                $stats['posts']++;
            }

            $ins = $g->pageDaily($pid, $page['token'], $since, $until);
            foreach (array_unique(array_merge(array_keys($ins), array_keys($perDay))) as $d) {
                if ($d < $since->toDateString() || $d > $until->toDateString()) continue;
                $m = $ins[$d] ?? [];
                $organic = $m['page_media_view:organic'] ?? ($m['page_media_view'] ?? 0);
                SocialDaily::updateOrCreate(['connector_id' => $c->id, 'platform' => 'facebook', 'channel_id' => $pid, 'date' => $d], [
                    'channel_name' => $page['name'], 'views' => $m['page_media_view'] ?? 0, 'views_organic' => $organic, 'views_ads' => $m['page_media_view:ads'] ?? 0,
                    'reach' => $m['page_total_media_view_unique'] ?? 0, 'engagement' => $m['page_post_engagements'] ?? 0, 'page_visits' => $m['page_views_total'] ?? 0,
                    'follows' => $m['page_daily_follows_unique'] ?? 0,
                    'posts' => $perDay[$d]['posts'] ?? 0, 'posts_photo' => $perDay[$d]['posts_photo'] ?? 0, 'posts_video' => $perDay[$d]['posts_video'] ?? 0,
                ]);
                $stats['days']++;
            }


            if ($page['ig'] ?? null) {
                try {
                    $this->syncInstagram($c, $g, $page['ig'], $page['token'], $since, $until, $stats);
                    $stats['instagram']++;
                } catch (\RuntimeException $e) {
                    $stats['skipped'][] = '@'.$page['ig']['username'].': '.$e->getMessage(); // lỗi Instagram không chặn Facebook
                }
            }
        }

        return array_filter(['pages' => $stats['pages'], 'instagram' => $stats['instagram'], 'posts' => $stats['posts'], 'order_posts' => $stats['order_posts'] ?? 0, 'days' => $stats['days'],
            'updated' => $stats['days'] + $stats['posts'], 'skipped' => $stats['skipped'] ? implode('; ', $stats['skipped']) : null], fn ($v) => $v !== null);
    }

    /** Ghi 1 bài Facebook (kèm insights) vào social_posts; trả loại bài */
    private function savePost(Connector $c, string $pid, string $pageName, array $p): string
    {
        $kind = MetaGraph::kind($p);
        SocialPost::updateOrCreate(['connector_id' => $c->id, 'external_id' => (string) $p['id']], [
            'platform' => 'facebook', 'channel_id' => $pid, 'channel_name' => $pageName, 'posted_at' => Carbon::parse($p['created_time'])->utc(), 'kind' => $kind,
            'caption' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($p['message'] ?? ''))), 0, 500) ?: null,
            'permalink' => mb_substr((string) ($p['permalink_url'] ?? ''), 0, 500) ?: null,
            'views' => $p['_ins']['organic'] + $p['_ins']['ads'], 'views_organic' => $p['_ins']['organic'], 'views_ads' => $p['_ins']['ads'], 'reach' => $p['_ins']['reach'], 'clicks' => $p['_ins']['clicks'],
            'reactions' => (int) ($p['reactions']['summary']['total_count'] ?? 0), 'comments' => (int) ($p['comments']['summary']['total_count'] ?? 0),
            'shares' => (int) ($p['shares']['count'] ?? 0), 'synced_at' => now(),
        ]);

        return $kind;
    }

    /**
     * Tài khoản Instagram doanh nghiệp gắn với Page (cần quyền instagram_basic + instagram_manage_insights).
     * Instagram không tách organic / ads → views_organic = views_ads = 0, báo cáo hiện "—".
     */
    private function syncInstagram(Connector $c, MetaGraph $g, array $ig, string $token, Carbon $since, Carbon $until, array &$stats): void
    {
        $name = '@'.$ig['username'];
        $perDay = [];
        foreach ($g->igMedia($ig['id'], $token, $since) as $m) {
            $at = Carbon::parse($m['timestamp'])->timezone(self::TZ);
            $kind = MetaGraph::igKind($m);
            $ins = $m['_ins'];
            SocialPost::updateOrCreate(['connector_id' => $c->id, 'external_id' => 'ig_'.$m['id']], [
                'platform' => 'instagram', 'channel_id' => $ig['id'], 'channel_name' => $name, 'posted_at' => $at->copy()->utc(), 'kind' => $kind,
                'caption' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($m['caption'] ?? ''))), 0, 500) ?: null,
                'permalink' => mb_substr((string) ($m['permalink'] ?? ''), 0, 500) ?: null,
                'views' => $ins['views'] ?? 0, 'views_organic' => 0, 'views_ads' => 0, 'reach' => $ins['reach'] ?? 0, 'clicks' => 0,
                'reactions' => $ins['likes'] ?? (int) ($m['like_count'] ?? 0), 'comments' => $ins['comments'] ?? (int) ($m['comments_count'] ?? 0),
                'shares' => $ins['shares'] ?? 0, 'synced_at' => now(),
            ]);
            $d = $at->toDateString();
            $perDay[$d]['posts'] = ($perDay[$d]['posts'] ?? 0) + 1;
            $perDay[$d]['posts_'.$kind] = ($perDay[$d]['posts_'.$kind] ?? 0) + 1;
            $stats['posts']++;
        }

        $ins = $g->igDaily($ig['id'], $token, $since, $until);
        foreach (array_unique(array_merge(array_keys($ins), array_keys($perDay))) as $d) {
            if ($d < $since->toDateString() || $d > $until->toDateString()) continue;
            $m = $ins[$d] ?? [];
            SocialDaily::updateOrCreate(['connector_id' => $c->id, 'platform' => 'instagram', 'channel_id' => $ig['id'], 'date' => $d], array_filter([
                'channel_name' => $name, 'views' => $m['views'] ?? 0, 'views_organic' => 0, 'views_ads' => 0, 'reach' => $m['reach'] ?? 0,
                'engagement' => $m['engagement'] ?? 0, 'page_visits' => $m['profile_views'] ?? 0, 'follows' => $m['follows'] ?? 0,
                'followers' => $d === $until->toDateString() ? $ig['followers'] : null,
                'posts' => $perDay[$d]['posts'] ?? 0, 'posts_photo' => $perDay[$d]['posts_photo'] ?? 0, 'posts_video' => $perDay[$d]['posts_video'] ?? 0,
            ], fn ($v) => $v !== null));
            $stats['days']++;
        }
    }

    public function color(): string { return 'p-tag-blue'; }
}
