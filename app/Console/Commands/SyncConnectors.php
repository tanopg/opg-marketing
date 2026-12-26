<?php

namespace App\Console\Commands;

use App\Connectors\Connectors;
use App\Models\ConnectorLog;
use Illuminate\Console\Command;

/** Chạy 1 luồng đồng bộ cho mọi kết nối đang chạy */
class SyncConnectors extends Command
{
    protected $signature = 'opg:connectors-sync {stream : social | prune} {--connector= : chỉ 1 kết nối} {--provider= : meta,tiktok_social}';

    protected $description = 'Kéo số Facebook / Instagram / TikTok từ các kết nối (social); xoá nhật ký kết nối cũ (prune)';

    public function handle(): int
    {
        $stream = (string) $this->argument('stream');
        if ($stream === 'prune') {
            $this->info('Xoá '.ConnectorLog::where('created_at', '<', now()->subDays(30))->delete().' dòng nhật ký kết nối > 30 ngày');

            return self::SUCCESS;
        }
        $providers = array_filter(explode(',', (string) $this->option('provider')));
        foreach (Connectors::runAll($stream, $this->option('connector') ? (int) $this->option('connector') : null, $providers) as $name => $r) {
            $this->line($name.': '.(isset($r['error']) ? 'lỗi '.$r['error'] : Connectors::summary($r)));
        }

        return self::SUCCESS;
    }
}
