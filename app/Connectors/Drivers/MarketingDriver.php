<?php

namespace App\Connectors\Drivers;

use App\Models\Connector;
use App\Support\Marketing\MarketingClient;

/** kết nối dịch vụ marketing cấp công ty mẹ — chỉ admin sàn tạo; dùng ở Admin › Marketing */
class MarketingDriver extends Driver
{
    public function key(): string { return 'marketing'; }

    public function label(): string { return 'Marketing (social)'; }

    public function description(): string { return 'Kế hoạch nội dung, đăng bài đa kênh, hộp thư, creator, link theo dõi, social listening.'; }

    public function group(): string { return 'marketing'; }

    public function credentialFields(): array
    {
        return [
            ['key' => 'base_url', 'label' => 'Địa chỉ dịch vụ', 'help' => 'Để trống = MARKETING_API_URL trong .env'],
            ['key' => 'token', 'label' => 'Token API của tổ chức', 'secret' => true, 'required' => true,
                'help' => 'Token API của tổ chức. Token chỉ có quyền social listening vẫn dùng được cho Content Hub.'],
            // token listening thường bị giới hạn theo project → các màn Marketing cần token riêng có quyền marketing (đọc / ghi / đăng)
            ['key' => 'marketing_token', 'label' => 'Token marketing (tuỳ chọn)', 'secret' => true,
                'help' => 'Token của tổ chức có quyền marketing, KHÔNG giới hạn theo project listening. Dùng cho trang Marketing (kế hoạch, hộp thư, kênh, chiến dịch, link). Trống = dùng token ở trên.'],
        ];
    }

    public function test(Connector $c): string
    {
        $me = (new MarketingClient($c))->get('me')['data'] ?? [];
        $acc = $me['account'] ?? [];

        return 'Đã kết nối dịch vụ marketing — tổ chức: '.($acc['name'] ?? $acc['namespace'] ?? 'tài khoản #'.($acc['id'] ?? '?')).'.';
    }

    public function sync(Connector $c, string $stream): array { return ['skipped' => 'Không có luồng đồng bộ — xem ở Admin › Marketing']; }

    public function color(): string { return 'p-tag-purple'; }
}
