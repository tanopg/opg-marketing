<?php

namespace App\Support\Hub;

use App\Models\Hub\{HubBrand, HubPost, HubSyncRun};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Content Hub: lọc / sắp xếp / tổng hợp cho màn Thư viện (port hub.repository.ts + hub.service.ts, SQL chạy cả Postgres lẫn SQLite) */
final class Query
{
    public const SORTS = ['latest' => 'Mới nhất', 'trending' => 'Đang lên', 'views' => 'Nhiều xem', 'likes' => 'Nhiều thích', 'engagement' => 'Tương tác cao'];
    public const CREATOR_SORTS = ['views' => 'Tổng xem', 'posts' => 'Số bài', 'avg' => 'Xem / bài', 'likes' => 'Thích', 'latest' => 'Bài mới'];
    public const PERIODS = [7 => '7 ngày', 30 => '30 ngày', 90 => '90 ngày'];
    public const TYPES = ['video' => ['video'], 'image' => ['photo', 'album']];

    /** Bộ lọc từ query string */
    public static function filters(array $q): array
    {
        $brand = ! empty($q['brand']) ? HubBrand::where('slug', $q['brand'])->value('id') : null;

        return [
            'brand_id' => $brand, 'brand_missing' => ! empty($q['brand']) && ! $brand,
            'platform' => isset(HubPost::PLATFORMS[$q['platform'] ?? '']) ? $q['platform'] : null,
            'author' => ($q['author'] ?? '') ?: null,
            'type' => isset(self::TYPES[$q['type'] ?? '']) ? $q['type'] : null,
            'tag' => ! empty($q['tag']) ? mb_strtolower(ltrim($q['tag'], '#')) : null,
            'period' => isset(self::PERIODS[(int) ($q['period'] ?? 0)]) ? (int) $q['period'] : null,
            'q' => trim((string) ($q['q'] ?? '')) ?: null,
        ];
    }

