<?php

namespace App\Connectors;

use App\Connectors\Drivers\{Driver, MarketingDriver, MetaDriver, TikTokSocialDriver};
use App\Models\Connector;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/** Registry + chạy đồng bộ cho module Kết nối */
class Connectors
{
    private const DRIVERS = [
        'marketing' => MarketingDriver::class,             // dịch vụ marketing: đăng bài, lịch, hộp thư, Content Hub
        'meta' => MetaDriver::class,                   // Facebook Page / Instagram (Graph API) cho Marketing › Báo cáo
        'tiktok_social' => TikTokSocialDriver::class,  // kênh TikTok (Accounts API) cho Marketing › Báo cáo
    ];

    /** @return array<string, Driver> */
    public static function drivers(): array
    {
        return array_map(fn ($cls) => app($cls), self::DRIVERS);
    }

    public static function driver(string $key): Driver
    {
        if (! isset(self::DRIVERS[$key])) throw new InvalidArgumentException('Loại kết nối không hỗ trợ: '.$key);

        return app(self::DRIVERS[$key]);
    }

    /** Loại kết nối được dùng (tắt bớt bằng config opg.connectors.disabled) */
    public static function enabled(): array
    {
        return array_diff_key(self::drivers(), array_flip(array_filter(explode(',', (string) config('opg.connectors.disabled', '')))));
    }

    public static function labels(): array
    {
        return array_map(fn (Driver $d) => $d->label(), self::drivers());
    }

    /** Chạy 1 luồng của 1 kết nối: khoá chống chạy chồng, ghi kết quả + nhật ký, lỗi thì đánh dấu kết nối lỗi */
    public static function run(Connector $c, string $stream): array
    {
        if (! array_key_exists($stream, $c->driver()->streams())) return ['skipped' => 'Kết nối không có luồng '.$stream];
        $res = Cache::lock('connector:'.$c->id.':'.$stream, 900)->get(function () use ($c, $stream) {
            try {
                // nhật ký hoạt động: bản thô / tồn / chat không ghi từng dòng (chạy mỗi 2–15 phút), chỉ 1 dòng tóm tắt khi có thay đổi;
                // model nghiệp vụ (đơn, vận đơn, trả hàng, liên kết SP, bảng giá…, activitylog.sync_models) ghi thay đổi thật vào log 'sync'
                $stats = \App\Support\Audit::sync(fn () => $c->driver()->sync($c, $stream));
                $c->forceFill(['last_run_at' => now(), 'last_error' => null, 'status' => $c->status === 'error' ? 'active' : $c->status,
                    'last_result' => array_merge($c->last_result ?? [], [$stream => $stats + ['at' => now()->toIso8601String()]])])->save();
                if (collect($stats)->only(['created', 'updated', 'changed', 'pushed', 'bound', 'orders', 'refreshed'])->filter(fn ($v) => is_numeric($v) && $v > 0)->isNotEmpty()) {
                    \App\Support\Audit::log('Đồng bộ '.$stream.': '.self::summary($stats), $c, event: 'system', logName: 'sync', props: ['stream' => $stream, 'stats' => collect($stats)->filter(fn ($v) => is_scalar($v))->all()]);
                }
                if (! ($stream === 'events' && ! array_filter($stats, fn ($v) => is_numeric($v) && $v > 0))) $c->log($stream, self::summary($stats), 'info', $stats);

                return $stats;
            } catch (\Throwable $e) {
                $msg = mb_substr($e->getMessage(), 0, 500);
                $c->forceFill(['last_run_at' => now(), 'last_error' => $msg, 'status' => 'error'])->save();
                $c->log($stream, $msg, 'error');
                report($e);

                return ['error' => $msg];
            }
        });

        return is_array($res) ? $res : ['skipped' => 'Đang chạy']; // Cache::lock()->get() trả false khi luồng đang chạy ở tiến trình khác
    }

    /** Chạy 1 luồng cho mọi kết nối đang bật có luồng đó */
    public static function runAll(string $stream, ?int $connectorId = null, array $providers = []): array
    {
        $out = [];
        $q = Connector::where('status', '!=', 'paused')->when($connectorId, fn ($w) => $w->whereKey($connectorId))->when($providers, fn ($w) => $w->whereIn('provider', $providers));
        foreach ($q->get() as $c) {
            if (! array_key_exists($stream, $c->driver()->streams())) continue;
            if ($stream === 'chat' && ! $c->flag('chat')) continue; // chat tắt: không chạy, không ghi nhật ký mỗi 2 phút
            $out[$c->id.' '.$c->name] = self::run($c, $stream);
        }

        return $out;
    }

    public static function summary(array $stats): string
    {
        $labels = ['erp' => 'ERP', 'remote' => 'trên sàn', 'matched' => 'khớp', 'bound' => 'liên kết mới', 'created' => 'tạo mới', 'updated' => 'cập nhật', 'changed' => 'đổi tồn',
            'pushed' => 'đẩy tồn', 'orders' => 'đơn', 'lines' => 'dòng', 'skipped' => 'bỏ qua', 'refreshed' => 'cập nhật đơn', 'conversations' => 'hội thoại', 'messages' => 'tin nhắn',
            'partners' => 'khách', 'warehouses' => 'kho ERP', 'reviews' => 'đánh giá', 'kols' => 'KOL', 'accounts' => 'tài khoản KOL mới', 'samples' => 'đơn mẫu',
            'pickings' => 'phiếu', 'done' => 'xử lý xong', 'queued' => 'xếp hàng', 'kept' => 'có sẵn', 'products' => 'SP', 'customers' => 'khách', 'pages' => 'page', 'accounts' => 'kênh', 'days' => 'ngày số liệu', 'posts' => 'bài', 'stored' => 'lưu chi tiết', 'missing' => 'ERP không có', 'errors' => 'lỗi'];
        $parts = [];
        foreach ($stats as $k => $v) if (is_scalar($v) && isset($labels[$k])) $parts[] = $labels[$k].' '.$v;

        return $parts ? implode(', ', $parts) : 'Xong';
    }
}
