<?php

namespace App\Jobs;

use App\Models\Hub\{HubBrand, HubSetting, HubSyncRun};
use App\Support\Hub\{Importer, MentionMapper};
use App\Support\Marketing\MarketingClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Carbon;

/**
 * Content Hub: 1 lượt crawl qua social listening, chạy nhiều bước trên queue (hệ cũ chạy trong process, mất khi restart):
 *  start   — đọc project, thêm hashtag brand thành source, kích collect từng source → collect
 *  collect — hỏi lại project mỗi 20 s (release) tới khi không còn collection đang chạy hoặc hết giờ chờ → sync
 *  sync    — kéo mention dạng bài theo kênh (từ mốc lần trước lùi 7 ngày), lưu qua Importer, ghi mốc → tải ảnh về kho.
 * Port crawler + hub.sync.service.ts. Bỏ Shopee (dịch vụ marketing chỉ có review), Facebook không có source hashtag.
 */
class RunHubCrawl implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 500; // mỗi lượt release để chờ collect tính 1 lần thử
    public int $timeout = 600;

    /** Hashtag brand → source dịch vụ marketing theo kênh */
    public const HASHTAG_SOURCE = ['tiktok' => 'hashtag', 'instagram' => 'hashtag', 'x' => 'keyword#', 'threads' => 'keyword', 'pinterest' => 'keyword'];

    public function __construct(public int $runId) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes((int) config('hub.sync.collect_timeout_minutes') + 60);
    }

    public function handle(): void
    {
        $run = HubSyncRun::find($this->runId);
        if (! $run || $run->status !== 'running') return;
        try {
            $client = MarketingClient::make() ?? throw new \RuntimeException('Chưa có kết nối dịch vụ marketing (Kết nối › Marketing (social)).');
            $project = HubSetting::current()->listening_project_id ?: throw new \RuntimeException('Chưa chọn project listening (Content Hub › Cấu hình).');
            $path = 'listening/projects/'.rawurlencode($project);
            match ($run->stage) {
                'start' => $this->start($run, $client, $path),
                'collect' => $this->wait($run, $client, $path),
                'sync' => $this->sync($run, $client, $path),
                default => null,
            };
        } catch (\Throwable $e) {
            $run->line('LỖI: '.$e->getMessage());
            $run->update(['status' => 'failed', 'stage' => 'done', 'finished_at' => now()]);
        }
    }

    private static function sourceFor(string $platform, string $tag): ?array
    {
        $k = self::HASHTAG_SOURCE[$platform] ?? null;

        return $k ? ['kind' => rtrim($k, '#'), 'value' => $k === 'keyword#' ? '#'.$tag : $tag] : null;
    }

    private static function key(string $platform, string $kind, string $value): string
    {
        return $platform.'|'.$kind.'|'.mb_strtolower(ltrim($value, '#'));
    }

    private function brands(HubSyncRun $run)
    {
        return HubBrand::where('is_active', true)->when($run->options['brand_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->get();
    }

    private function platforms(HubSyncRun $run): array
    {
        return array_values(array_intersect((array) ($run->options['platforms'] ?? []), \App\Models\Hub\HubPost::CRAWL_PLATFORMS));
    }

    private function start(HubSyncRun $run, MarketingClient $client, string $path): void
    {
        $p = (array) ($client->get($path)['data'] ?? []);
        $sources = (array) ($p['sources'] ?? []);
        $run->line('Project listening "'.($p['name'] ?? '?').'": '.count($sources).' source, '.($p['mentions_count'] ?? 0).' mention');
        $collections = [];
        if (! empty($run->options['sync_only'])) {
            $run->line('Không crawl mới, chỉ đồng bộ dữ liệu đã có');
        } elseif (($p['status'] ?? 'active') !== 'active') {
            $run->line('Project đang '.($p['status'] ?? '?').': không crawl, chỉ đồng bộ dữ liệu đã có');
        } else {
            $known = collect($sources)->map(fn ($s) => self::key($s['platform'] ?? '', $s['kind'] ?? '', (string) ($s['value'] ?? '')))->flip();
            $limits = HubSetting::current()->crawlConfig()['platforms'];
            $added = 0;
            foreach ($this->platforms($run) as $platform) {
                foreach ($this->brands($run) as $brand) {
                    foreach ((array) $brand->hashtags as $tag) {
                        if (! ($src = self::sourceFor($platform, $tag)) || isset($known[$k = self::key($platform, $src['kind'], $src['value'])])) continue;
                        $known[$k] = true;
                        try {
                            $client->post($path.'/sources', ['platform' => $platform, 'kind' => $src['kind'], 'value' => $src['value'], 'results_limit' => (int) ($limits[$platform]['results'] ?? 50)]);
                            $added++;
                            $run->line("[$platform] thêm source {$src['kind']} \"{$src['value']}\" ({$brand->name})");
                        } catch (\Throwable $e) {
                            $run->line("[$platform] không thêm được source \"{$src['value']}\": ".$e->getMessage());
                        }
                    }
                }
            }
            if ($added) $sources = (array) ($client->get($path)['data']['sources'] ?? []);
            $brandSources = $this->brandSources($sources, $this->brands($run));
            foreach ($sources as $s) {
                if (empty($s['is_active']) || ! in_array($s['platform'] ?? '', $this->platforms($run), true)) continue;
                if (! empty($run->options['brand_id']) && ! isset($brandSources[$s['id']])) continue;
                try {
                    $c = (array) ($client->post($path.'/sources/'.rawurlencode((string) $s['id']).'/collect')['data'] ?? []);
                    if (isset($c['id'])) $collections[(string) $c['id']] = ['source' => (string) $s['id'], 'label' => "[{$s['platform']}] {$s['kind']} \"{$s['value']}\""];
                } catch (\Throwable $e) {
                    $run->line("[{$s['platform']}] không crawl được {$s['kind']} \"{$s['value']}\": ".$e->getMessage());
                }
            }
            $run->line($collections ? 'Đang crawl '.count($collections).' source…' : 'Không có source nào để crawl');
        }
        $run->update(['collections' => $collections, 'stage' => $collections ? 'collect' : 'sync', 'stats' => ['collect_started' => now()->toIso8601String()] + (array) $run->stats]);
        $collections ? $this->release((int) config('hub.sync.poll_seconds')) : $this->sync($run, $client, $path);
    }

    private function wait(HubSyncRun $run, MarketingClient $client, string $path): void
    {
        $pending = (array) $run->collections;
        try {
            $p = (array) ($client->get($path)['data'] ?? []);
            $cols = collect((array) ($p['collections'] ?? []))->keyBy(fn ($c) => (string) $c['id']);
            $srcStatus = collect((array) ($p['sources'] ?? []))->mapWithKeys(fn ($s) => [(string) $s['id'] => $s['status'] ?? null]);
            foreach ($pending as $id => $info) {
                $c = $cols[$id] ?? null;
                $status = $c['status'] ?? $srcStatus[$info['source']] ?? null;
                if (! $status || $status === 'running') continue;
                unset($pending[$id]);
                $run->line($info['label'].': '.$status.($c ? ', '.($c['items_found'] ?? 0).' bài, '.($c['mentions_new'] ?? 0).' mới'.(! empty($c['error']) ? ', '.$c['error'] : '') : ''));
            }
        } catch (\Throwable $e) {
            // lỗi 1 lượt hỏi: hỏi lại lượt sau
        }
        $deadline = Carbon::parse($run->stats['collect_started'] ?? now())->addMinutes((int) config('hub.sync.collect_timeout_minutes'));
        if ($pending && now()->lt($deadline)) {
            $run->update(['collections' => $pending]);
            $this->release((int) config('hub.sync.poll_seconds'));

            return;
        }
        if ($pending) $run->line('Hết giờ chờ, còn '.count($pending).' source đang crawl: đồng bộ phần đã có');
        $run->update(['collections' => [], 'stage' => 'sync']);
        $this->sync($run, $client, $path);
    }

    private function sync(HubSyncRun $run, MarketingClient $client, string $path): void
    {
        $setting = HubSetting::current();
        $cursors = (array) $setting->cursors;
        $p = (array) ($client->get($path)['data'] ?? []);
        $brandOf = $this->brandSources((array) ($p['sources'] ?? []), HubBrand::where('is_active', true)->get());
        $importer = new Importer();
        $stats = (array) $run->stats;
        $ok = true;
        foreach ($this->platforms($run) as $platform) {
            try {
                $from = $run->options['since'] ?? (isset($cursors["listening/$platform"])
                    ? Carbon::parse($cursors["listening/$platform"])->timezone('Asia/Ho_Chi_Minh')->subDays((int) config('hub.sync.lookback_days'))->toDateString() : null);
                $items = [];
                for ($page = 1; $page <= 200; $page++) {
                    $res = $client->get($path.'/mentions', array_filter(['kind' => 'post', 'platform' => $platform, 'from' => $from, 'sort' => 'published_at', 'per_page' => 100, 'page' => $page]));
                    $data = (array) ($res['data'] ?? []);
                    array_push($items, ...$data);
                    if (! $data || $page >= (int) ($res['meta']['last_page'] ?? $page)) break;
                }
                $run->line("[$platform] ".count($items).' bài từ social listening'.($from ? " (đăng từ $from)" : ''));
                $s = Importer::EMPTY;
                $groups = [];
                foreach ($items as $m) {
                    if (! ($post = MentionMapper::map((array) $m))) { $s['skipped']++; continue; }
                    $groups[$brandOf[(string) ($m['source_id'] ?? '')] ?? 0][] = $post;
                }
                foreach ($groups as $brandId => $posts) $s = $importer->save($platform, $posts, $brandId ?: null, $s);
                $stats[$platform] = $s + ['items' => count($items)];
                $run->line("[$platform] mới {$s['created']}, cập nhật {$s['updated']}, bỏ qua {$s['skipped']}, ẩn (không liên quan) {$s['excluded']}, lỗi {$s['failed']}");
                if (empty($run->options['brand_id']) && empty($run->options['since'])) $cursors["listening/$platform"] = now()->toIso8601String();
            } catch (\Throwable $e) {
                $ok = false;
                $stats[$platform] = ['failed' => -1];
                $run->line("[$platform] LỖI: ".$e->getMessage());
            }
        }
        $setting->update(['cursors' => $cursors]);
        $run->update(['stats' => $stats, 'status' => $ok ? 'success' : 'failed', 'stage' => 'done', 'finished_at' => now()]);
        if (config('hub.sync.download_images')) MirrorHubImages::dispatch();
    }

    /** id source dịch vụ marketing (hashtag của brand) → id brand */
    private function brandSources(array $sources, $brands): array
    {
        $byKey = [];
        foreach ($brands as $b) {
            foreach (array_keys(self::HASHTAG_SOURCE) as $platform) {
                foreach ((array) $b->hashtags as $tag) {
                    if ($src = self::sourceFor($platform, $tag)) $byKey[self::key($platform, $src['kind'], $src['value'])] = $b->id;
                }
            }
        }
        $out = [];
        foreach ($sources as $s) {
            $k = self::key($s['platform'] ?? '', $s['kind'] ?? '', (string) ($s['value'] ?? ''));
            if (isset($byKey[$k])) $out[(string) $s['id']] = $byKey[$k];
        }

        return $out;
    }
}