    public static function base(array $f): Builder
    {
        return HubPost::visible()
            ->when(isset($f['brand_ids']), fn ($w) => $w->whereIn('brand_id', $f['brand_ids'])) // cổng Seller chỉ brand của shop trong phạm vi
            ->when($f['brand_id'] ?? null, fn ($w, $id) => $w->where('brand_id', $id))
            ->when($f['platform'] ?? null, fn ($w, $p) => $w->where('platform', $p))
            ->when($f['author'] ?? null, fn ($w, $a) => $w->where('author', $a))
            ->when($f['type'] ?? null, fn ($w, $t) => $w->whereIn('media_type', self::TYPES[$t]))
            ->when($f['tag'] ?? null, fn ($w, $t) => $w->where('hashtags_text', 'like', '%,'.str_replace(['%', '_'], ['\%', '\_'], $t).',%'))
            ->when($f['period'] ?? null, fn ($w, $d) => $w->where('published_at', '>=', now()->subDays($d)))
            ->when($f['q'] ?? null, function ($w, $s) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($s)).'%';
                $w->where(fn ($x) => $x->whereRaw('lower(caption) like ?', [$like])->orWhereRaw('lower(author) like ?', [$like])->orWhereRaw('lower(author_name) like ?', [$like]));
            });
    }

    private static function ageDays(): string
    {
        return DB::connection()->getDriverName() === 'pgsql'
            ? 'GREATEST(1, EXTRACT(EPOCH FROM (NOW() - published_at)) / 86400)'
            : 'MAX(1, julianday(\'now\') - julianday(published_at))';
    }

    public static function sorted(Builder $q, string $sort): Builder
    {
        $q = match ($sort) {
            'views' => $q->orderByDesc('views'),
            'likes' => $q->orderByDesc('likes'),
            'engagement' => $q->orderByRaw('(likes + comments + shares) * 1.0 / (CASE WHEN views > 0 THEN views ELSE likes + 1 END) DESC'),
            'trending' => $q->whereNotNull('published_at')->orderByRaw('(views + likes * 10) * 1.0 / '.self::ageDays().' DESC'),
            default => $q,
        };

        return $q->orderByRaw('published_at IS NULL')->orderByDesc('published_at')->orderByDesc('id');
    }

    /** Bảng "Theo creator": mỗi tác giả 1 dòng (bài, xem, TB, thích, bình luận, chia sẻ, ER, kênh, bài cuối, bìa bài tốt nhất) */
    public static function creators(array $f, string $sort, int $page, int $per): array
    {
        $agg = self::base($f)->whereNotNull('author')->selectRaw('author, COUNT(*) AS posts, SUM(views) AS views, AVG(views) AS avg, SUM(likes) AS likes, SUM(comments) AS comments, SUM(shares) AS shares, MAX(published_at) AS latest')
            ->groupBy('author');
        $total = DB::query()->fromSub($agg, 'a')->count();
        $rows = (clone $agg)->orderByDesc(['posts' => 'posts', 'avg' => 'avg', 'likes' => 'likes', 'latest' => 'latest'][$sort] ?? 'views')->orderBy('author')
            ->forPage($page, $per)->get();
        $posts = $rows->isEmpty() ? collect() : self::base($f)->whereIn('author', $rows->pluck('author'))->get(['author', 'author_name', 'platform', 'views', 'likes', 'thumbnail_url', 'thumbnail_local']);
        $items = $rows->map(function ($r) use ($posts) {
            $mine = $posts->where('author', $r->author);
            $best = $mine->sortByDesc(fn ($p) => $p->views + $p->likes)->first();
            $inter = (int) $r->likes + (int) $r->comments + (int) $r->shares;

            return ['author' => $r->author, 'author_name' => $mine->firstWhere('author_name')?->author_name, 'platforms' => $mine->pluck('platform')->unique()->values()->all(),
                'thumb' => $best?->thumb(), 'posts' => (int) $r->posts, 'views' => (int) $r->views, 'avg' => (int) round((float) $r->avg), 'likes' => (int) $r->likes,
                'comments' => (int) $r->comments, 'shares' => (int) $r->shares, 'er' => $r->views > 0 ? round($inter / $r->views * 100, 1) : null,
                'latest' => $r->latest ? Carbon::parse($r->latest) : null];
        });

        return ['items' => $items, 'total' => $total, 'pages' => (int) ceil($total / $per)];
    }

    /** Số liệu đầu trang: tổng, theo kênh, theo dạng, top creator, chip hashtag, ngưỡng HOT (P90 lượt xem), bài hot, xu hướng 14 ngày */
    public static function overview(?int $brandId, ?array $brandIds = null): array
    {
        $f = ['brand_id' => $brandId] + ($brandIds !== null ? ['brand_ids' => $brandIds] : []);
        $all = self::base($f);
        $totals = (clone $all)->selectRaw('COUNT(*) AS posts, COALESCE(SUM(views),0) AS views, COALESCE(SUM(likes),0) AS likes, COUNT(DISTINCT author) AS creators')->first();
        $views = (clone $all)->orderBy('views')->pluck('views');
        $p90 = $views->isEmpty() ? 0 : (int) $views[(int) floor(0.9 * ($views->count() - 1))];
        $tags = HashtagFilter::forBrands();
        $tagCounts = [];
        (clone $all)->whereNotNull('hashtags_text')->select(['id', 'hashtags'])->orderBy('id')->chunkById(1000, function ($rows) use (&$tagCounts) {
            foreach ($rows as $r) foreach ((array) $r->hashtags as $t) $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
        });
        arsort($tagCounts);
        $hot = (clone $all)->where('published_at', '>=', now()->subDays(7))->orderByDesc('views')->limit(8)->get();
        if ($hot->count() < 4) $hot = (clone $all)->where('published_at', '>=', now()->subDays(30))->orderByDesc('views')->limit(8)->get();

        return [
            'totals' => ['posts' => (int) $totals->posts, 'views' => (int) $totals->views, 'likes' => (int) $totals->likes, 'creators' => (int) $totals->creators],
            'platforms' => (clone $all)->selectRaw('platform, COUNT(*) AS c, COALESCE(SUM(views),0) AS v')->groupBy('platform')->get(),
            'types' => ['video' => (clone $all)->where('media_type', 'video')->count(), 'image' => (clone $all)->whereIn('media_type', ['photo', 'album'])->count()],
            'tags' => collect($tagCounts)->filter(fn ($c, $t) => $tags->keep((string) $t))->take(18),
            'hot_threshold' => max(1, $p90), 'hot' => $hot, 'trend' => self::trend($brandId, 14, $brandIds),
            'last_crawl' => HubSyncRun::where('status', 'success')->latest('finished_at')->value('finished_at'),
        ];
    }

    /** Bài đăng theo ngày (giờ VN) 14 ngày gần nhất: số bài, lượt xem, tương tác, số creator */
    public static function trend(?int $brandId, int $days = 14, ?array $brandIds = null): array
    {
        $tz = Schedule::TZ;
        $first = now()->timezone($tz)->startOfDay()->subDays($days - 1);
        $out = [];
        for ($i = 0; $i < $days; $i++) $out[$first->copy()->addDays($i)->toDateString()] = ['posts' => 0, 'views' => 0, 'interactions' => 0, 'creators' => []];
        HubPost::visible()->when($brandIds !== null, fn ($q) => $q->whereIn('brand_id', $brandIds))->when($brandId, fn ($q) => $q->where('brand_id', $brandId))->where('published_at', '>=', $first->copy()->utc())
            ->get(['published_at', 'views', 'likes', 'comments', 'shares', 'author'])->each(function ($p) use (&$out, $tz) {
                $d = $p->published_at->copy()->timezone($tz)->toDateString();
                if (! isset($out[$d])) return;
                $out[$d]['posts']++;
                $out[$d]['views'] += $p->views;
                $out[$d]['interactions'] += $p->likes + $p->comments + $p->shares;
                if ($p->author) $out[$d]['creators'][$p->author] = true;
            });

        return collect($out)->map(fn ($v, $d) => ['day' => $d, 'posts' => $v['posts'], 'views' => $v['views'], 'interactions' => $v['interactions'], 'creators' => count($v['creators'])])->values()->all();
    }

    public const GROUPS = ['day' => 'Ngày', 'platform' => 'Kênh', 'brand' => 'Brand', 'run' => 'Lượt crawl'];

    /**
     * Tab Thống kê (port hub.analytics.tsx + HubService.analytics): lượt crawl bắt đầu trong [from, to], gom theo ngày / kênh / brand / lượt.
     * stats mỗi lượt có 1 mục cho mỗi kênh ("tiktok") hoặc kênh/brand ("tiktok/nhan-hieu", lượt Apify cũ nhập từ hệ cũ) kèm items / created / costUsd.
     * Lượt chưa ghi chi phí (dịch vụ marketing tự tính tiền, Apify trước khi ghi) không có costUsd → hiện "—", không phải $0.
     */
    public static function analytics(Carbon $from, Carbon $to, string $by): array
    {
        $tz = 'Asia/Ho_Chi_Minh';
        $runs = HubSyncRun::where('trigger', '!=', 'import')->whereBetween('started_at', [$from, $to])->latest('started_at')->limit(5000)->get(['id', 'trigger', 'status', 'started_at', 'stats']);
        $brands = HubBrand::pluck('name', 'slug');
        $groups = [];
        $total = ['runs' => $runs->count(), 'items' => 0, 'created' => 0, 'cost' => 0.0, 'priced' => false, 'without_cost' => 0];
        foreach ($runs as $run) {
            $labels = array_filter((array) $run->stats, 'is_array');
            $priced = collect($labels)->contains(fn ($s) => array_key_exists('costUsd', $s));
            if ($priced) $total['cost'] += collect($labels)->sum(fn ($s) => (float) ($s['costUsd'] ?? 0));
            elseif ($run->status !== 'running') $total['without_cost']++;
            $at = $run->started_at->copy()->timezone($tz);
            foreach ($labels as $label => $s) {
                [$platform, $brand] = array_pad(explode('/', (string) $label, 2), 2, null);
                [$key, $name] = match ($by) {
                    'platform' => [$platform, HubPost::PLATFORMS[$platform] ?? $platform],
                    'brand' => [$brand ?: '—', $brand ? ($brands[$brand] ?? $brand) : 'Không theo brand'],
                    'run' => [$at->format('Y-m-d H:i:s').'#'.$run->id, $at->format('d/m/Y H:i').' · '.(HubSyncRun::TRIGGERS[$run->trigger] ?? $run->trigger)],
                    default => [$at->toDateString(), $at->format('d/m/Y')],
                };
                $g = $groups[$key] ?? ['key' => $key, 'label' => $name, 'runs' => [], 'items' => 0, 'created' => 0, 'cost' => 0.0, 'priced' => false];
                $g['runs'][$run->id] = true;
                $g['items'] += (int) ($s['items'] ?? 0);
                $g['created'] += max(0, (int) ($s['created'] ?? 0));
                $g['cost'] += (float) ($s['costUsd'] ?? 0);
                $g['priced'] = $g['priced'] || $priced;
                $groups[$key] = $g;
            }
        }
        $groups = collect($groups)->map(fn ($g) => ['runs' => count($g['runs'])] + $g)->values();
        $groups = in_array($by, ['day', 'run'], true) ? $groups->sortByDesc('key') : $groups->sortByDesc('cost');
        $total['items'] = $groups->sum('items');
        $total['created'] = $groups->sum('created');
        $total['priced'] = $groups->contains('priced', true);

        return ['groups' => $groups->values(), 'total' => $total];
    }
}
