<?php

namespace App\Support\Social;

use App\Models\Connector;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi Meta Graph API cho kết nối Facebook Page .
 * Token người dùng (dài hạn hoặc System User) → token từng Page (me/accounts) → insights Page theo ngày + bài.
 * Ngày của insights Page: Graph trả end_time 07:00/08:00 UTC của ngày sau → ngày số liệu = end_time − 1 ngày.
 */
class MetaGraph
{
    public const VERSION = 'v25.0';

    public function __construct(private Connector $c) {}

    private function base(): string { return 'https://graph.facebook.com/'.(string) ($this->c->cred('version') ?: self::VERSION).'/'; }

    public function get(string $path, array $q = [], ?string $token = null): array
    {
        $full = str_starts_with($path, 'http'); // link paging.next đã kèm sẵn token + tham số
        if (! $full) {
            $tok = $token ?? (string) $this->c->cred('token');
            if ($tok !== '') $q['access_token'] = $tok;
        }
        $res = Http::acceptJson()->timeout(40)->connectTimeout(8)->retry(2, 800, throw: false)
            ->get($full ? $path : $this->base().ltrim($path, '/'), $full ? [] : $q);
        $j = $res->json() ?? [];
        if ($res->failed() || isset($j['error'])) {
            $e = $j['error'] ?? [];
            throw new RuntimeException('Facebook: '.($e['message'] ?? 'HTTP '.$res->status()).(isset($e['code']) ? ' (mã '.$e['code'].')' : ''), (int) ($e['code'] ?? 0));
        }

        return $j;
    }

    /** Đọc hết các trang kết quả, tối đa $max dòng */
    public function all(string $path, array $q = [], ?string $token = null, int $max = 500): array
    {
        $out = [];
        $j = $this->get($path, $q, $token);
        while (true) {
            array_push($out, ...($j['data'] ?? []));
            if (count($out) >= $max || ! ($j = $this->nextPage($j, $path, $q, $token))) break;
        }

        return $out;
    }

    /**
     * Trang sau: gọi lại đúng đường dẫn + tham số với con trỏ `after`. Không theo link paging.next: Meta trả link ở phiên bản Graph
     * mới hơn (v27 khi gọi v25) và gọi link đó bằng token Page báo "(#200) Provide valid app ID" (kéo bù 90 ngày).
     */
    private function nextPage(array $j, string $path, array $q, ?string $token): ?array
    {
        if (! isset($j['paging']['next'])) return null;
        $after = $j['paging']['cursors']['after'] ?? null;

        return $after ? $this->get($path, ['after' => $after] + $q, $token) : $this->get($j['paging']['next']);
    }

