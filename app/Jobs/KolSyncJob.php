<?php

namespace App\Jobs;

use App\Models\Kol\KolShop;
use App\Support\Kol\{KolApi, KolApiException, KolSync};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\Cache;

/**
 * Booking KOL : 1 việc đồng bộ (KolSync::TASKS) cho 1 shop trên queue. Không chạy chồng (unique shop + việc); chỉ shop `live`,
 * trừ khi $shadow (đọc thử trước lúc chuyển hẳn — không bao giờ làm mới token / ghi). Lỗi ghi `sync_error` (cùng lỗi tối đa 1 lần / giờ).
 * $hints (webhook tin mới): [conversation_id => sender_im_id].
 */
class KolSyncJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;
    public int $uniqueFor = 3600;

    public function __construct(public int $shopId, public string $task, public bool $shadow = false, public array $hints = []) {}

    public function uniqueId(): string
    {
        return $this->shopId.':'.$this->task.($this->hints ? ':'.md5(json_encode($this->hints)) : '');
    }

    public function handle(): void
    {
        $shop = KolShop::find($this->shopId);
        if (! $shop || (! $shop->live && ! $this->shadow) || ! $shop->hasCredentials()) return;
        if ($this->shadow && $this->task === 'tokens') return;
        try {
            $result = $this->hints ? ['fresh' => KolSync::messages($shop, $this->hints)] : KolSync::run($shop, $this->task);
            Cache::put('kol:last:'.$shop->id.':'.$this->task, ['at' => now()->toDateTimeString(), 'ok' => true, 'result' => $result], now()->addDays(8));
        } catch (\Throwable $e) {
            $msg = $e instanceof KolApiException ? $e->getMessage() : class_basename($e).': '.mb_substr($e->getMessage(), 0, 300);
            Cache::put('kol:last:'.$shop->id.':'.$this->task, ['at' => now()->toDateTimeString(), 'ok' => false, 'error' => $msg], now()->addDays(8));
            if (Cache::add('kol:err:'.$shop->id.':'.$this->task.':'.md5($msg), 1, 3600)) KolApi::event($shop, 'sync_error', ['job' => $this->task, 'message' => $msg]);
            if (! $e instanceof KolApiException && ! $e instanceof \RuntimeException) report($e);
        }
    }
}
