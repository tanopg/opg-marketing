<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Audit;
use App\Support\Files;
use App\Support\Marketing\MarketingClient;
use App\Support\Marketing\MarketingUi;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Http, Storage};
use Illuminate\Support\Str;

/**
 * Marketing: nội dung (soạn / sửa / xoá / nhân bản / gửi duyệt / lên lịch), duyệt, lịch, chiến dịch, link theo dõi, hộp thư, kênh, cài đặt, tổng quan,
 * báo cáo social — chạy trên API dịch vụ marketing. Đọc: `index` (dựng tab ở server) + `x/{what}` (JSON cho ngăn kéo).
 * Ghi: `do/{action}` (JSON) — mọi lần ghi vào nhật ký hoạt động (Audit, log `marketing`).
 */
class MarketingController extends Controller
{
    public const TABS = ['overview' => 'Tổng quan', 'report' => 'Báo cáo', 'items' => 'Nội dung', 'approvals' => 'Duyệt', 'calendar' => 'Lịch', 'campaigns' => 'Chiến dịch',
        'links' => 'Link theo dõi', 'inbox' => 'Hộp thư', 'accounts' => 'Kênh', 'settings' => 'Cài đặt'];

    private const TZ = 'Asia/Ho_Chi_Minh';

    private ?MarketingClient $cl = null;

    private function pr(): string { return 'admin'; }

    private function connector(): ?\App\Models\Connector { return MarketingClient::connector(); }

    private function client(): ?MarketingClient { return $this->cl ??= MarketingClient::make(); }

    private function products() { return Product::storefront(); }

    /* ---------- bộ nhớ đệm đọc (xoá khi có ghi) ---------- */

    private function ckey(string $k): string
    {
        $cid = $this->connector()?->id ?? 0;

        return 'mkt:'.$cid.':'.Cache::get('mkt:'.$cid.':v', 0).':'.$k;
    }

    private function bust(): void { Cache::increment('mkt:'.($this->connector()?->id ?? 0).':v'); }

    /** GET có đệm (danh sách dự án, kênh… đổi ít) — dùng swr() (trả ngay bản đã lưu, làm mới ngầm khi quá $ttl) */
    private function cached(string $path, array $q = [], int $ttl = 120): array
    {
        return $this->swr($path, $q, $ttl, max(1800, $ttl * 3));
    }

    /**
     * stale-while-revalidate cho mọi GET đọc danh sách.
     * Có bản lưu (≤ $max s) → trả ngay; bản cũ hơn $fresh s → làm mới SAU khi trả trang (app()->terminating, khoá 30 s chống gọi trùng).
     * Chưa có → gọi thẳng rồi lưu. Ghi (act) → bust() đổi phiên bản khoá ckey → lần đọc sau lấy dữ liệu mới. Chỉ lưu mảng (không đối tượng).
     */
    private function swr(string $path, array $q = [], int $fresh = 30, int $max = 1800): array
    {
        $k = $this->ckey('swr:'.md5($path.'?'.http_build_query($q)));
        $hit = Cache::get($k);
        if (is_array($hit) && isset($hit['at']) && is_array($hit['v'] ?? null)) {
            if (time() - (int) $hit['at'] > $fresh && Cache::add($k.':lock', 1, 30)) {
                app()->terminating(fn () => $this->safe(fn () => Cache::put($k, ['at' => time(), 'v' => $this->client()->get($path, $q)], $max)));
            }

            return $hit['v'];
        }
        $v = $this->client()->get($path, $q);
        Cache::put($k, ['at' => time(), 'v' => $v], $max);

        return $v;
    }

    /** GET không làm hỏng trang: lỗi → [null, thông báo] */
    private function safe(callable $fn): array
    {
        try {
            return [$fn(), null];
        } catch (\Throwable $e) {
            return [null, $e->getMessage()];
        }
    }

    private function projects(): array
    {
        return collect($this->safe(fn () => $this->cached('listening/projects', [], 600))[0]['data'] ?? [])
            ->map(fn ($p) => ['id' => (string) $p['id'], 'name' => $p['name'] ?? $p['id']])->values()->all();
    }

    private function accounts(): array
    {
        return $this->safe(fn () => $this->cached('marketing/social-accounts', [], 120))[0] ?? ['data' => [], 'platforms' => []];
    }

    private function campaignOptions(): array
    {
        // chiến dịch + kế hoạch (bài tách từ kế hoạch AI cũng mang plan_id)
        $rows = collect($this->safe(fn () => $this->cached('marketing/campaigns', ['per_page' => 100, 'archived' => 'all'], 60))[0]['data'] ?? [])
            ->concat($this->safe(fn () => $this->cached('marketing/plans', [], 300))[0]['data'] ?? []);

        return $rows->unique('id')->map(fn ($c) => ['id' => (int) $c['id'], 'name' => $c['title'] ?? $c['name'] ?? '#'.$c['id'], 'archived' => ! empty($c['archived_at']),
            'project_id' => $c['project_id'] ?? null, 'kind' => $c['kind'] ?? 'plan'])->values()->all();
    }

    /** Link mở trang dịch vụ, đi qua route `mkt.open` để không lộ địa chỉ dịch vụ */
    private function link(string $path = ''): string { return $this->client() ? $this->openUrl(['p' => $path]) : '#'; }

    private function openUrl(array $q): string { return route($this->pr().'.mkt.open', $q); }

    /** Ảnh / link lấy từ dịch vụ → qua `mkt.open`; link nơi khác giữ nguyên */
    private function hide(?string $url): string { return $url && ($h = $this->client()?->hidden($url)) ? $this->openUrl($h) : (string) $url; }

    /** Chuyển tiếp tới trang / ảnh của dịch vụ (chỉ đúng tên miền dịch vụ) */
    public function open(Request $request)
    {
        $c = $this->client() ?? abort(404);

        return redirect()->away($c->target((string) $request->query('p', ''), (string) $request->query('h', '')))->header('Cache-Control', 'private, max-age=300')->header('Referrer-Policy', 'no-referrer');
    }

    /* ---------- màn chính ---------- */

    public function index(Request $request)
    {
        $tabs = self::TABS;
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : 'overview';
        $client = $this->client();
        $view = ['tab' => $tab, 'tabs' => $tabs, 'client' => $client, 'connector' => $this->connector(), 'pr' => $this->pr(), 'error' => null,
            'needToken' => false, 'dash' => fn (string $p = '') => $this->link($p), 'hide' => fn (?string $u) => $this->hide($u)];
        // Báo cáo đọc số đã đồng bộ trong hệ thống (Kết nối Facebook Page) → không cần dịch vụ marketing
        if ($tab === 'report') return view('portal.marketing.index', $view + $this->tabReport($request) + ['counts' => []]);
        if (! $client) return view('portal.marketing.index', $view);

        try {
            $view += $this->{'tab'.Str::studly($tab)}($request);
        } catch (\Throwable $e) {
            if ($e->getCode() === MarketingClient::SCOPE_ERROR) $view['needToken'] = true; else $view['error'] = $e->getMessage();
        }
        $view['counts'] = $this->counts();
        // sau khi trả trang, tải sẵn các tab khác (mặc định) vào đệm → chuyển tab hiện ngay. Tab đã có đệm thì không gọi API.
        if (! $request->query->count() || $request->query->keys() === ['tab']) {
            app()->terminating(function () use ($tab) {
                foreach (['approvals', 'calendar', 'campaigns', 'links', 'inbox', 'accounts', 'settings'] as $t) {
                    if ($t !== $tab) $this->safe(fn () => $this->{'tab'.Str::studly($t)}(Request::create('/', 'GET', ['tab' => $t])));
                }
            });
        }

        return view('portal.marketing.index', $view);
    }

    /**
     * Báo cáo social — số đã đồng bộ từ kết nối Facebook Page (social_daily / social_posts): KPI, theo kênh, theo ngày, top bài.
     * Lọc: khoảng ngày (7 / 30 / 90 hoặc từ – đến), nền tảng, kênh.
     */
    private function tabReport(Request $r): array
    {
        $today = now(self::TZ)->startOfDay();
        $days = in_array((int) $r->query('days'), [7, 14, 30, 90], true) ? (int) $r->query('days') : 7;
        try {
            $from = $r->filled('from') ? \Illuminate\Support\Carbon::parse((string) $r->query('from'), self::TZ)->startOfDay() : $today->copy()->subDays($days);
            $to = $r->filled('to') ? \Illuminate\Support\Carbon::parse((string) $r->query('to'), self::TZ)->startOfDay() : $today->copy()->subDay();
        } catch (\Throwable) {
            [$from, $to] = [$today->copy()->subDays($days), $today->copy()->subDay()];
        }
        if ($from->gt($to)) [$from, $to] = [$to, $from];
        // lọc chọn nhiều: platform[] / channel[] (vẫn nhận ?platform=facebook&channel=123 kiểu cũ); rỗng = tất cả
        $platforms = array_values(array_intersect(['facebook', 'instagram', 'tiktok'], array_filter((array) $r->query('platform', []), 'is_string')));
        $channels = array_values(array_unique(array_filter((array) $r->query('channel', []), fn ($v) => is_string($v) && preg_match('/^[\w.@-]{1,64}$/', $v))));

        $daily = \App\Models\SocialDaily::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($platforms, fn ($q) => $q->whereIn('platform', $platforms))->when($channels, fn ($q) => $q->whereIn('channel_id', $channels));
        $sums = ['views', 'views_organic', 'views_ads', 'reach', 'engagement', 'page_visits', 'follows', 'posts', 'posts_photo', 'posts_video'];
        $sel = implode(', ', array_map(fn ($c) => "SUM($c) AS $c", $sums));
        $total = (array) ((clone $daily)->selectRaw($sel)->first()?->getAttributes() ?? []);
        $byChannel = (clone $daily)->selectRaw("platform, channel_id, MAX(channel_name) AS channel_name, MAX(followers) AS followers, $sel")->groupBy('platform', 'channel_id')->orderByDesc('views')->get();
        $byDate = (clone $daily)->selectRaw("date, $sel")->groupBy('date')->orderBy('date')->get()->keyBy(fn ($x) => substr((string) $x->date, 0, 10));
        $posts = \App\Models\SocialPost::query()->whereBetween('posted_at', [$from->copy()->utc(), $to->copy()->endOfDay()->utc()])
            ->when($platforms, fn ($q) => $q->whereIn('platform', $platforms))->when($channels, fn ($q) => $q->whereIn('channel_id', $channels));

        return ['rep' => [
            'from' => $from, 'to' => $to, 'days' => $r->filled('from') ? null : $days, 'platform' => $platforms, 'channel' => $channels,
            'total' => array_map('intval', $total), 'byChannel' => $byChannel, 'byDate' => $byDate,
            'top' => (clone $posts)->orderByDesc('views')->limit(20)->get(),
            'postCount' => (clone $posts)->count(),
            'channels' => \App\Models\SocialDaily::query()->selectRaw('platform, channel_id, MAX(channel_name) AS channel_name')->groupBy('platform', 'channel_id')->orderBy('channel_name')->get(),
            'connectors' => \App\Models\Connector::whereIn('provider', ['meta', 'tiktok_social'])->orderBy('provider')->get(),
        ]];
    }