    /**
     * Page token đọc được: [id => [name, token, ig]] — lọc theo cài đặt "pages" (ID cách nhau dấu phẩy, trống = tất cả).
     * ig = tài khoản Instagram doanh nghiệp gắn với Page ([id, username, followers]) khi token có quyền instagram_basic, không có thì null.
     */
    public function pages(): array
    {
        $want = array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $this->c->setting('pages', ''))));
        $out = [];
        foreach ($this->all('me/accounts', ['fields' => 'id,name,access_token,instagram_business_account{id,username,followers_count}', 'limit' => 100]) as $p) {
            if ($want && ! in_array((string) $p['id'], $want, true)) continue;
            $ig = $p['instagram_business_account'] ?? null;
            $out[(string) $p['id']] = ['name' => (string) ($p['name'] ?? $p['id']), 'token' => (string) ($p['access_token'] ?? ''),
                'ig' => isset($ig['id']) ? ['id' => (string) $ig['id'], 'username' => (string) ($ig['username'] ?? $ig['id']), 'followers' => isset($ig['followers_count']) ? (int) $ig['followers_count'] : null] : null];
        }

        return $out;
    }

    /**
     * Insights theo ngày của 1 Page: [Y-m-d => [metric => số]]. page_media_view tách organic / ads (breakdown is_from_ads).
     * Gọi theo cửa sổ ≤ 30 ngày (giới hạn Graph).
     */
    public function pageDaily(string $pageId, string $token, Carbon $since, Carbon $until): array
    {
        $rows = [];
        $metrics = ['page_media_view' => ['breakdown' => 'is_from_ads', 'metric_type' => 'total_value'], 'page_total_media_view_unique' => [],
            'page_post_engagements' => [], 'page_views_total' => [], 'page_daily_follows_unique' => []];
        for ($s = $since->copy(); $s->lte($until); $s = $e) {
            $e = $s->copy()->addDays(30)->min($until->copy()->addDay());
            foreach ($metrics as $m => $extra) {
                try {
                    $j = $this->get($pageId.'/insights', ['metric' => $m, 'period' => 'day', 'since' => $s->toDateString(), 'until' => $e->toDateString()] + $extra, $token);
                } catch (RuntimeException $ex) {
                    if ($ex->getCode() === 100) continue; // chỉ số bị Meta bỏ / Page chưa có → bỏ qua chỉ số đó
                    throw $ex;
                }
                foreach ($j['data'] ?? [] as $it) {
                    foreach ($it['values'] ?? [] as $v) {
                        if (! isset($v['end_time'])) continue;
                        $d = Carbon::parse($v['end_time'])->utc()->subDay()->toDateString();
                        $val = (int) (is_array($v['value'] ?? null) ? array_sum($v['value']) : ($v['value'] ?? 0));
                        if (array_key_exists('is_from_ads', $v)) {
                            $k = in_array((string) $v['is_from_ads'], ['1', 'true'], true) ? 'ads' : 'organic';
                            $rows[$d][$m.':'.$k] = ($rows[$d][$m.':'.$k] ?? 0) + $val;
                            $rows[$d][$m] = ($rows[$d][$m] ?? 0) + $val;
                        } else {
                            $rows[$d][$m] = $val;
                        }
                    }
                }
            }
            if ($e->gt($until)) break;
        }

        return $rows;
    }

    /** Bài của Page đăng từ $since (kèm số tổng hợp + insights từng bài) */
    public function posts(string $pageId, string $token, Carbon $since, int $max = 300): array
    {
        $out = [];
        $list = $this->all($pageId.'/posts', ['fields' => self::POST_FIELDS, 'since' => $since->copy()->subDay()->timestamp, 'limit' => 100], $token, $max);
        foreach ($list as $p) {
            $out[] = $this->withInsights($p, $token);
        }

        return $out;
    }

    private const POST_FIELDS = 'id,created_time,message,permalink_url,status_type,attachments{media_type,type},shares,comments.summary(true).limit(0),reactions.summary(true).limit(0)';

    /** 1 bài theo ID (bài cũ / bài quảng cáo có đơn — không nằm trong /posts gần đây); không đọc được thì null */
    public function post(string $postId, string $token): ?array
    {
        try {
            return $this->withInsights($this->get($postId, ['fields' => self::POST_FIELDS], $token), $token);
        } catch (RuntimeException) {
            return null;
        }
    }

    /** Gắn insights từng bài: views organic / ads, người xem, click */
    private function withInsights(array $p, string $token): array
    {
        $ins = ['organic' => 0, 'ads' => 0, 'reach' => 0, 'clicks' => 0];
        foreach (['post_media_view' => ['breakdown' => 'is_from_ads'], 'post_total_media_view_unique' => [], 'post_clicks' => []] as $m => $extra) {
            try {
                $j = $this->get($p['id'].'/insights', ['metric' => $m] + $extra, $token);
            } catch (RuntimeException) {
                continue; // bài chia sẻ / bài cũ có thể không có insights
            }
            foreach ($j['data'] ?? [] as $it) {
                foreach ($it['values'] ?? [] as $v) {
                    $val = (int) (is_array($v['value'] ?? null) ? array_sum($v['value']) : ($v['value'] ?? 0));
                    if ($m === 'post_media_view') {
                        $ins[array_key_exists('is_from_ads', $v) && in_array((string) $v['is_from_ads'], ['1', 'true'], true) ? 'ads' : 'organic'] += $val;
                    } else {
                        $ins[$m === 'post_clicks' ? 'clicks' : 'reach'] = $val;
                    }
                }
            }
        }

        return $p + ['_ins' => $ins];
    }

    /**
     * Insights Instagram theo ngày: [Y-m-d => [views, reach, engagement, profile_views, follows]].
     * views / reach / total_interactions / profile_views chỉ trả dạng total_value → gọi từng ngày (since/until = 0h–24h giờ VN).
     * follower_count (follow mới mỗi ngày, chỉ 30 ngày gần nhất) trả chuỗi theo ngày; end_time là mốc đầu ngày theo giờ Meta → lấy ngày UTC của end_time.
     */
    public function igDaily(string $igId, string $token, Carbon $since, Carbon $until): array
    {
        $rows = [];
        $map = ['views' => 'views', 'reach' => 'reach', 'total_interactions' => 'engagement', 'profile_views' => 'profile_views'];
        for ($d = $since->copy(); $d->lte($until); $d->addDay()) {
            $j = $this->get($igId.'/insights', ['metric' => implode(',', array_keys($map)), 'period' => 'day', 'metric_type' => 'total_value',
                'since' => $d->timestamp, 'until' => $d->copy()->addDay()->timestamp], $token);
            foreach ($j['data'] ?? [] as $it) {
                if (isset($map[$it['name'] ?? ''])) $rows[$d->toDateString()][$map[$it['name']]] = (int) ($it['total_value']['value'] ?? 0);
            }
        }
        try {
            $j = $this->get($igId.'/insights', ['metric' => 'follower_count', 'period' => 'day', 'since' => $since->copy()->max(now()->subDays(29))->timestamp, 'until' => $until->copy()->addDay()->timestamp], $token);
            foreach ($j['data'][0]['values'] ?? [] as $v) {
                if (isset($v['end_time'])) $rows[Carbon::parse($v['end_time'])->utc()->toDateString()]['follows'] = (int) ($v['value'] ?? 0);
            }
        } catch (RuntimeException) {
            // follower_count chỉ có với tài khoản ≥ 100 follow
        }

        return $rows;
    }

    /** Bài Instagram (feed, reels) đăng từ $since kèm insights từng bài: views, reach, likes, comments, shares, saved */
    public function igMedia(string $igId, string $token, Carbon $since, int $max = 300): array
    {
        $out = [];
        $q = ['fields' => 'id,caption,media_type,media_product_type,permalink,timestamp,like_count,comments_count', 'limit' => 50];
        $j = $this->get($igId.'/media', $q, $token);
        while (true) {
            foreach ($j['data'] ?? [] as $m) {
                if (Carbon::parse($m['timestamp'])->lt($since) || count($out) >= $max) return $out; // /media trả mới → cũ
                $ins = [];
                try {
                    foreach ($this->get($m['id'].'/insights', ['metric' => 'views,reach,likes,comments,shares,saved'], $token)['data'] ?? [] as $it) {
                        $ins[$it['name']] = (int) ($it['values'][0]['value'] ?? 0);
                    }
                } catch (RuntimeException) {
                    // bài trước khi chuyển tài khoản doanh nghiệp không có insights
                }
                $out[] = $m + ['_ins' => $ins];
            }
            if (! ($j = $this->nextPage($j, $igId.'/media', $q, $token))) return $out;
        }
    }

    /** Loại bài Instagram: reels / video → video, ảnh / album → photo */
    public static function igKind(array $m): string
    {
        return in_array(strtoupper((string) ($m['media_type'] ?? '')), ['VIDEO', 'REELS'], true) || strtoupper((string) ($m['media_product_type'] ?? '')) === 'REELS' ? 'video' : 'photo';
    }

    /** Loại bài: live / video / photo / text */
    public static function kind(array $p): string
    {
        $types = collect($p['attachments']['data'] ?? [])->flatMap(fn ($a) => [strtolower((string) ($a['type'] ?? '')), strtolower((string) ($a['media_type'] ?? ''))])->filter();
        $st = strtolower((string) ($p['status_type'] ?? ''));
        if ($types->contains(fn ($t) => str_contains($t, 'live'))) return 'live';
        if (str_contains($st, 'video') || $types->contains(fn ($t) => str_contains($t, 'video') || str_contains($t, 'reel'))) return 'video';
        if (str_contains($st, 'photo') || $types->contains(fn ($t) => in_array($t, ['photo', 'album', 'cover_photo', 'profile_media'], true))) return 'photo';

        return 'text';
    }

    /**
     * Đổi token người dùng sang dài hạn (~60 ngày) khi có App ID + App Secret; ghi hạn vào kết nối.
     * Token System User không hết hạn → debug_token trả expires_at = 0 → bỏ qua.
     */
    public function extend(): ?string
    {
        $id = (string) $this->c->cred('app_id');
        $secret = (string) $this->c->cred('app_secret');
        if ($id === '' || $secret === '') return null;
        $dbg = $this->get('debug_token', ['input_token' => (string) $this->c->cred('token')], $id.'|'.$secret)['data'] ?? [];
        $exp = (int) ($dbg['expires_at'] ?? 0);
        if ($exp === 0) {
            $this->c->forceFill(['token_expires_at' => null])->save();

            return 'Token không hết hạn.';
        }
        if ($exp > now()->addDays(15)->timestamp && $this->c->token_expires_at) return null;
        $j = $this->get('oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => $id, 'client_secret' => $secret, 'fb_exchange_token' => (string) $this->c->cred('token')], '');
        $creds = $this->c->credentials ?? [];
        $creds['token'] = (string) $j['access_token'];
        $this->c->forceFill(['credentials' => $creds, 'token_expires_at' => isset($j['expires_in']) ? now()->addSeconds((int) $j['expires_in']) : now()->addDays(60)])->save();

        return 'Đã gia hạn token tới '.$this->c->token_expires_at->format('d/m/Y').'.';
    }
}
