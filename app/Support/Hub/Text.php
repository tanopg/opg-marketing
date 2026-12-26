<?php

namespace App\Support\Hub;

use Illuminate\Support\Str;

/** Bỏ dấu dùng chung cho bộ lọc Content Hub: "Thời Trang" → "thoi trang", "Đầm" → "dam" */
final class Text
{
    public static function fold(?string $v): string
    {
        return mb_strtolower(Str::ascii(str_replace(['đ', 'Đ'], 'd', (string) $v)));
    }

    /** Dạng từ khoá: bỏ dấu, bỏ # / @ đầu */
    public static function keyword(?string $v): string
    {
        return self::fold(preg_replace('/^[#@]+/u', '', trim((string) $v)));
    }

    /** Dạng tag: chỉ chữ + số ("túi_xách" → "tuixach") */
    public static function tagKey(?string $v): string
    {
        return preg_replace('/[^a-z0-9]/', '', self::keyword($v));
    }

    /** Hashtag trong chữ: "#NhanHieu #túi" → ["nhanhieu", "túi"] */
    public static function hashtags(?string $text): array
    {
        preg_match_all('/#([\pL\pN_]+)/u', (string) $text, $m);

        return array_values(array_unique(array_map('mb_strtolower', $m[1] ?? [])));
    }

    /** Danh sách nhập tay "a, #b,  c" → ["a","b","c"] (chữ thường, bỏ # @) */
    public static function list(string|array|null $v): array
    {
        $items = is_array($v) ? $v : preg_split('/[,\n]+/u', (string) $v);

        return array_values(array_unique(array_filter(array_map(fn ($x) => mb_strtolower(trim(preg_replace('/^[#@]+/u', '', trim((string) $x)))), $items))));
    }

    public static function compact(int|float $n): string
    {
        return $n >= 1_000_000 ? rtrim(rtrim(number_format($n / 1_000_000, 1, ',', ''), '0'), ',').'M'
            : ($n >= 1_000 ? rtrim(rtrim(number_format($n / 1_000, 1, ',', ''), '0'), ',').'K' : (string) (int) $n);
    }
}
