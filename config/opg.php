<?php

/** Cấu hình riêng của hệ thống Marketing + Booking KOL. Mọi giá trị đổi theo nơi chạy đều lấy từ .env */
return [
    'site' => [
        'name' => env('APP_NAME', 'Marketing & KOL'),
        'short_name' => env('SITE_SHORT_NAME', 'MK'),                  // chữ trong ô logo ở menu (2–3 ký tự)
        'slogan' => env('SITE_SLOGAN', 'Marketing đa kênh và Booking KOL TikTok trên một màn hình.'),
        'company' => env('SITE_COMPANY', ''),                          // dòng bản quyền ở trang đăng nhập
        'logo' => env('SITE_LOGO', '/images/placeholder.svg'),         // ảnh đại diện mặc định của tài khoản
        'favicon' => env('SITE_FAVICON', '/favicon.ico'),
    ],

    // Màu thương hiệu: in ra biến CSS đè @theme của Tailwind (không cần build lại)
    'theme' => ['brand' => env('THEME_BRAND', '#1070B6'), 'cta' => env('THEME_CTA', '#F5B301'), 'ink' => '#18181B', 'gold' => '#B47D0E'],

    // Dịch vụ marketing (đăng bài, lịch, hộp thư, social listening): địa chỉ gốc, token dán ở Hệ thống › Kết Nối
    'marketing_api' => ['url' => env('MARKETING_API_URL', ''), 'spec_path' => storage_path('app/marketing/openapi.json')],

    // Ẩn bớt loại kết nối, vd "meta,tiktok_social"
    'connectors' => ['disabled' => env('CONNECTORS_DISABLED', '')],

    // Giới hạn tốc độ gọi API TikTok Shop (App\Support\Platform\ApiGate): lượt / giây / shop; việc nền chỉ dùng background_share, nhường khi giây trước ≥ busy_share;
    // gặp 429 nghỉ cooldown giây; thao tác của người dùng chờ tối đa interactive_wait_ms rồi vẫn gọi
    'platform_api' => ['rate' => [
        'tiktok' => ['per_second' => (int) env('TIKTOK_RATE_PER_SECOND', 8), 'background_share' => 0.5, 'busy_share' => 0.8, 'cooldown' => 60, 'interactive_wait_ms' => 2000, 'background_wait_ms' => 5000],
        'in_tests' => false,
    ]],
];
