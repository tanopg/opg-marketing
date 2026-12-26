<?php

namespace App\Console\Commands;

use App\Jobs\KolSyncJob;
use App\Models\Kol\KolShop;
use App\Support\Kol\KolSync;
use Illuminate\Console\Command;

/**
 * Booking KOL : xếp việc đồng bộ cho các shop hệ thống đang chạy thật (scheduler gọi theo nhịp hệ cũ). --shop để chọn 1 shop,
 * --now chạy ngay trong lệnh (in kết quả), --shadow cho phép shop chưa live (chỉ đọc thử, không làm mới token).
 */
class KolSyncCommand extends Command
{
    protected $signature = 'opg:kol-sync {task : '.'messages|samples|samples_terminal|products|promotion|orders|ads|outreach|tokens} {--shop=} {--now} {--shadow}';

    protected $description = 'Booking KOL: đồng bộ TikTok Shop Affiliate / Ads';

    public function handle(): int
    {
        $task = (string) $this->argument('task');
        if (! isset(KolSync::TASKS[$task])) {
            $this->error('Việc không hợp lệ: '.implode(', ', array_keys(KolSync::TASKS)));

            return self::FAILURE;
        }
        $shops = KolShop::query()->when($this->option('shop'), fn ($q, $id) => $q->whereKey($id))->when(! $this->option('shadow'), fn ($q) => $q->where('live', true))->get()
            ->filter(fn ($s) => $s->hasCredentials());
        foreach ($shops as $shop) {
            $job = new KolSyncJob($shop->id, $task, (bool) $this->option('shadow'));
            if ($this->option('now')) {
                $job->handle();
                $this->line($shop->label().': '.json_encode(cache('kol:last:'.$shop->id.':'.$task), JSON_UNESCAPED_UNICODE));
            } else {
                dispatch($job);
            }
        }

        return self::SUCCESS;
    }
}
