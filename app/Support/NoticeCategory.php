<?php

namespace App\Support;

/**
 * Loại thông báo chuông: lưu ở data.category của bảng notifications để trang Thông báo lọc theo loại.
 * Nơi gửi có thể truyền loại; không truyền thì suy từ đường dẫn của thông báo (đoạn sau /admin/[m/]).
 */
class NoticeCategory
{
    public const LABELS = ['kol' => 'Booking KOL', 'marketing' => 'Marketing', 'account' => 'Tài khoản', 'other' => 'Khác'];
    public const ICONS = ['kol' => 'users', 'marketing' => 'chart', 'account' => 'shield', 'other' => 'bell'];
    public const COLORS = ['kol' => 'purple', 'marketing' => 'blue', 'account' => 'gray', 'other' => 'gray'];

    private const BY_SEGMENT = ['kol' => ['kol-tiktok', 'kol-directory', 'kol-shops'], 'marketing' => ['marketing', 'media'], 'account' => ['login', 'password', 'users']];

    public static function of(?string $url, ?string $given = null): string
    {
        if ($given && isset(self::LABELS[$given])) return $given;
        $parts = array_values(array_filter(explode('/', route_path($url))));
        if (($parts[0] ?? '') === 'admin') array_shift($parts);
        if (($parts[0] ?? '') === 'm') array_shift($parts);
        foreach (self::BY_SEGMENT as $cat => $segs) if (in_array($parts[0] ?? '', $segs, true)) return $cat;

        return 'other';
    }
}
