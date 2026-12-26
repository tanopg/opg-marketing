<?php

namespace App\Support;

/**
 * logo thật của các kênh / sàn / hãng vận chuyển (public/img/brands, nguồn + giấy phép ở NOTICE.md cạnh đó).
 * SVG ô màu thương hiệu + logo trắng lấy từ Simple Icons (CC0); Lazada, Tiki, GHN, J&T, SPX là favicon của chính hãng.
 * Khoá lạ → null (chỗ hiển thị giữ nguyên chữ / màu cũ).
 */
final class BrandIcon
{
    /** khoá kênh (đơn, hội thoại, sàn, kết nối, marketing, Content Hub…) → file */
    private const FILES = [
        'facebook' => 'facebook.svg', 'facebook_page' => 'facebook.svg', 'fb' => 'facebook.svg',
        'instagram' => 'instagram.svg', 'ig' => 'instagram.svg',
        'messenger' => 'messenger.svg', 'threads' => 'threads.svg', 'x' => 'x.svg', 'twitter' => 'x.svg', 'pinterest' => 'pinterest.svg',
        'tiktok' => 'tiktok.svg', 'tiktok_shop' => 'tiktok.svg', 'tiktokshop' => 'tiktok.svg', 'tiktok_business' => 'tiktok.svg', 'tiktok_social' => 'tiktok.svg',
        'youtube' => 'youtube.svg', 'zalo' => 'zalo.svg', 'zalo_oa' => 'zalo.svg',
        'google' => 'google.svg', 'google_business' => 'google.svg', 'google_play' => 'googleplay.svg', 'app_store' => 'appstore.svg',
        'shopee' => 'shopee.svg', 'lazada' => 'lazada.png', 'tiki' => 'tiki.png',
        'ghn' => 'ghn.png', 'jnt' => 'jnt.png', 'spx' => 'spx.png', 'aftership' => 'aftership.svg',
    ];

    public static function url(?string $key): ?string
    {
        $f = self::FILES[strtolower(trim((string) $key))] ?? null;

        return $f ? asset('img/brands/'.$f) : null;
    }

    /** <img> vuông bo góc (kích thước px, inline style nên không cần build CSS); khoá lạ → '' */
    public static function img(?string $key, int $px = 16, string $title = ''): string
    {
        $u = self::url($key);

        return $u ? '<img src="'.e($u).'" alt="'.e($title).'"'.($title !== '' ? ' title="'.e($title).'"' : '').' width="'.$px.'" height="'.$px.'" loading="lazy" class="inline-block shrink-0" style="vertical-align:-0.2em;width:'.$px.'px;height:'.$px.'px;border-radius:'.max(2, (int) round($px * .22)).'px">' : '';
    }
}