    /** Số trên tab (chờ duyệt) — đệm 60 s */
    private function counts(): array
    {
        return ['approvals' => (int) ($this->safe(fn () => $this->swr('marketing/approvals', ['page' => 1]))[0]['meta']['total'] ?? 0)];
    }

    private function tabOverview(Request $r): array
    {
        $days = in_array((int) $r->query('days'), [7, 30, 90], true) ? (int) $r->query('days') : 30;
        $o = $this->cached('marketing/overview', ['days' => $days], 60)['data'] ?? [];
        [$perf] = $this->safe(fn () => $this->cached('marketing/accounts/performance', ['from' => now(self::TZ)->subDays($days - 1)->toDateString(), 'to' => now(self::TZ)->toDateString()], 300));
        [$links] = $this->safe(fn () => $this->cached('marketing/links', [], 60));

        return ['o' => $o, 'days' => $days, 'perf' => $perf['data'] ?? [], 'topLinks' => collect($links['data'] ?? [])->sortByDesc('clicks')->take(5)->values()->all()];
    }

    /** Lấy mọi trang danh sách công việc (≤ 8 trang × 50) theo bộ lọc của API, đệm 60 s */
    private function allItems(array $q): array
    {
        return Cache::remember($this->ckey('items:'.md5(json_encode($q))), 60, function () use ($q) {
            $out = [];
            for ($page = 1; $page <= 8; $page++) {
                $res = $this->client()->get('marketing/items', $q + ['page' => $page]);
                array_push($out, ...($res['data'] ?? []));
                if ($page >= (int) ($res['meta']['last_page'] ?? 1)) break;
            }

            return $out;
        });
    }

    private function tabItems(Request $r): array
    {
        $f = array_filter($r->only(['status', 'type', 'plan', 'assignee', 'due_from', 'due_to', 'platform', 'state', 'q', 'archived', 'project']), fn ($v) => $v !== null && $v !== '');
        $api = array_filter(['status' => $f['status'] ?? null, 'type' => $f['type'] ?? null, 'plan' => $f['plan'] ?? null, 'due_from' => $f['due_from'] ?? null,
            'due_to' => $f['due_to'] ?? null, 'archived' => ($f['archived'] ?? '') === 'only' ? 'only' : null, 'project' => $f['project'] ?? null,
            'assignee' => in_array($f['assignee'] ?? '', ['me', 'none'], true) ? $f['assignee'] : null]);
        $items = collect($this->allItems($api));
        if ($p = $f['platform'] ?? null) $items = $items->filter(fn ($i) => ($i['body']['platform'] ?? '') === $p);
        if ($s = $f['state'] ?? null) $items = $items->filter(fn ($i) => ($i['lifecycle']['state'] ?? $i['status']) === $s);
        if ($q = mb_strtolower(trim($f['q'] ?? ''))) $items = $items->filter(fn ($i) => str_contains(mb_strtolower(($i['title'] ?? '').' '.($i['body']['text'] ?? '')), $q));
        $sort = $r->query('sort', 'due');
        $items = $items->sortBy(fn ($i) => $sort === 'new' ? -strtotime((string) $i['created_at']) : ($i['due_at'] ? strtotime($i['due_at']) : PHP_INT_MAX))->values();
        // bài chiến dịch: 1 bài viết cho nhiều kênh (section_key series.N.<kênh>) → gom thành 1 nhóm, mỗi kênh 1 biến thể
        $groups = $items->groupBy(fn ($i) => $i['plan_id'] && preg_match('/^(series\.\d+)\./', (string) $i['section_key'], $m) ? 'p'.$i['plan_id'].':'.$m[1] : 'i'.$i['id'])->values();
        $page = max(1, (int) $r->query('page', 1));
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator($groups->forPage($page, 20)->values(), $groups->count(), 20, $page,
            ['path' => $r->url(), 'query' => $r->query()]);

        return ['groups' => $paginator, 'itemCount' => $items->count(), 'f' => $f, 'campaignList' => $this->campaignOptions(), 'projects' => $this->projects(), 'acc' => $this->accounts()];
    }

    private function tabApprovals(Request $r): array
    {
        $page = max(1, (int) $r->query('page', 1));
        $res = $this->swr('marketing/approvals', ['page' => $page]);

        return ['approvals' => $res['data'] ?? [], 'meta' => $res['meta'] ?? [], 'campaignList' => $this->campaignOptions(), 'projects' => $this->projects(), 'acc' => $this->accounts()];
    }

