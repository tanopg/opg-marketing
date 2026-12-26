<?php

/** Dịch vụ ngoài. Key đặt ở màn Công ty › Cấu hình (mã hoá) được ưu tiên hơn key trong .env */
return [
    // Soạn nháp tin nhắn KOC. price: USD / 1 triệu token (lấy ở trang giá của hãng) để ước tính chi phí; để trống = không ước tính
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'price' => ['input' => env('OPENAI_PRICE_INPUT'), 'output' => env('OPENAI_PRICE_OUTPUT')],
    ],
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'price' => ['input' => env('ANTHROPIC_PRICE_INPUT'), 'output' => env('ANTHROPIC_PRICE_OUTPUT'), 'cache_read' => env('ANTHROPIC_PRICE_CACHE_READ'), 'cache_write' => env('ANTHROPIC_PRICE_CACHE_WRITE')],
    ],
    // Cho phép kết nối gọi tới IP nội bộ (chỉ bật khi dịch vụ chạy trong mạng riêng)
    'erp' => ['allow_private_hosts' => (bool) env('ALLOW_PRIVATE_HOSTS', false)],
];
