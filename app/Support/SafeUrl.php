<?php

namespace App\Support;

use RuntimeException;

/**
 * Chặn URL do người dùng nhập trỏ vào mạng nội bộ (SSRF, S0): IP riêng / loopback / link-local / dành riêng bị từ chối.
 * Tên miền không phân giải được thì để HTTP tự lỗi. Máy dev nối ERP nội bộ: bật `integrations.erp.allow_private_hosts`.
 */
class SafeUrl
{
    public static function isPublic(string $url): bool
    {
        if (config('integrations.erp.allow_private_hosts')) return true;
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) return false;
        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        }

        return true;
    }

    public static function assertPublic(string $url): void
    {
        if (! self::isPublic($url)) throw new RuntimeException('URL trỏ vào mạng nội bộ / không hợp lệ, không gọi: '.(parse_url($url, PHP_URL_HOST) ?: $url));
    }
}
