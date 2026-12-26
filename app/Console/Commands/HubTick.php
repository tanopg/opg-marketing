<?php

namespace App\Console\Commands;

use App\Support\Hub\Schedule;
use Illuminate\Console\Command;

/** Content Hub: lịch crawl tự động (10 phút / lần) — tới giờ (Content Hub › Cấu hình › Lịch tự động) thì chạy 1 lượt crawl dịch vụ marketing */
class HubTick extends Command
{
    protected $signature = 'opg:hub-tick';

    protected $description = 'Content Hub: chạy crawl social listening khi tới lịch';

    public function handle(): int
    {
        try {
            $run = Schedule::tick();
            $this->line($run ? 'Bắt đầu lượt crawl #'.$run->id : 'Chưa tới lịch');
        } catch (\Throwable $e) {
            $this->warn($e->getMessage());
        }

        return self::SUCCESS;
    }
}
