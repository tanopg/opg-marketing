<?php

namespace App\Console\Commands;

use App\Support\Marketing\{MarketingClient, MarketingApiSpec};
use Illuminate\Console\Command;

/** tải đặc tả OpenAPI mới nhất của dịch vụ marketing (công khai, không cần token) cho màn "Marketing · toàn bộ API" — chạy mỗi ngày + khi deploy */
class MarketingSpecRefresh extends Command
{
    protected $signature = 'opg:marketing-spec {--base= : địa chỉ dịch vụ, mặc định theo kết nối hoặc MARKETING_API_URL}';

    protected $description = 'Cập nhật danh sách API dịch vụ marketing (openapi.yaml → JSON)';

    public function handle(): int
    {
        $base = $this->option('base') ?: (MarketingClient::make()?->base() ?? (string) config('opg.marketing_api.url'));
        try {
            $n = MarketingApiSpec::refresh($base);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Đặc tả dịch vụ marketing: {$n} đường dẫn, ".count(MarketingApiSpec::operations()).' thao tác đã mở cho hệ thống.');

        return self::SUCCESS;
    }
}
