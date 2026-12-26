<?php

namespace App\Support\Hub;

use App\Jobs\RunHubCrawl;
use App\Models\Hub\{HubBrand, HubSetting, HubSyncRun};
use App\Models\User;
use App\Support\Marketing\MarketingClient;
use Illuminate\Support\Carbon;

/** Content Hub: bắt đầu 1 lượt crawl + lịch tự động (giờ VN, mỗi N ngày) — port nextAutoRun / start của hub.sync.service.ts */
final class Schedule
{
    public const TZ = 'Asia/Ho_Chi_Minh';

    /** Lượt đang chạy (quá 6 giờ coi như chết) */
    public static function running(): ?HubSyncRun
    {
        return HubSyncRun::where('status', 'running')->where('started_at', '>=', now()->subHours(6))->latest('started_at')->first();
    }

    /** Lý do chưa crawl được (null = được) */
    public static function missing(): ?string
    {
        if (! MarketingClient::make()) return 'Chưa có kết nối dịch vụ marketing (Kết nối › Marketing (social)).';
        if (! HubSetting::current()->listening_project_id) return 'Chưa chọn project listening (Content Hub › Cấu hình).';
        if (! HubBrand::where('is_active', true)->exists()) return 'Chưa có brand nào đang theo dõi.';
        if (! HubSetting::current()->enabledPlatforms()) return 'Chưa bật kênh nào để crawl.';

        return null;
    }

    /** @param array{platforms?:list<string>, brand_id?:?int, since?:?string, sync_only?:bool} $opt */
    public static function start(string $trigger, array $opt = [], ?User $by = null): HubSyncRun
    {
        if ($r = self::running()) throw new \RuntimeException('Đang có lượt crawl chạy (bắt đầu '.$r->started_at->timezone(self::TZ)->format('H:i d/m').').');
        if ($m = self::missing()) throw new \RuntimeException($m);
        $opt['platforms'] = array_values(array_intersect($opt['platforms'] ?? HubSetting::current()->enabledPlatforms(), HubSetting::current()->enabledPlatforms() ?: \App\Models\Hub\HubPost::CRAWL_PLATFORMS));
        $run = HubSyncRun::create(['trigger' => $trigger, 'status' => 'running', 'stage' => 'start', 'options' => $opt, 'stats' => [], 'user_id' => $by?->id, 'started_at' => now()]);
        \App\Support\Audit::log('Content Hub: bắt đầu crawl ('.(HubSyncRun::TRIGGERS[$trigger] ?? $trigger).', '.implode(', ', $opt['platforms']).')', event: 'custom', props: ['run_id' => $run->id] + $opt, causer: $by);
        RunHubCrawl::dispatch($run->id);

        return $run;
    }

    /** Lần tự chạy kế tiếp: `hour` (giờ VN) của ngày lần tự chạy trước + interval_days; mới bật thì giờ `hour` đầu tiên sau lúc bật */
    public static function nextAutoRun(?Carbon $lastAttempt = null): ?Carbon
    {
        $auto = HubSetting::current()->crawlConfig()['auto'];
        if (empty($auto['enabled'])) return null;
        $at = fn (Carbon $day, int $add) => $day->copy()->timezone(self::TZ)->startOfDay()->addDays($add)->setHour((int) $auto['hour']);
        $since = ! empty($auto['enabled_at']) ? Carbon::parse($auto['enabled_at']) : null;
        $lastAttempt ??= HubSyncRun::where('trigger', 'schedule')->latest('started_at')->value('started_at') ? Carbon::parse(HubSyncRun::where('trigger', 'schedule')->latest('started_at')->value('started_at')) : null;
        if ($lastAttempt && (! $since || $lastAttempt->gte($since))) return $at($lastAttempt, max(1, (int) $auto['interval_days']));
        if (! $since) return $at(now(), 0);
        $first = $at($since, 0);

        return $first->gte($since) ? $first : $at($since, 1);
    }

    /** Lệnh lịch (10 phút / lần): tới giờ thì chạy */
    public static function tick(): ?HubSyncRun
    {
        $next = self::nextAutoRun();
        if (! $next || now()->lt($next) || self::running() || self::missing()) return null;

        return self::start('schedule');
    }
}
