<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Jobs\MirrorHubImages;
use App\Models\Hub\{HubBrand, HubPost, HubSavedPost, HubSetting, HubSyncRun};
use App\Models\Store;
use App\Support\Audit;
use App\Support\Hub\{HashtagFilter, Importer, Query, Schedule, Text};
use App\Support\Marketing\MarketingClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Content Hub trong cổng Quản trị (Marketing) — chuyển từ hệ cũ. Tab Thư viện (bài social về brand,
 * lọc / sắp xếp / theo creator / hot / xu hướng), Social listening (xem thẳng dữ liệu project dịch vụ marketing), Đã lưu (theo người), Cấu hình
 * (project dịch vụ marketing, kênh, lịch tự động, crawl ngay, brand, công cụ, nhật ký crawl). Quyền `marketing.manage`; thay đổi ghi nhật ký.
 */
class ContentHubController extends Controller
{
    /** Khoá query chuyển sang dịch vụ marketing (tab Social listening) */
    private const LISTEN_KEYS = ['from', 'to', 'days', 'platform', 'sentiment', 'kind', 'media', 'q', 'author', 'sort', 'direction', 'page', 'per_page', 'limit', 'buzz'];
    public const VIEWS = ['dashboard' => 'Tổng quan', 'hashtag-trends' => 'Hashtag nổi bật', 'topics' => 'Chủ đề', 'peaks' => 'Đỉnh thảo luận', 'feed' => 'Bài nhắc tới', 'influencers' => 'Người ảnh hưởng'];

    public function index(Request $request)
    {
        $f = Query::filters($request->query());
        $per = (int) config('hub.per_page');
        $page = max(1, $request->integer('page', 1));
        $view = in_array($request->query('view'), ['table', 'grid', 'creators'], true) ? $request->query('view') : 'table';
        $sort = isset(Query::SORTS[(string) $request->query('sort')]) ? $request->query('sort') : 'latest';
        $csort = isset(Query::CREATOR_SORTS[(string) $request->query('csort')]) ? $request->query('csort') : 'views';
        if ($view === 'creators') {
            $creators = $f['brand_missing'] ? ['items' => collect(), 'total' => 0, 'pages' => 0] : Query::creators($f, $csort, $page, $per);
            $posts = null;
        } else {
            $posts = Query::sorted(Query::base($f), $sort)->with('brand')->when($f['brand_missing'], fn ($q) => $q->whereRaw('1 = 0'))->paginate(\App\Support\PerPage::get($per))->withQueryString();
            $creators = null;
        }

        return view('portal.content-hub.library', [
            'f' => $f, 'view' => $view, 'sort' => $sort, 'csort' => $csort, 'posts' => $posts, 'creators' => $creators, 'page' => $page,
            'overview' => Query::overview($f['brand_id']), 'brands' => HubBrand::where('is_active', true)->orderBy('name')->get(),
            'tags' => HashtagFilter::forBrands(), 'saved' => HubSavedPost::where('user_id', $request->user()->id)->pluck('hub_post_id')->flip(),
            'running' => Schedule::running(),
        ]);
    }

