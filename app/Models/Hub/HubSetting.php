<?php

namespace App\Models\Hub;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

/** Content Hub: cấu hình (1 dòng) — project dịch vụ marketing, kênh crawl + số bài, lịch tự động, mốc đồng bộ */
class HubSetting extends Model
{
    use Audited;

    protected $guarded = ['id'];
    protected $casts = ['crawl' => 'array', 'cursors' => 'array'];
    public array $auditExcept = ['cursors'];

    public static function current(): self
    {
        return self::query()->first() ?? self::create(['crawl' => self::defaults(), 'cursors' => []]);
    }

    public static function defaults(): array
    {
        return ['platforms' => collect(HubPost::CRAWL_PLATFORMS)->mapWithKeys(fn ($p) => [$p => ['enabled' => in_array($p, ['tiktok', 'instagram'], true), 'results' => 50]])->all(),
            'auto' => ['enabled' => false, 'interval_days' => 5, 'hour' => 19, 'enabled_at' => null]];
    }

    /** Cấu hình crawl đủ khoá (bổ sung mặc định cho khoá thiếu) */
    public function crawlConfig(): array
    {
        return array_replace_recursive(self::defaults(), (array) ($this->crawl ?? []));
    }

    public function enabledPlatforms(): array
    {
        return array_keys(array_filter($this->crawlConfig()['platforms'], fn ($p) => ! empty($p['enabled'])));
    }
}
