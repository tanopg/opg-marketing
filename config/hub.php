<?php

/**
 * Content Hub: lọc bài + hashtag + lịch crawl dịch vụ marketing.
 * Từ khoá chung (ngoài từ khoá từng brand) và tác giả tin cậy / chặn đặt bằng .env; brand đặt trong admin.
 */
$list = fn (?string $v) => array_values(array_filter(array_map(fn ($x) => trim(preg_replace('/^[#@]+/', '', trim($x))), explode(',', (string) $v))));

return [
    'per_page' => 25,
    'filter' => [
        'enabled' => (bool) env('HUB_FILTER_ENABLED', true),
        // từ khoá chung cho mọi brand (phẩy); trống = chỉ lọc theo từ khoá / hashtag khai ở từng brand
        'keywords' => $list(env('HUB_KEYWORDS')),
        'trusted_authors' => $list(env('HUB_TRUSTED_AUTHORS')),
        'blocked_authors' => $list(env('HUB_BLOCKED_AUTHORS')),
        'trusted_platforms' => $list(env('HUB_TRUSTED_PLATFORMS')),
    ],
    'tag_filter' => [
        'enabled' => (bool) env('HUB_TAG_FILTER_ENABLED', true),
        'prefixes' => ['ao'],
        'contains' => array_merge([
            'thoitrang', 'fashion', 'ootd', 'outfit', 'phoido', 'mixdo', 'mixmatch', 'mixandmatch', 'style', 'lookbook', 'streetwear', 'menswear', 'womenswear',
            'localbrand', 'brandviet', 'thuonghieuviet', 'quanao', 'aoquan', 'dodep', 'docongso', 'dongphuc', 'macdep', 'macgi', 'macdi', 'clothes', 'clothing',
            'vintage', 'minimal', 'casual', 'elegant', 'chic', 'aesthetic', 'collection', 'bosuutap', 'newarrival', 'hangmoi', 'muasam', 'shopping', 'haul',
            'unbox', 'tryon', 'outfitcheck', 'getreadywithme', 'grwm',
            'aothun', 'aokhoac', 'aosomi', 'somi', 'aopolo', 'aolen', 'aonu', 'aonam', 'aodai', 'aocuoi', 'croptop', 'hoodie', 'sweater', 'cardigan', 'blazer',
            'jacket', 'tshirt', 'shirt', 'blouse', 'denim', 'jean', 'kaki', 'chanvay', 'vaydep', 'vayxinh', 'vaynu', 'vaybody', 'vaymaxi', 'vaycongso', 'vayhoa',
            'vaydutiec', 'dress', 'skirt', 'damdep', 'damxinh', 'damdutiec', 'dambody', 'dammaxi', 'damcongso', 'jumpsuit', 'yem', 'quanjean', 'quanau', 'quanong',
            'quanshort', 'quantay', 'quankaki', 'quanculottes', 'pants', 'trousers',
            'tuixach', 'tuideo', 'tuitote', 'tuida', 'tuinu', 'tuixinh', 'tuidep', 'balo', 'vida', 'videp', 'bag', 'handbag', 'tote', 'wallet', 'clutch', 'backpack',
            'purse', 'giaynu', 'giaydep', 'giaythethao', 'giaycaogot', 'caogot', 'sandal', 'sneaker', 'boots', 'heels', 'shoes', 'phukien', 'accessor', 'trangsuc',
            'jewel', 'daychuyen', 'bongtai', 'vongtay', 'kinhmat', 'thatlung', 'khanchoang', 'scarf', 'belt', 'sunglasses',
        ], $list(env('HUB_TAG_ALLOW'))),
        'blocked' => array_merge([
            'fyp', 'foryou', 'foryoupage', 'fy', 'xuhuong', 'xuhuongtiktok', 'trending', 'trend', 'viral', 'hottrend', 'tiktok', 'tiktokvietnam', 'tiktokviral',
            'capcut', 'reels', 'reel', 'explore', 'explorepage', 'instagood', 'love', 'funny', 'haihuoc', 'meme', 'learnontiktok', 'trendingvideo', 'viralvideo',
            'lifestyle', 'aothuat', 'aotuong', 'aomong', 'aoanh', 'aocho', 'aoca', 'aoho', 'aolang',
        ], $list(env('HUB_TAG_BLOCK'))),
    ],
    'sync' => [
        'lookback_days' => (int) env('HUB_CRAWL_LOOKBACK_DAYS', 7),
        'max_lookback_days' => (int) env('HUB_CRAWL_MAX_LOOKBACK_DAYS', 30),
        'collect_timeout_minutes' => (int) env('HUB_COLLECT_TIMEOUT', 30),
        'poll_seconds' => 20,
        'download_images' => (bool) env('HUB_DOWNLOAD_IMAGES', true),
    ],
];
