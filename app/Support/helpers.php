<?php

if (! function_exists('vnd')) {
    function vnd(int|float|null $amount): string
    {
        return number_format((int) $amount, 0, ',', '.').' đ';
    }
}

if (! function_exists('route_path')) {
    /** Đường dẫn của link trong site, bỏ thư mục con khi cài ở https://domain/thu-muc (APP_URL có đường dẫn): ".../v2/admin/x?a=1" → "/admin/x" */
    function route_path(?string $url): string
    {
        $path = '/'.trim((string) parse_url((string) $url, PHP_URL_PATH), '/');
        $base = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');

        return $base !== '' && ($path === $base || str_starts_with($path, $base.'/')) ? '/'.ltrim(substr($path, strlen($base)), '/') : $path;
    }
}
