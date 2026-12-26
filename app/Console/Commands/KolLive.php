<?php

namespace App\Console\Commands;

use App\Models\Kol\KolShop;
use App\Support\Audit;
use Illuminate\Console\Command;

/** bật / tắt hệ thống là hệ chạy thật Booking KOL của 1 shop (giữ token, làm mới, đồng bộ theo lịch, webhook, thao tác ghi) */
class KolLive extends Command
{
    protected $signature = 'opg:kol-live {shop : id kol_shops} {--off}';

    protected $description = 'Booking KOL: bật / tắt chạy thật cho 1 shop';

    public function handle(): int
    {
        $shop = KolShop::findOrFail((int) $this->argument('shop'));
        $on = ! $this->option('off');
        if ($on && ! $shop->hasCredentials()) {
            $this->error('Shop chưa có khoá / token');

            return self::FAILURE;
        }
        $shop->forceFill(['live' => $on, 'live_at' => $on ? now() : $shop->live_at, 'status' => $on ? 'connected' : $shop->status])->save();
        Audit::log('Booking KOL: '.($on ? 'chuyển shop '.$shop->label().' sang chạy thật' : 'tắt chạy thật cho shop '.$shop->label()), $shop, event: 'settings');
        $this->info($shop->label().': live = '.($on ? 'bật' : 'tắt'));

        return self::SUCCESS;
    }
}