    public function listening(Request $request, string $view = 'dashboard')
    {
        abort_unless(isset(self::VIEWS[$view]), 404);
        $client = MarketingClient::make();
        $project = HubSetting::current()->listening_project_id;
        $data = $info = $error = null;
        if ($client && $project) {
            $path = 'listening/projects/'.rawurlencode($project);
            try {
                $info = (array) ($client->get($path)['data'] ?? []);
                $query = array_filter($request->only(self::LISTEN_KEYS), fn ($v) => $v !== null && $v !== '');
                $data = $client->get($path.'/'.$view, $query + ($view === 'dashboard' && empty($query['days']) && empty($query['from']) ? ['days' => 30] : []));
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('portal.content-hub.listening', ['view' => $view, 'data' => $data, 'info' => $info, 'error' => $error, 'ready' => $client && $project, 'hasClient' => (bool) $client]);
    }

    public function saved(Request $request)
    {
        $posts = HubPost::whereIn('id', HubSavedPost::where('user_id', $request->user()->id)->select('hub_post_id'))->latest('published_at')->paginate(\App\Support\PerPage::get());

        return view('portal.content-hub.saved', ['posts' => $posts, 'tags' => HashtagFilter::forBrands()]);
    }

    /** Tab Thống kê — chi phí / sản lượng crawl theo khoảng ngày (port tab "Content Hub" ở hệ cũ) */
    public function analytics(Request $request)
    {
        $tz = 'Asia/Ho_Chi_Minh';
        $day = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $from = $day($request->query('from')) ?? now($tz)->subDays(29)->toDateString();
        $to = $day($request->query('to')) ?? now($tz)->toDateString();
        $by = isset(Query::GROUPS[$request->query('by')]) ? $request->query('by') : 'day';
        $valid = $from <= $to;
        $data = $valid ? Query::analytics(\Illuminate\Support\Carbon::parse($from, $tz)->startOfDay(), \Illuminate\Support\Carbon::parse($to, $tz)->endOfDay(), $by) : null;

        return view('portal.content-hub.analytics', ['from' => $from, 'to' => $to, 'by' => $by, 'valid' => $valid, 'data' => $data, 'running' => Schedule::running()]);
    }

    public function toggleSave(Request $request, HubPost $post)
    {
        $row = HubSavedPost::where(['user_id' => $request->user()->id, 'hub_post_id' => $post->id])->first();
        $row ? $row->delete() : HubSavedPost::create(['user_id' => $request->user()->id, 'hub_post_id' => $post->id]);

        return response()->json(['saved' => ! $row]);
    }

    public function hide(Request $request, HubPost $post)
    {
        $hidden = $request->boolean('hidden');
        $old = $post->excluded_reason;
        $post->excluded_reason = $hidden ? 'manual' : null;
        if (! $hidden) $post->excluded_reason = (\App\Support\Hub\RelevanceFilter::forBrands())->reason($post->only(['platform', 'author', 'author_name', 'caption', 'hashtags']));
        $post->save();
        Audit::log(($hidden ? 'Ẩn' : 'Hiện lại').' bài Content Hub '.$post->platform.' @'.$post->author, $post, ['excluded_reason' => $old], ['excluded_reason' => $post->excluded_reason], 'updated');

        return $request->expectsJson() ? response()->json(['excluded_reason' => $post->excluded_reason]) : back()->with('status', $hidden ? 'Đã ẩn bài.' : 'Đã hiện lại bài.');
    }

    // ---------------------------------------------------------------- cấu hình

    public function settings()
    {
        $setting = HubSetting::current();
        $projects = [];
        $projectError = null;
        if ($client = MarketingClient::make()) {
            try { $projects = (array) ($client->get('listening/projects', ['per_page' => 100])['data'] ?? []); } catch (\Throwable $e) { $projectError = $e->getMessage(); }
        }

        return view('portal.content-hub.settings', [
            'setting' => $setting, 'crawl' => $setting->crawlConfig(), 'projects' => $projects, 'projectError' => $projectError, 'hasClient' => (bool) MarketingClient::make(),
            'brands' => HubBrand::withCount(['posts', 'posts as visible_count' => fn ($q) => $q->whereNull('excluded_reason')])->orderBy('name')->get(),
            'stores' => Store::orderBy('name')->get(['id', 'name']), 'runs' => HubSyncRun::with('user:id,name')->latest('started_at')->limit(8)->get(),
            'running' => Schedule::running(), 'missing' => Schedule::missing(), 'next' => Schedule::nextAutoRun(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $d = $request->validate([
            'listening_project_id' => 'nullable|string|max:64',
            'platforms' => 'array', 'platforms.*.enabled' => 'nullable|boolean', 'platforms.*.results' => 'nullable|integer|min:1|max:1000',
            'auto_enabled' => 'nullable|boolean', 'interval_days' => 'required|integer|min:1|max:60', 'hour' => 'required|integer|min:0|max:23',
        ]);
        $s = HubSetting::current();
        $crawl = $s->crawlConfig();
        foreach (HubPost::CRAWL_PLATFORMS as $p) {
            $crawl['platforms'][$p] = ['enabled' => ! empty($d['platforms'][$p]['enabled']), 'results' => (int) ($d['platforms'][$p]['results'] ?? $crawl['platforms'][$p]['results'] ?? 50)];
        }
        $on = $request->boolean('auto_enabled');
        $crawl['auto'] = ['enabled' => $on, 'interval_days' => (int) $d['interval_days'], 'hour' => (int) $d['hour'],
            'enabled_at' => $on ? ($crawl['auto']['enabled'] ? $crawl['auto']['enabled_at'] : now()->toIso8601String()) : null];
        $s->update(['listening_project_id' => ($d['listening_project_id'] ?? '') ?: null, 'crawl' => $crawl]);

        return back()->with('status', 'Đã lưu cấu hình Content Hub.');
    }

    public function saveBrand(Request $request, ?HubBrand $brand = null)
    {
        $d = $request->validate([
            'name' => 'required|string|max:120', 'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9-]*$/', Rule::unique('hub_brands', 'slug')->ignore($brand?->id)],
            'hashtags' => 'required|string|max:2000', 'keywords' => 'nullable|string|max:2000', 'store_id' => 'nullable|exists:stores,id', 'is_active' => 'nullable|boolean',
        ]);
        $tags = Text::list($d['hashtags']);
        if (! $tags) return back()->withErrors(['hashtags' => 'Cần ít nhất 1 hashtag để crawl.'])->withInput();
        $brand ??= new HubBrand();
        $brand->fill(['name' => $d['name'], 'slug' => ($d['slug'] ?? '') ?: Str::slug($d['name']), 'hashtags' => $tags, 'keywords' => Text::list($d['keywords'] ?? '') ?: null,
            'store_id' => $d['store_id'] ?? null, 'is_active' => $request->boolean('is_active', true)])->save();

        return back()->with('status', 'Đã lưu brand '.$brand->name.'. Bấm "Lọc lại" nếu đổi từ khoá để áp cho bài cũ.');
    }

    public function sync(Request $request)
    {
        $d = $request->validate(['platforms' => 'nullable|array', 'platforms.*' => [Rule::in(HubPost::CRAWL_PLATFORMS)], 'brand_id' => 'nullable|exists:hub_brands,id',
            'since' => 'nullable|date_format:Y-m-d', 'sync_only' => 'nullable|boolean']);
        try {
            $run = Schedule::start('manual', array_filter(['platforms' => $d['platforms'] ?? null, 'brand_id' => isset($d['brand_id']) ? (int) $d['brand_id'] : null,
                'since' => $d['since'] ?? null, 'sync_only' => $request->boolean('sync_only')], fn ($v) => $v !== null && $v !== false), $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['sync' => $e->getMessage()]);
        }

        return back()->with('status', 'Đã bắt đầu lượt crawl #'.$run->id.' — xem nhật ký ở dưới.');
    }

    public function run(HubSyncRun $run)
    {
        return response()->json(['status' => $run->status, 'stage' => $run->stage, 'log' => $run->log, 'finished' => $run->status !== 'running']);
    }

    public function refilter()
    {
        $r = (new Importer())->refilter();
        Audit::log('Content Hub: lọc lại toàn bộ bài — hiện '.$r['shown'].', ẩn '.$r['hidden'], event: 'bulk', props: $r);

        return back()->with('status', 'Đã lọc lại: hiện '.$r['shown'].' bài, ẩn '.$r['hidden'].' bài.');
    }

    public function images()
    {
        MirrorHubImages::dispatch();

        return back()->with('status', 'Đang tải ảnh bài về kho (chạy nền).');
    }
}