    private function tabCalendar(Request $r): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('month')) ? Carbon::parse($r->query('month').'-01', self::TZ) : now(self::TZ)->startOfMonth();
        $from = $month->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $to = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $q = array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'timezone' => self::TZ, 'platform' => $r->query('platform'), 'campaign' => $r->query('campaign')]);
        $days = collect($this->swr('marketing/calendar', $q)['data'] ?? [])->keyBy('date');
        [$seasons] = $this->safe(fn () => $this->cached('marketing/seasons', ['from' => $from->toDateString(), 'to' => $to->toDateString()], 3600));

        return ['month' => $month, 'from' => $from, 'to' => $to, 'days' => $days, 'seasons' => collect($seasons['data'] ?? [])->groupBy(fn ($s) => $s['date'] ?? $s['starts_on'] ?? ''),
            'campaignList' => $this->campaignOptions(), 'projects' => $this->projects(), 'acc' => $this->accounts()];
    }

    private function tabCampaigns(Request $r): array
    {
        $q = array_filter(['q' => $r->query('q'), 'status' => $r->query('status'), 'archived' => in_array($r->query('archived'), ['1', 'all'], true) ? $r->query('archived') : null,
            'platform' => $r->query('platform'), 'sort' => $r->query('sort') ?: '-created_at', 'per_page' => 50, 'page' => max(1, (int) $r->query('page', 1))]);
        $res = $this->swr('marketing/campaigns', $q);
        [$opts] = $this->safe(fn () => $this->cached('marketing/campaigns/options', [], 600));
        // sau khi trả trang, tải sẵn chi tiết ≤ 12 chiến dịch đầu (nhớ 60 s) → bấm mở là hiện ngay
        $ids = array_slice(array_filter(array_map(fn ($x) => (int) ($x['id'] ?? 0), $res['data'] ?? [])), 0, 12);
        if ($ids) app()->terminating(function () use ($ids) {
            foreach ($ids as $id) $this->safe(fn () => $this->campaignDetail($id));
        });

        return ['campaigns' => $res['data'] ?? [], 'meta' => $res['meta'] ?? [], 'opts' => $opts['data'] ?? [], 'projects' => $this->projects()];
    }

    private function tabLinks(Request $r): array
    {
        $res = $this->swr('marketing/links', array_filter(['project' => $r->query('project'), 'page' => max(1, (int) $r->query('page', 1))]));
        $links = collect($res['data'] ?? []);
        if ($q = mb_strtolower(trim((string) $r->query('q')))) $links = $links->filter(fn ($l) => str_contains(mb_strtolower(($l['label'] ?? '').' '.$l['destination'].' '.$l['short_url'].' '.implode(' ', (array) $l['utm'])), $q));

        return ['links' => $links->values()->all(), 'meta' => $res['meta'] ?? [], 'projects' => $this->projects(),
            'products' => $this->products()->latest('id')->limit(300)->get(['id', 'name', 'code', 'product_url', 'store_id'])];
    }

    private function tabInbox(Request $r): array
    {
        $q = array_filter(['status' => $r->query('status', 'open'), 'platform' => $r->query('platform'), 'kind' => $r->query('kind'), 'category' => $r->query('category'),
            'q' => $r->query('q'), 'cursor' => $r->query('cursor')]);
        if (($q['status'] ?? '') === 'all') unset($q['status']);
        // hộp thư chưa bật trên dịch vụ → nhớ 10 phút, khỏi gọi API mỗi lần mở tab
        $off = $this->ckey('inbox-off');
        if (Cache::get($off)) return ['inboxOff' => true, 'inbox' => [], 'meta' => [], 'acc' => $this->accounts()];
        try {
            $res = $this->swr('marketing/inbox', $q);
        } catch (\Throwable $e) {
            if ($this->client()->lastError === 'inbox_disabled' || str_contains($e->getMessage(), 'Hộp thư')) {
                Cache::put($off, 1, 600);

                return ['inboxOff' => true, 'inbox' => [], 'meta' => [], 'acc' => $this->accounts()];
            }
            throw $e;
        }

        return ['inboxOff' => false, 'inbox' => $res['data'] ?? [], 'meta' => $res['meta'] ?? [], 'acc' => $this->accounts()];
    }

    private function tabAccounts(Request $r): array
    {
        [$health] = $this->safe(fn () => $this->swr('marketing/accounts/health', [], 60));
        [$perf] = $this->safe(fn () => $this->swr('marketing/accounts/performance', [], 300));
        [$status] = $this->safe(fn () => $this->cached('marketing/platform-status', [], 300));

        return ['acc' => $this->swr('marketing/social-accounts', [], 60), 'health' => collect($health['data'] ?? [])->keyBy(fn ($h) => $h['social_account_id'] ?? $h['id'] ?? null)->all(),
            'perf' => $perf['data'] ?? [], 'platformStatus' => $status['data'] ?? []];
    }

    private function tabSettings(Request $r): array
    {
        $sub = in_array($r->query('sub'), ['brand', 'inbox', 'dates', 'publish', 'golden', 'ai'], true) ? $r->query('sub') : 'brand';
        $projects = $this->projects();
        $project = collect($projects)->firstWhere('id', $r->query('project'))['id'] ?? ($projects[0]['id'] ?? null);
        $out = ['sub' => $sub, 'projects' => $projects, 'project' => $project, 'brand' => null, 'brandErr' => null, 'rules' => [], 'rulesErr' => null, 'auto' => null, 'autoErr' => null,
            'settings' => [], 'dates' => [], 'seasonList' => [], 'team' => [], 'quotas' => [], 'golden' => null, 'acc' => $this->accounts()];
        // chỉ gọi API của mục đang mở (mỗi lần gọi ~0,5 s)
        match ($sub) {
            'brand' => [$b, $out['brandErr']] = $project ? $this->safe(fn () => $this->swr('marketing/brand-profile', ['project' => $project])) : [null, null],
            'inbox' => (function () use (&$out) {
                [$rules, $out['rulesErr']] = $this->safe(fn () => $this->swr('marketing/inbox-rules'));
                [$auto, $out['autoErr']] = $this->safe(fn () => $this->swr('marketing/auto-reply-rules'));
                $out['rules'] = $rules['data'] ?? [];
                $out['auto'] = $auto['data'] ?? null;
            })(),
            'dates' => (function () use (&$out) {
                [$dates] = $this->safe(fn () => $this->swr('marketing/custom-dates'));
                $out['dates'] = $dates['data'] ?? [];
                $out['seasonList'] = $dates['meta']['seasons'] ?? [];
            })(),
            'publish' => $out['settings'] = $this->safe(fn () => $this->swr('marketing/settings'))[0]['data'] ?? [],
            'ai' => (function () use (&$out) {
                $out['team'] = $this->safe(fn () => $this->cached('marketing/teammates', [], 120))[0]['data'] ?? [];
                $out['quotas'] = $this->safe(fn () => $this->cached('marketing/overview', ['days' => 30], 60))[0]['data']['quotas'] ?? [];
            })(),
            'golden' => (function () use (&$out, $r) {
                $gp = in_array($r->query('platform'), MarketingUi::POST_PLATFORMS, true) ? $r->query('platform') : 'facebook_page';
                [$hm] = $this->safe(fn () => $this->cached('marketing/golden-hours/heatmap', ['platform' => $gp, 'timezone' => self::TZ], 600));
                [$gh] = $this->safe(fn () => $this->cached('marketing/golden-hours', ['platform' => $gp, 'from' => now(self::TZ)->toDateString(), 'to' => now(self::TZ)->addDays(6)->toDateString(), 'timezone' => self::TZ], 600));
                $out['golden'] = ['platform' => $gp, 'heatmap' => $hm['data'] ?? [], 'week' => $gh['data'] ?? []];
            })(),
        };
        if ($sub === 'brand') $out['brand'] = $b['data'] ?? null;

        return $out;
    }

    /* ---------- đọc JSON cho ngăn kéo ---------- */

    public function fetch(Request $request, string $what)
    {
        $c = $this->client() ?? abort(404);
        $id = (int) $request->query('id');
        try {
            $data = match ($what) {
                'item' => $this->itemDetail($id),
                'assignees' => $c->get("marketing/items/{$id}/assignees")['data'] ?? [],
                'media' => $c->get('marketing/media', array_filter(['q' => $request->query('q'), 'kind' => $request->query('kind'), 'per_page' => 60, 'page' => max(1, (int) $request->query('page', 1))])),
                'products' => $this->productImages((string) $request->query('q')),
                'opgmedia' => $this->opgMedia($request),
                'link' => ['link' => $c->get("marketing/links/{$id}")['data'] ?? [], 'stats' => $c->get("marketing/links/{$id}/stats", ['days' => min(365, max(7, (int) $request->query('days', 30)))])['data'] ?? []],
                'campaign' => $this->campaignDetail($id),
                'campaign_dup' => $c->post("marketing/campaigns/{$id}/duplicate")['data'] ?? [],
                'inbox' => $c->get("marketing/inbox/{$id}")['data'] ?? [],
                'golden' => $c->get('marketing/golden-hours', ['platform' => $request->query('platform', 'facebook_page'), 'from' => $request->query('from', now(self::TZ)->toDateString()),
                    'to' => Carbon::parse($request->query('from', now(self::TZ)->toDateString()))->addDays(6)->toDateString(), 'timezone' => self::TZ])['data'] ?? [],
                'product_text' => $this->productText($id),
                'publish_options' => $c->get("marketing/social-accounts/{$id}/publish-options")['data'] ?? [],
                default => abort(404),
            };
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $c->scrub($data, $this->openUrl(...), $what === 'assignees' ? 'members' : '')]);
    }

    private function itemDetail(int $id): array
    {
        $c = $this->client();
        $item = $c->get("marketing/items/{$id}")['data'] ?? [];
        // ảnh (≤ 20) + trao đổi + lượt đăng gọi song song (trước: lần lượt từng ảnh)
        $mids = array_slice((array) ($item['body']['media_ids'] ?? []), 0, 20);
        $reqs = ['messages' => ["marketing/items/{$id}/messages", []], 'publications' => ["marketing/items/{$id}/publications", []]];
        foreach ($mids as $i => $mid) $reqs['m'.$i] = ["marketing/media/{$mid}", []];
        $r = $c->getMany($reqs);
        $media = [];
        foreach ($mids as $i => $mid) $media[] = $r['m'.$i][0]['data'] ?? ['id' => $mid, 'url' => null, 'kind' => 'image', 'original_name' => '#'.$mid];

        return ['item' => $item, 'media' => $media,
            'messages' => array_reverse(array_slice(array_reverse($r['messages'][0]['data'] ?? []), 0, 30)),
            'publications' => $r['publications'][0]['data'] ?? []];
    }

    /** 3 lần gọi chạy song song + nhớ 60 giây (ghi bất kỳ qua act() → bust() đổi phiên bản khoá) — trước ~2,1 s lần lượt */
    private function campaignDetail(int $id): array
    {
        return Cache::remember($this->ckey('campaign:'.$id), 60, function () use ($id) {
            $r = $this->client()->getMany(['campaign' => ["marketing/campaigns/{$id}", []], 'posts' => ["marketing/campaigns/{$id}/posts", ['archived' => 'all']],
                'report' => ["marketing/plans/{$id}/report", []]]);
            if ($r['campaign'][1] !== null) throw new \RuntimeException($r['campaign'][1]);

            return ['campaign' => $r['campaign'][0]['data'] ?? [], 'posts' => $r['posts'][0]['data'] ?? [], 'report' => $r['report'][0]['data'] ?? null];
        });
    }

    /** Gợi ý bài từ 1 SP: tiêu đề, chữ (tên + giá + link), hashtag (thương hiệu + sàn) */
    private function productText(int $id): array
    {
        $p = $this->products()->with('brand')->findOrFail($id);

        return ['title' => mb_substr($p->name, 0, 191), 'text' => $p->name."\n".vnd($p->final_price).($p->final_price < $p->price ? ' (giá gốc '.vnd($p->price).')' : '')."\n".$p->url(),
            'hashtags' => collect([$p->brand?->name, config('opg.site.name')])->filter()->map(fn ($t) => preg_replace('/\W+/u', '', $t))->implode(' '), 'cta' => 'Mua tại '.config('opg.site.name')];
    }

    /** Ảnh sản phẩm hệ thống (trong phạm vi) để đính vào bài */
    private function productImages(string $q): array
    {
        return $this->products()->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")))
            ->whereNotNull('thumbnail')->latest('id')->limit(40)->get(['id', 'name', 'code', 'thumbnail', 'images'])
            ->flatMap(fn ($p) => collect([$p->thumbnail, ...array_slice((array) $p->images, 0, 3)])->filter()->unique()->values()
                ->map(fn ($src, $i) => ['product_id' => $p->id, 'idx' => $i, 'name' => $p->code.' · '.$p->name, 'url' => str_starts_with($src, 'http') ? $src : url(Files::url($src))]))
            ->take(120)->values()->all();
    }

    /** Kho file hệ thống (chỉ admin) */
    private function opgMedia(Request $r): array
    {
        $disk = Storage::disk(MediaController::SOURCES['opg'][0]);
        $path = trim(str_replace('..', '', (string) $r->query('path', '')), '/');
        $q = mb_strtolower(trim((string) $r->query('q', '')));
        $items = collect($disk->listContents($path, $q !== '')->toArray());
        $files = $items->filter(fn ($x) => $x->isFile() && in_array(MediaController::type($x->path()), ['image', 'video'], true) && ($q === '' || str_contains(mb_strtolower(basename($x->path())), $q)))
            ->sortByDesc(fn ($x) => $x->lastModified())->take(200)
            ->map(fn ($x) => ['path' => $x->path(), 'name' => basename($x->path()), 'type' => MediaController::type($x->path()), 'url' => url(Files::url($x->path()))])->values();

        return ['path' => $path, 'dirs' => $q === '' ? $items->filter(fn ($x) => $x->isDir())->map(fn ($x) => $x->path())->sort()->values() : [], 'files' => $files];
    }

    /* ---------- ghi ---------- */

    /** Danh sách thao tác ghi → mô tả nhật ký */
    private const ACTIONS = ['item_save', 'item_delete', 'item_duplicate', 'item_move', 'item_assign', 'item_request', 'item_return', 'item_archive', 'item_unarchive',
        'item_posted', 'item_message', 'item_schedule', 'item_redate', 'items_bulk', 'publication_cancel', 'publication_reschedule',
        'media_upload', 'media_import', 'campaign_create', 'campaign_update', 'campaign_delete', 'campaign_archive', 'campaign_unarchive',
        'link_create', 'link_toggle', 'inbox_update', 'inbox_reply', 'inbox_ai_draft', 'rule_save', 'rule_delete', 'brand_save', 'date_save', 'date_delete',
        // (dịch vụ mở cho token có quyền riêng): duyệt / đăng, kênh, công tắc, tự trả lời
        'item_approve', 'item_reject', 'item_approve_schedule', 'item_publish_now', 'items_approve', 'publication_resend', 'publication_mark_sent', 'reply_do',
        'account_connect', 'account_check', 'account_refresh', 'account_disconnect', 'settings_save', 'auto_reply_save'];

    /** quyền token dịch vụ cần cho thao tác (báo khi bị từ chối) + trang dịch vụ mở thay */
    private const GRANTS = ['item_approve' => ['marketing.publish+marketing.approve', 'marketing/approvals'], 'item_reject' => ['marketing.publish+marketing.approve', 'marketing/approvals'],
        'item_approve_schedule' => ['marketing.publish+marketing.approve', 'marketing/approvals'], 'item_publish_now' => ['marketing.publish+marketing.approve', 'marketing/approvals'],
        'items_approve' => ['marketing.publish+marketing.approve', 'marketing/approvals'], 'publication_resend' => ['marketing.publish+marketing.approve', 'marketing'], 'publication_mark_sent' => ['marketing.publish+marketing.approve', 'marketing'],
        'reply_do' => ['marketing.publish+marketing.approve', 'marketing/inbox'], 'account_connect' => ['social_accounts.connect', 'settings/social-accounts'],
        'account_check' => ['social_accounts.connect', 'settings/social-accounts'], 'account_refresh' => ['social_accounts.connect', 'settings/social-accounts'],
        'account_disconnect' => ['social_accounts.connect', 'settings/social-accounts'], 'settings_save' => ['marketing.settings', 'marketing'], 'auto_reply_save' => ['marketing.settings', 'marketing/inbox']];

    /** Tên ô (lỗi validate tiếng Việt) */
    private const FIELDS = ['title' => 'tiêu đề', 'text' => 'nội dung', 'platforms' => 'kênh', 'platform' => 'kênh', 'due_date' => 'ngày đăng', 'due_time' => 'giờ đăng',
        'date' => 'ngày', 'time' => 'giờ', 'account_ids' => 'kênh đã nối', 'project_id' => 'thương hiệu', 'project' => 'thương hiệu', 'name' => 'tên', 'brief' => 'mục tiêu',
        'post_count' => 'số bài', 'starts_on' => 'ngày bắt đầu (từ hôm nay)', 'ends_on' => 'ngày kết thúc', 'industry' => 'ngành', 'destination' => 'link đích (https://…)',
        'product_id' => 'sản phẩm', 'reason' => 'lý do', 'body' => 'nội dung', 'file' => 'file (ảnh ≤ 8 MB, video MP4/MOV ≤ 100 MB)', 'facts' => 'dữ kiện', 'hashtags' => 'hashtag',
        'cta' => 'kêu gọi hành động', 'label' => 'nhãn', 'keywords' => 'từ khoá', 'media_ids' => 'media (tối đa 20)', 'ids' => 'bài đã chọn', 'status' => 'trạng thái'];

    public function act(Request $request, string $action)
    {
        abort_unless(in_array($action, self::ACTIONS, true), 404);
        $c = $this->client() ?? abort(404);
        try {
            [$msg, $data, $log] = $this->{Str::camel($action)}($request, $c) + [2 => null];
        } catch (\Illuminate\Validation\ValidationException $e) {
            $fields = collect(array_keys($e->errors()))->map(fn ($k) => self::FIELDS[preg_replace('/\.\d+.*$/', '', $k)] ?? $k)->unique()->implode(', ');

            return response()->json(['message' => 'Kiểm tra lại: '.$fields.'.', 'errors' => $e->errors()], 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            [$need, $page] = self::GRANTS[$action] ?? [null, 'marketing/approvals'];
            $out = ['message' => $e->getMessage(), 'code' => $c->lastError, 'open' => $c->notGranted() ? $this->link($page) : null];
            // chưa được cấp: JS hiện hộp hướng dẫn tick quyền nào trên token (duyệt / đăng cần cả marketing.publish + marketing.approve) + nút mở trên dịch vụ
            $perms = $need ? explode('+', $need) : [];
            if ($c->lastPermission && ! in_array($c->lastPermission, $perms, true)) $perms[] = $c->lastPermission;
            if ($out['open'] && $perms) $out['grant'] = ['permissions' => $perms, 'missing' => $c->lastPermission, 'code' => $c->lastError, 'origin' => MarketingClient::origin(),
                'admin' => true, 'connector' => route('admin.connectors.show', $this->connector())];

            return response()->json($out, 422);
        }
        $this->bust();
        // (luật repo): mọi thay đổi ghi nhật ký hoạt động — đối tượng là kết nối Marketing, chi tiết trong properties
        Audit::log('Marketing: '.($log ?? $msg), $this->connector(), event: str_contains($action, 'delete') || $action === 'account_disconnect' ? 'deleted' : (str_ends_with($action, 'create') || $action === 'media_upload' ? 'created' : 'updated'),
            logName: 'marketing', props: ['action' => $action, 'portal' => $this->pr(), 'input' => Arr::except($request->except(['_token', 'file']), ['updated_at'])]);

        return response()->json(['message' => $msg, 'data' => $c->scrub($data, $this->openUrl(...)), 'warn' => is_array($data) && ! empty($data['schedule_error'])]);
    }

    /** trang quay về sau khi nối kênh trên dịch vụ (?connected=<nền tảng>&count=… hoặc ?error=…) — báo tab gốc tải lại danh sách kênh */
    public function connected(Request $request)
    {
        $q = $request->only(['connected', 'count', 'count_instagram', 'skipped', 'error']);
        $ok = preg_match('/^[a-z_]{2,40}$/', (string) ($q['connected'] ?? '')) ? $q['connected'] : null;
        if ($ok) {
            $n = (int) ($q['count'] ?? 0);
            $msg = 'Đã nối '.($n ?: 1).' kênh '.MarketingUi::platform($ok)['label'].((int) ($q['count_instagram'] ?? 0) ? ' + '.(int) $q['count_instagram'].' Instagram' : '')
                .((int) ($q['skipped'] ?? 0) ? ' · bỏ qua '.(int) $q['skipped'].' (đã nối / quá hạn mức)' : '');
        } else {
            $msg = match ((string) ($q['error'] ?? '')) {
                'expired' => 'Link nối kênh đã được dùng hoặc hết hạn — bấm Nối lại.',
                'denied' => 'Chưa nối: chủ trang đã không đồng ý cấp quyền.',
                'provider_failed' => 'Nền tảng trả lỗi khi nối — thử lại sau ít phút.',
                'not_configured' => 'Dịch vụ chưa cấu hình app cho nền tảng này — chưa nối được.',
                'over_limit' => 'Đã đủ số kênh gói dịch vụ cho phép — gỡ bớt kênh hoặc nâng gói.',
                'already_connected' => 'Kênh này đã được nối rồi.',
                'wrong_country' => 'Tài khoản nền tảng không thuộc quốc gia được hỗ trợ.',
                default => 'Không rõ kết quả nối kênh — xem danh sách kênh.',
            };
        }
        if ($this->client()) $this->bust();
        Audit::log('Marketing: '.($ok ? 'nối kênh '.$ok.' ('.(int) ($q['count'] ?? 0).')' : 'nối kênh không thành ('.($q['error'] ?? '?').')'), $this->connector(), event: 'updated', logName: 'marketing',
            props: ['action' => 'account_connected', 'portal' => $this->pr(), 'result' => array_map(fn ($v) => mb_substr((string) $v, 0, 40), $q)]);

        return view('portal.marketing.connected', ['msg' => $msg, 'type' => $ok ? 'ok' : 'error', 'back' => route($this->pr().'.mkt', ['tab' => 'accounts'])]);
    }

    /** URL tuyệt đối (https) của trang quay về — origin phải nằm trong "Return origins" của token */
    private function returnUrl(): string
    {
        $u = route($this->pr().'.mkt.connected');
        $host = (string) parse_url($u, PHP_URL_HOST);

        return in_array($host, ['localhost', '127.0.0.1'], true) ? $u : preg_replace('#^http://#', 'https://', $u);
    }

    /** Thân bài từ form soạn (kênh, chữ, hashtag, CTA, media) */
    private function body(array $d): array
    {
        $tags = collect(preg_split('/[\s,]+/u', (string) ($d['hashtags'] ?? '')))->map(fn ($t) => ltrim(trim($t), '#'))->filter()->unique()->take(30)->values()->all();

        return array_filter(['platform' => $d['platform'] ?? null, 'text' => $d['text'] ?? null, 'hashtags' => $tags, 'cta' => $d['cta'] ?? null,
            'media_ids' => array_values(array_map('intval', (array) ($d['media_ids'] ?? [])))], fn ($v) => $v !== null && $v !== '') + ['media_ids' => []];
    }

    private function due(?string $date, ?string $time): ?string
    {
        if (! $date) return null;

        return Carbon::parse($date.' '.($time ?: '09:00'), self::TZ)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function itemSave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'nullable|integer', 'updated_at' => 'nullable|string', 'title' => 'required|string|max:191', 'type' => 'nullable|in:post,task',
            'platforms' => 'nullable|array|max:6', 'platforms.*' => 'in:'.implode(',', MarketingUi::POST_PLATFORMS), 'platform' => 'nullable|in:'.implode(',', MarketingUi::POST_PLATFORMS),
            'text' => 'nullable|string|max:63206', 'hashtags' => 'nullable|string|max:3000', 'cta' => 'nullable|string|max:200', 'media_ids' => 'nullable|array|max:20', 'media_ids.*' => 'integer',
            'due_date' => 'nullable|date', 'due_time' => 'nullable|date_format:H:i', 'project_id' => 'nullable|string|max:64', 'plan_id' => 'nullable|integer', 'notes' => 'nullable|string|max:5000']);
        $type = $d['type'] ?? 'post';
        $due = $this->due($d['due_date'] ?? null, $d['due_time'] ?? null);
        if (! empty($d['id'])) {
            // giữ các khoá khác của thân bài (bài chiến dịch: thứ tự, phễu, giờ vàng…) — dịch vụ thay cả thân bài khi sửa
            $old = (array) ($c->get("marketing/items/{$d['id']}")['data']['body'] ?? []);
            $body = $type === 'task' ? ['notes' => $d['notes'] ?? ''] : array_merge(Arr::except($old, ['platform', 'text', 'hashtags', 'cta', 'media_ids']), $this->body($d));
            $item = $c->patch("marketing/items/{$d['id']}", ['updated_at' => $d['updated_at'] ?? '', 'title' => $d['title'], 'body' => $body, 'due_at' => $due, 'due_timezone' => self::TZ])['data'] ?? [];

            return ['Đã lưu "'.$d['title'].'"', $item, 'sửa bài #'.$d['id'].' "'.$d['title'].'"'];
        }
        // tạo mới: mỗi kênh chọn → 1 bài (mỗi kênh có giới hạn chữ / định dạng riêng, như dịch vụ marketing)
        $platforms = $type === 'task' ? [null] : (($d['platforms'] ?? []) ?: [$d['platform'] ?? null]);
        $made = [];
        foreach ($platforms as $p) {
            $made[] = $c->post('marketing/items', array_filter(['type' => $type, 'title' => $d['title'], 'body' => $type === 'task' ? ['notes' => $d['notes'] ?? ''] : $this->body(['platform' => $p] + $d),
                'project_id' => $d['project_id'] ?? null, 'plan_id' => $d['plan_id'] ?? null, 'due_at' => $due, 'due_timezone' => self::TZ], fn ($v) => $v !== null))['data'] ?? [];
        }

        return [count($made) > 1 ? 'Đã tạo '.count($made).' bài ('.count($made).' kênh)' : 'Đã tạo "'.$d['title'].'"', $made, 'tạo bài "'.$d['title'].'" ('.implode(', ', array_filter($platforms)).') #'.implode(', #', array_column($made, 'id'))];
    }

    private function itemDelete(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $c->delete("marketing/items/{$id}");

        return ['Đã xoá bài', null, 'xoá bài #'.$id.' "'.$r->input('title').'"'];
    }

    private function itemDuplicate(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $src = $c->get("marketing/items/{$id}")['data'] ?? [];
        $body = Arr::only((array) ($src['body'] ?? []), ['platform', 'text', 'hashtags', 'cta', 'media_ids', 'notes']);
        $new = $c->post('marketing/items', array_filter(['type' => $src['type'] === 'task' ? 'task' : 'post', 'title' => Str::limit(($src['title'] ?? 'Bài').' (bản sao)', 188, ''), 'body' => $body ?: null,
            'project_id' => $src['project_id'] ?? null, 'plan_id' => $src['plan_id'] ?? null, 'due_at' => $src['due_at'] ?? null, 'due_timezone' => $src['due_timezone'] ?? self::TZ], fn ($v) => $v !== null))['data'] ?? [];

        return ['Đã nhân bản thành bài nháp #'.($new['id'] ?? '?'), $new, 'nhân bản bài #'.$id.' → #'.($new['id'] ?? '?')];
    }

    private function itemMove(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'status' => 'required|in:todo,doing,review,done,cancelled']);
        $item = $c->post("marketing/items/{$d['id']}/move", ['status' => $d['status']])['data'] ?? [];

        return ['Đã chuyển sang "'.MarketingUi::STATUS[$d['status']][0].'"', $item, 'chuyển bài #'.$d['id'].' sang '.$d['status']];
    }

    private function itemAssign(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'assignee' => 'nullable|regex:/^(member|teammate):\d+$/']);
        [$type, $aid] = ! empty($d['assignee']) ? explode(':', $d['assignee']) : [null, null];
        $item = $c->post("marketing/items/{$d['id']}/assign", ['assignee_type' => $type, 'assignee_id' => $aid ? (int) $aid : null])['data'] ?? [];

        return [$type ? 'Đã giao cho '.MarketingClient::brandless($item['assignee']['name'] ?? '#'.$aid) : 'Đã bỏ người phụ trách', $item, 'giao bài #'.$d['id'].' cho '.($d['assignee'] ?: '(không ai)')];
    }

    private function itemRequest(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $item = $c->post("marketing/items/{$id}/request-approval")['data'] ?? [];

        return ['Đã gửi duyệt', $item, 'gửi duyệt bài #'.$id];
    }

    /** Trả lại để sửa: ghi lý do vào thảo luận + chuyển về "Đang làm" (rút yêu cầu duyệt) — thay cho Từ chối (dịch vụ chỉ cho người đăng nhập bấm) */
    private function itemReturn(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'reason' => 'required|string|max:1000']);
        $c->post("marketing/items/{$d['id']}/messages", ['body' => 'Trả lại để sửa ('.$r->user()->name.'): '.$d['reason']]);
        $item = $c->post("marketing/items/{$d['id']}/move", ['status' => 'doing'])['data'] ?? [];

        return ['Đã trả lại bài kèm lý do', $item, 'trả lại bài #'.$d['id'].': '.$d['reason']];
    }

    private function itemArchive(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];

        return ['Đã lưu trữ bài', $c->post("marketing/items/{$id}/archive")['data'] ?? [], 'lưu trữ bài #'.$id];
    }

    private function itemUnarchive(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];

        return ['Đã đưa bài khỏi lưu trữ', $c->post("marketing/items/{$id}/unarchive")['data'] ?? [], 'bỏ lưu trữ bài #'.$id];
    }

    private function itemPosted(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'at' => 'nullable|date']);
        $item = $c->post("marketing/items/{$d['id']}/posted-manually", array_filter(['at' => ! empty($d['at']) ? Carbon::parse($d['at'], self::TZ)->utc()->toIso8601String() : null]))['data'] ?? [];

        return ['Đã đánh dấu đã đăng tay', $item, 'đánh dấu đã đăng tay bài #'.$d['id']];
    }

    private function itemMessage(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'body' => 'required|string|max:5000']);
        $m = $c->post("marketing/items/{$d['id']}/messages", ['body' => $d['body'].' — '.$r->user()->name])['data'] ?? [];

        return ['Đã gửi trao đổi', $m, 'trao đổi ở bài #'.$d['id']];
    }

    private function itemSchedule(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'account_ids' => 'required|array|min:1|max:10', 'account_ids.*' => 'integer', 'date' => 'required|date|after_or_equal:today', 'time' => 'required|date_format:H:i']);
        $at = Carbon::parse($d['date'].' '.$d['time'], self::TZ);
        abort_if($at->isPast(), 422, 'Giờ đăng phải ở tương lai.');
        $posts = $c->post("marketing/items/{$d['id']}/publications", ['social_account_ids' => array_map('intval', $d['account_ids']), 'publish_at' => $at->format('Y-m-d\TH:i'), 'timezone' => self::TZ])['data'] ?? [];

        return ['Đã lên lịch đăng lúc '.$at->format('H:i d/m/Y'), $posts, 'lên lịch bài #'.$d['id'].' lúc '.$at->format('H:i d/m/Y').' lên '.count($d['account_ids']).' kênh'];
    }

    /** Lịch: kéo bài sang ngày khác → đổi hạn (giữ giờ) */
    private function itemRedate(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'date' => 'required|date']);
        $item = $c->get("marketing/items/{$d['id']}")['data'] ?? [];
        $time = $item['due_at'] ? Carbon::parse($item['due_at'])->timezone(self::TZ)->format('H:i') : '09:00';
        $new = $c->patch("marketing/items/{$d['id']}", ['updated_at' => $item['updated_at'], 'due_at' => $this->due($d['date'], $time), 'due_timezone' => self::TZ])['data'] ?? [];

        return ['Đã dời sang '.Carbon::parse($d['date'])->format('d/m'), $new, 'dời bài #'.$d['id'].' "'.($item['title'] ?? '').'" sang '.$d['date'].' '.$time];
    }

    private function itemsBulk(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['bulk' => 'required|in:request_approval,archive,unarchive,delete', 'ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer']);
        $res = $c->post('marketing/items/bulk', ['action' => $d['bulk'], 'ids' => array_map('intval', $d['ids'])])['data'] ?? [];
        $label = ['request_approval' => 'gửi duyệt', 'archive' => 'lưu trữ', 'unarchive' => 'bỏ lưu trữ', 'delete' => 'xoá'][$d['bulk']];
        $msg = 'Đã '.$label.' '.count($res['done'] ?? []).' bài'.(($res['refused'] ?? []) ? ' · '.count($res['refused']).' bài không được: '.MarketingClient::brandless($res['refused'][0]['message'] ?? '') : '');

        return [$msg, $res, 'hàng loạt '.$label.' bài #'.implode(', #', $d['ids'])];
    }

    private function publicationCancel(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'attempt' => 'required|integer']);
        $c->post("marketing/publications/{$d['id']}/cancel", ['attempt' => (int) $d['attempt']]);

        return ['Đã huỷ lịch đăng', null, 'huỷ lịch đăng #'.$d['id']];
    }

    private function publicationReschedule(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'expected' => 'required|string', 'date' => 'required|date', 'time' => 'required|date_format:H:i']);
        $at = Carbon::parse($d['date'].' '.$d['time'], self::TZ);
        $c->post("marketing/publications/{$d['id']}/reschedule", ['publish_at' => $at->utc()->toIso8601String(), 'expected_publish_at' => $d['expected']]);

        return ['Đã đổi giờ đăng sang '.$at->timezone(self::TZ)->format('H:i d/m'), null, 'đổi giờ đăng #'.$d['id']];
    }

    private function mediaUpload(Request $r, MarketingClient $c): array
    {
        $r->validate(['file' => 'required|file|max:102400|mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime']);
        $f = $r->file('file');
        $m = $c->upload('marketing/media', (string) file_get_contents($f->getRealPath()), $f->getClientOriginalName())['data'] ?? [];

        return ['Đã tải lên '.$f->getClientOriginalName(), $m, 'tải media '.$f->getClientOriginalName().' (#'.($m['id'] ?? '?').')'];
    }

    /** Đưa ảnh SP / file kho hệ thống sang thư viện media marketing */
    private function mediaImport(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['source' => 'required|in:product,opg', 'product_id' => 'required_if:source,product|integer', 'idx' => 'nullable|integer|min:0|max:10', 'path' => 'required_if:source,opg|string|max:500']);
        if ($d['source'] === 'product') {
            $p = $this->products()->findOrFail($d['product_id']);
            $src = collect([$p->thumbnail, ...array_slice((array) $p->images, 0, 3)])->filter()->unique()->values()->get((int) ($d['idx'] ?? 0)) ?? abort(422, 'SP không có ảnh này.');
            $path = str_starts_with($src, 'http') ? Files::pathFromUrl($src) : $src;
            $bytes = $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->get($path) : Http::timeout(30)->get(str_starts_with($src, 'http') ? $src : url(Files::url($src)))->throw()->body();
            $name = Str::slug($p->code ?: $p->name).'-'.((int) ($d['idx'] ?? 0) + 1).'.'.(pathinfo(parse_url($src, PHP_URL_PATH) ?: $src, PATHINFO_EXTENSION) ?: 'jpg');
        } else {
            $path = trim(str_replace('..', '', $d['path']), '/');
            $bytes = Storage::disk(MediaController::SOURCES['opg'][0])->get($path) ?? abort(404);
            $name = basename($path);
        }
        abort_if(strlen((string) $bytes) > 100 * 1024 * 1024, 422, 'File quá lớn (tối đa 100 MB).');
        $m = $c->upload('marketing/media', (string) $bytes, $name)['data'] ?? [];

        return ['Đã thêm '.$name, $m, 'thêm media '.$name.' từ '.($d['source'] === 'product' ? 'SP #'.$d['product_id'] : 'kho file')];
    }

    private function campaignCreate(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['project_id' => 'required|string|max:64', 'name' => 'required|string|min:3|max:120', 'brief' => 'required|string|max:5000', 'platforms' => 'required|array|min:1|max:5',
            'platforms.*' => 'string|max:40', 'post_count' => 'required|integer|min:1|max:60', 'starts_on' => 'required|date|after_or_equal:today', 'ends_on' => 'required|date|after_or_equal:starts_on',
            'industry' => 'required|string|max:40', 'contact' => 'nullable|string|max:500', 'audience_text' => 'nullable|string|max:500', 'style' => 'nullable|string|max:40',
            'length' => 'nullable|string|max:40', 'formula' => 'nullable|string|max:40', 'language' => 'nullable|string|max:5', 'region_code' => 'nullable|string|max:64']);
        $out = $c->post('marketing/campaigns', array_filter(Arr::except($d, ['region_code']) + ['timezone' => self::TZ,
            'locations' => [array_filter(['country' => 'VN', 'region_code' => $d['region_code'] ?? null])]], fn ($v) => $v !== null && $v !== ''))['data'] ?? [];
        $warn = collect($out['warnings'] ?? [])->pluck('message')->map(fn ($m) => MarketingClient::brandless($m))->implode(' ');

        return ['Đã tạo chiến dịch — AI đang viết '.($d['post_count'] * count($d['platforms'])).' bài, xong sẽ hiện ở tab Duyệt.'.($warn ? ' Lưu ý: '.$warn : ''), $out, 'tạo chiến dịch "'.$d['name'].'"'];
    }

    private function campaignUpdate(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'name' => 'required|string|max:240', 'notes' => 'nullable|string|max:4000', 'updated_at' => 'nullable|string']);
        $out = $c->patch("marketing/campaigns/{$d['id']}", array_filter(['name' => $d['name'], 'notes' => $d['notes'] ?? null, 'updated_at' => $d['updated_at'] ?? null], fn ($v) => $v !== null))['data'] ?? [];

        return ['Đã lưu chiến dịch', $out, 'sửa chiến dịch #'.$d['id'].' "'.$d['name'].'"'];
    }

    private function campaignDelete(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $c->delete("marketing/campaigns/{$id}");

        return ['Đã xoá chiến dịch', null, 'xoá chiến dịch #'.$id.' "'.$r->input('title').'"'];
    }

    private function campaignArchive(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];

        return ['Đã lưu trữ chiến dịch', $c->post("marketing/campaigns/{$id}/archive")['data'] ?? [], 'lưu trữ chiến dịch #'.$id];
    }

    private function campaignUnarchive(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];

        return ['Đã khôi phục chiến dịch', $c->post("marketing/campaigns/{$id}/unarchive")['data'] ?? [], 'bỏ lưu trữ chiến dịch #'.$id];
    }

    private function linkCreate(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['project_id' => 'required|string|max:64', 'destination' => 'nullable|url|max:2048', 'product_id' => 'nullable|integer', 'label' => 'nullable|string|max:120',
            'utm_source' => 'nullable|string|max:100', 'utm_medium' => 'nullable|string|max:100', 'utm_campaign' => 'nullable|string|max:100', 'plan_id' => 'nullable|integer']);
        $p = ! empty($d['product_id']) ? $this->products()->findOrFail($d['product_id']) : null;
        $dest = $d['destination'] ?? $p?->url() ?? abort(422, 'Nhập link đích hoặc chọn sản phẩm.');
        $link = $c->post('marketing/links', array_filter(['project_id' => $d['project_id'], 'destination' => $dest, 'label' => ($d['label'] ?? null) ?: ($p ? mb_substr($p->name, 0, 120) : null),
            'utm_source' => $d['utm_source'] ?? null, 'utm_medium' => $d['utm_medium'] ?? null, 'utm_campaign' => ($d['utm_campaign'] ?? null) ?: ($p ? 'opg-'.$p->code : null), 'plan_id' => $d['plan_id'] ?? null]))['data'] ?? [];

        return ['Đã tạo link '.($link['short_url'] ?? ''), $link, 'tạo link theo dõi '.($link['short_url'] ?? '').' → '.$dest];
    }

    private function linkToggle(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'enabled' => 'required|boolean']);
        $link = $c->post("marketing/links/{$d['id']}/".($d['enabled'] ? 'enable' : 'disable'))['data'] ?? [];

        return [$d['enabled'] ? 'Đã bật lại link' : 'Đã tắt link (người bấm sẽ thấy trang báo link đã tắt)', $link, ($d['enabled'] ? 'bật' : 'tắt').' link #'.$d['id']];
    }

    private function inboxUpdate(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'updated_at' => 'required|string', 'status' => 'nullable|in:open,done,ignored', 'assigned_to' => 'nullable|integer']);
        $body = ['updated_at' => $d['updated_at']] + ($r->has('status') ? ['status' => $d['status']] : []) + ($r->has('assigned_to') ? ['assigned_to' => $d['assigned_to']] : []);
        $item = $c->patch("marketing/inbox/{$d['id']}", $body)['data'] ?? [];

        return ['Đã cập nhật tin', $item, 'cập nhật tin hộp thư #'.$d['id'].' '.json_encode(Arr::except($body, 'updated_at'))];
    }

    /** Trả lời: tạo bản nháp trả lời + gửi duyệt (người có quyền duyệt bấm gửi trên dịch vụ, như luật dịch vụ) */
    private function inboxReply(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'body' => 'required|string|max:20000', 'submit' => 'nullable|boolean']);
        $reply = $c->post("marketing/inbox/{$d['id']}/replies", ['body' => $d['body']])['data'] ?? [];
        if (($d['submit'] ?? true) && ! empty($reply['id'])) {
            [$sub, $err] = $this->safe(fn () => $c->post("marketing/replies/{$reply['id']}/submit"));
            if ($sub) $reply = $sub['data'] ?? $reply;
        }

        return [empty($err) ? 'Đã lưu câu trả lời và gửi duyệt' : 'Đã lưu nháp trả lời (chưa gửi duyệt: '.$err.')', $reply, 'soạn trả lời tin #'.$d['id']];
    }

    private function inboxAiDraft(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $c->post("marketing/inbox/{$id}/draft");

        return ['AI đang soạn gợi ý trả lời — mở lại tin sau ít giây', null, 'nhờ AI soạn trả lời tin #'.$id];
    }

    private function ruleSave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:120', 'enabled' => 'nullable|boolean', 'keywords' => 'nullable|string|max:2000',
            'categories' => 'nullable|array', 'categories.*' => 'in:'.implode(',', array_keys(MarketingUi::INBOX_CATEGORY)), 'sentiments' => 'nullable|array', 'sentiments.*' => 'in:positive,neutral,negative,mixed',
            'kinds' => 'nullable|array', 'kinds.*' => 'in:comment,message,review', 'label' => 'nullable|string|max:40', 'priority' => 'nullable|in:high,normal,low', 'stop' => 'nullable|boolean']);
        $kw = collect(explode(',', (string) ($d['keywords'] ?? '')))->map(fn ($k) => trim($k))->filter()->take(20)->values()->all();
        $body = ['name' => $d['name'], 'enabled' => (bool) ($d['enabled'] ?? true),
            'conditions' => array_filter(['keywords' => $kw, 'categories' => $d['categories'] ?? [], 'sentiments' => $d['sentiments'] ?? [], 'kinds' => $d['kinds'] ?? []]) ?: (object) [],
            'actions' => array_filter(['label' => $d['label'] ?? null, 'priority' => $d['priority'] ?? null, 'stop' => (bool) ($d['stop'] ?? false)], fn ($v) => $v !== null && $v !== '')];
        $rule = ! empty($d['id']) ? $c->patch("marketing/inbox-rules/{$d['id']}", $body) : $c->post('marketing/inbox-rules', $body);

        return ['Đã lưu luật "'.$d['name'].'"', $rule['data'] ?? [], (! empty($d['id']) ? 'sửa' : 'tạo').' luật hộp thư "'.$d['name'].'"'];
    }

    private function ruleDelete(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $c->delete("marketing/inbox-rules/{$id}");

        return ['Đã xoá luật', null, 'xoá luật hộp thư #'.$id];
    }

    private function brandSave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['project' => 'required|string|max:64', 'tone' => 'nullable|string|max:2000', 'signature' => 'nullable|string|max:191', 'language' => 'nullable|in:vi,en',
            'words_preferred' => 'nullable|string|max:3000', 'words_avoided' => 'nullable|string|max:3000', 'facts' => 'nullable|array|max:50', 'facts.*.id' => 'nullable|string|max:32',
            'facts.*.label' => 'required|string|max:60', 'facts.*.value' => 'required|string|max:300', 'facts.*.auto_reply' => 'nullable|boolean']);
        $words = fn ($s) => collect(explode(',', (string) $s))->map(fn ($w) => trim($w))->filter()->take(50)->values()->all();
        $out = $c->put('marketing/brand-profile?project='.urlencode($d['project']), ['project' => $d['project'], 'tone' => $d['tone'] ?? null, 'signature' => $d['signature'] ?? null,
            'language' => $d['language'] ?? 'vi', 'words_preferred' => $words($d['words_preferred'] ?? ''), 'words_avoided' => $words($d['words_avoided'] ?? ''),
            'facts' => collect($d['facts'] ?? [])->map(fn ($f) => array_filter(['id' => $f['id'] ?? null, 'label' => $f['label'], 'value' => $f['value']]) + ['auto_reply' => (bool) ($f['auto_reply'] ?? false)])->values()->all()])['data'] ?? [];

        return ['Đã lưu hồ sơ thương hiệu', $out, 'sửa hồ sơ thương hiệu (dự án '.$d['project'].')'];
    }

    private function dateSave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'nullable|integer', 'kind' => 'nullable|in:date,blackout', 'name' => 'required|string|max:120', 'date' => 'required|date', 'ends_on' => 'nullable|date|after_or_equal:date',
            'yearly' => 'nullable|boolean', 'lead_days' => 'nullable|integer|min:0|max:120']);
        $body = array_filter(['name' => $d['name'], 'date' => Carbon::parse($d['date'])->toDateString(), 'ends_on' => ! empty($d['ends_on']) ? Carbon::parse($d['ends_on'])->toDateString() : null,
            'yearly' => (bool) ($d['yearly'] ?? false), 'lead_days' => isset($d['lead_days']) ? (int) $d['lead_days'] : null], fn ($v) => $v !== null);
        $out = ! empty($d['id']) ? $c->patch("marketing/custom-dates/{$d['id']}", $body) : $c->post('marketing/custom-dates', $body + ['kind' => $d['kind'] ?? 'date']);

        return ['Đã lưu ngày "'.$d['name'].'"', $out['data'] ?? [], (! empty($d['id']) ? 'sửa' : 'thêm').' ngày đặc biệt "'.$d['name'].'" '.$body['date']];
    }

    private function dateDelete(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $c->delete("marketing/custom-dates/{$id}");

        return ['Đã xoá ngày', null, 'xoá ngày đặc biệt #'.$id];
    }

    /* ---------- duyệt / đăng (token cần quyền marketing.approve) ---------- */

    /** updated_at hiện tại của bài (dịch vụ chống ghi đè: 409 stale khi khác) */
    private function stamp(MarketingClient $c, int $id, ?string $given): string
    {
        return $given ?: (string) ($c->get("marketing/items/{$id}")['data']['updated_at'] ?? '');
    }

    private function itemApprove(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'updated_at' => 'nullable|string', 'note' => 'nullable|string|max:1000']);
        $item = $c->post("marketing/items/{$d['id']}/approve", array_filter(['updated_at' => $this->stamp($c, $d['id'], $d['updated_at'] ?? null), 'note' => $d['note'] ?? null]))['data'] ?? [];

        return ['Đã duyệt "'.($item['title'] ?? $r->input('title', '#'.$d['id'])).'"', $item, 'duyệt bài #'.$d['id']];
    }

    /** Từ chối kèm lý do; token chưa được cấp → tự Trả lại kèm lý do (cách cũ) để người làm vẫn thấy */
    private function itemReject(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'updated_at' => 'nullable|string', 'reason' => 'required|string|max:1000']);
        try {
            $item = $c->post("marketing/items/{$d['id']}/reject", ['updated_at' => $this->stamp($c, $d['id'], $d['updated_at'] ?? null), 'note' => $d['reason'].' — '.$r->user()->name])['data'] ?? [];
        } catch (\RuntimeException $e) {
            if (! $c->notGranted()) throw $e;
            [, $item] = $this->itemReturn($r, $c);

            return ['Dịch vụ chưa cho từ chối qua token — đã Trả lại kèm lý do thay', $item, 'trả lại bài #'.$d['id'].' (thay từ chối): '.$d['reason']];
        }

        return ['Đã từ chối — người làm thấy lý do', $item, 'từ chối bài #'.$d['id'].': '.$d['reason']];
    }

    private function itemApproveSchedule(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'updated_at' => 'nullable|string', 'account_ids' => 'required|array|min:1|max:10', 'account_ids.*' => 'integer',
            'now' => 'nullable|boolean', 'date' => 'exclude_if:now,true|required|date', 'time' => 'exclude_if:now,true|required|date_format:H:i']);
        $now = (bool) ($d['now'] ?? false);
        $at = $now ? null : Carbon::parse($d['date'].' '.$d['time'], self::TZ);
        abort_if($at && $at->isPast(), 422, 'Giờ đăng phải ở tương lai.');
        $res = $c->post("marketing/items/{$d['id']}/approve-and-schedule", ['updated_at' => $this->stamp($c, $d['id'], $d['updated_at'] ?? null), 'social_account_ids' => array_map('intval', $d['account_ids']),
            'timezone' => self::TZ] + ($now ? ['now' => true] : ['publish_at' => $at->format('Y-m-d\TH:i')]))['data'] ?? [];
        $when = $now ? 'đăng ngay' : 'lên lịch '.$at->format('H:i d/m/Y');
        $msg = ! empty($res['schedule_error']) ? 'Đã duyệt, nhưng chưa '.$when.': '.MarketingClient::brandless($res['schedule_error']['message'] ?? '').' — mở bài để lên lịch lại.'
            : 'Đã duyệt và '.$when.' lên '.count($d['account_ids']).' kênh';

        return [$msg, $res, 'duyệt & '.$when.' bài #'.$d['id'].' lên '.count($d['account_ids']).' kênh'.(! empty($res['schedule_error']) ? ' (lịch lỗi: '.($res['schedule_error']['code'] ?? '?').')' : '')];
    }

    private function itemPublishNow(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'account_ids' => 'required|array|min:1|max:10', 'account_ids.*' => 'integer']);
        $posts = $c->post("marketing/items/{$d['id']}/publications", ['social_account_ids' => array_map('intval', $d['account_ids']), 'publish_at' => null, 'timezone' => self::TZ])['data'] ?? [];

        return ['Đang đăng lên '.count($d['account_ids']).' kênh — trạng thái hiện ở mục Duyệt & đăng của bài', $posts, 'đăng ngay bài #'.$d['id'].' lên '.count($d['account_ids']).' kênh'];
    }

    /** Duyệt hàng loạt (lần lượt từng bài); chưa được cấp quyền ở bài đầu → báo hướng dẫn, không thử tiếp */
    private function itemsApprove(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['items' => 'required|array|min:1|max:50', 'items.*.id' => 'required|integer', 'items.*.updated_at' => 'nullable|string']);
        $done = $fail = [];
        foreach ($d['items'] as $it) {
            try {
                $c->post("marketing/items/{$it['id']}/approve", ['updated_at' => $this->stamp($c, (int) $it['id'], $it['updated_at'] ?? null)]);
                $done[] = (int) $it['id'];
            } catch (\RuntimeException $e) {
                if ($c->notGranted()) { if (! $done) throw $e; $fail[] = $e->getMessage(); break; }
                $fail[] = $e->getMessage();
            }
        }
        if (! $done) throw new \RuntimeException('Không duyệt được bài nào: '.($fail[0] ?? ''));

        return ['Đã duyệt '.count($done).' bài'.($fail ? ' · '.(count($d['items']) - count($done)).' bài chưa được: '.$fail[0] : ''), ['done' => $done], 'duyệt hàng loạt bài #'.implode(', #', $done)];
    }

    private function publicationResend(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'attempt' => 'required|integer|min:1', 'confirm_not_live' => 'nullable|boolean']);
        $post = $c->post("marketing/publications/{$d['id']}/resend", ['attempt' => (int) $d['attempt']] + (! empty($d['confirm_not_live']) ? ['confirm_not_live' => true] : []))['data'] ?? [];

        return ['Đã gửi lại bài — chờ nền tảng nhận', $post, 'gửi lại lượt đăng #'.$d['id']];
    }

    private function publicationMarkSent(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'attempt' => 'required|integer|min:1', 'platform_url' => 'nullable|url|max:2048']);
        $post = $c->post("marketing/publications/{$d['id']}/mark-sent", array_filter(['attempt' => (int) $d['attempt'], 'platform_url' => $d['platform_url'] ?? null]))['data'] ?? [];

        return ['Đã đánh dấu bài đã lên', $post, 'đánh dấu đã lên lượt đăng #'.$d['id']];
    }

    /** Trả lời hộp thư: duyệt (gửi) / từ chối / huỷ / gỡ / gửi lại / đã gửi / bỏ */
    private function replyDo(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'op' => 'required|in:approve,reject,cancel,undo,resend,mark_sent,discard', 'attempt' => 'nullable|integer|min:1',
            'note' => 'nullable|string|max:1000', 'confirm_not_live' => 'nullable|boolean']);
        $attempt = ['attempt' => (int) ($d['attempt'] ?? 1)];
        $body = match ($d['op']) {
            'reject' => array_filter(['note' => $d['note'] ?? null]),
            'resend' => $attempt + (! empty($d['confirm_not_live']) ? ['confirm_not_live' => true] : []),
            'mark_sent' => $attempt,
            'discard' => $attempt + ['confirm_not_live' => (bool) ($d['confirm_not_live'] ?? false)],
            default => [],
        };
        $reply = $c->post("marketing/replies/{$d['id']}/".str_replace('_', '-', $d['op']), $body)['data'] ?? [];
        $label = ['approve' => 'duyệt & gửi', 'reject' => 'từ chối', 'cancel' => 'huỷ', 'undo' => 'gỡ', 'resend' => 'gửi lại', 'mark_sent' => 'đánh dấu đã gửi', 'discard' => 'bỏ'][$d['op']];

        return ['Đã '.$label.' câu trả lời', $reply, $label.' trả lời hộp thư #'.$d['id'].(! empty($d['note']) ? ': '.$d['note'] : '')];
    }

    /* ---------- kênh (token cần quyền social_accounts.connect) ---------- */

    /** Xin phiên nối kênh (URL dùng 1 lần, ~2 phút) — JS mở ngay ở tab mới; dịch vụ đưa về trang `connected` của hệ thống */
    private function accountConnect(Request $r, MarketingClient $c): array
    {
        $p = $r->validate(['platform' => 'required|string|regex:/^[a-z_]{2,40}$/'])['platform'];
        $res = $c->post('marketing/social-accounts/connect', ['platform' => $p, 'return_url' => $this->returnUrl()]);
        abort_unless(is_string($res['url'] ?? null) && str_starts_with($res['url'], 'https://'), 422, 'Dịch vụ marketing không trả link nối kênh.');

        return ['Đang mở trang nối '.MarketingUi::platform($p)['label'].'…', ['url' => $res['url'], 'expires_in' => (int) ($res['expires_in'] ?? 120)], 'mở phiên nối kênh '.$p];
    }

    private function accountCheck(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $a = $c->post("marketing/social-accounts/{$id}/check")['data'] ?? [];
        $st = MarketingUi::ACCOUNT_STATUS[$a['status'] ?? ''][0] ?? ($a['status'] ?? '?');

        return ['Đã kiểm tra "'.MarketingClient::brandless($a['name'] ?? '#'.$id).'": '.$st, $a, 'kiểm tra kênh #'.$id.' → '.($a['status'] ?? '?')];
    }

    private function accountRefresh(Request $r, MarketingClient $c): array
    {
        $id = (int) $r->validate(['id' => 'required|integer'])['id'];
        $res = $c->post("marketing/social-accounts/{$id}/refresh");
        $msg = match ($res['result'] ?? '') { 'refreshed' => 'Đã làm mới quyền truy cập của kênh', 'skipped' => 'Kênh còn hạn, chưa cần làm mới', default => 'Làm mới không thành — nối lại kênh' };

        return [$msg, $res['data'] ?? [], 'làm mới kênh #'.$id.' → '.($res['result'] ?? '?')];
    }

    private function accountDisconnect(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['id' => 'required|integer', 'name' => 'nullable|string|max:191']);
        $res = $c->delete("marketing/social-accounts/{$d['id']}");
        $n = (int) ($res['cancelled_posts'] ?? 0);

        return ['Đã gỡ kênh'.($n ? ' · huỷ '.$n.' bài đã lên lịch' : ''), $res, 'gỡ kênh #'.$d['id'].' "'.($d['name'] ?? '').'"'.($n ? ', huỷ '.$n.' bài' : '')];
    }

    /* ---------- công tắc đăng bài, tự trả lời (token cần quyền marketing.settings) ---------- */

    private const SWITCHES = ['two_person_approval' => 'Duyệt 2 người', 'publishing_paused' => 'Tạm dừng đăng bài', 'auto_reply_paused' => 'Tạm dừng tự trả lời', 'weekly_suggestions_enabled' => 'Gợi ý hằng tuần'];

    private function settingsSave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['key' => 'required|in:'.implode(',', array_keys(self::SWITCHES)), 'value' => 'required|boolean']);
        $on = (bool) $d['value'];
        $s = $c->put('marketing/settings', [$d['key'] => $on])['data'] ?? [];

        return [(self::SWITCHES[$d['key']]).': '.($on ? 'đã bật' : 'đã tắt'), $s, ($on ? 'bật' : 'tắt').' '.self::SWITCHES[$d['key']]];
    }

    private function autoReplySave(Request $r, MarketingClient $c): array
    {
        $d = $r->validate(['account_id' => 'required|integer', 'rules' => 'required|array|min:1|max:20', 'rules.*.category' => 'required|string|max:40', 'rules.*.enabled' => 'required|boolean',
            'rules.*.mode' => 'required|in:template,ai', 'rules.*.template' => 'nullable|string|max:5000', 'rules.*.daily_cap' => 'nullable|integer|min:0|max:65535', 'rules.*.updated_at' => 'nullable|string|max:64']);
        $rules = collect($d['rules'])->map(fn ($x) => ['category' => $x['category'], 'enabled' => (bool) $x['enabled'], 'mode' => $x['mode']]
            + array_filter(['template' => $x['template'] ?? null, 'daily_cap' => isset($x['daily_cap']) ? (int) $x['daily_cap'] : null, 'updated_at' => $x['updated_at'] ?? null], fn ($v) => $v !== null))->values()->all();
        $acc = $c->put("marketing/auto-reply-rules/{$d['account_id']}", ['rules' => $rules])['data'] ?? [];

        return ['Đã lưu tự trả lời', $acc, 'sửa tự trả lời kênh #'.$d['account_id'].': '.collect($rules)->map(fn ($x) => $x['category'].'='.($x['enabled'] ? 'bật' : 'tắt'))->implode(', ')];
    }
}
