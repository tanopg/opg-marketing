<?php

namespace App\Support\Kol;

use App\Models\Kol\{KolCreator, KolProduct};
use App\Models\{KolDirectory, Product};

/** Khung "Booking KOL (TikTok)" ở trang chi tiết Danh bạ KOL và Sản phẩm. Trả null khi không có gì để hiện. */
class KolLinks
{
    public static function directory(KolDirectory $k): ?array
    {
        $rows = KolCreator::with('shop.store')->withCount(['deals', 'samples'])->where('kol_directory_id', $k->id)->get();

        return $rows->isEmpty() ? null : ['title' => 'Booking KOL (TikTok)', 'table' => ['rows' => $rows, 'limit' => 20,
            'columns' => [['name', 'KOC', 'text', 'value' => fn ($c) => $c->name().($c->username ? ' (@'.$c->username.')' : '')], ['shop', 'Shop', 'text', 'value' => fn ($c) => $c->shop?->label()],
                ['followers', 'Follower', 'number'], ['gmv30d', 'GMV 30 ngày', 'money'], ['score', 'Điểm', 'number'], ['deals_count', 'Deal', 'number'], ['samples_count', 'Mẫu TikTok', 'number']],
            'link' => fn ($c) => route('admin.kolb.creator', $c)]];
    }

    /** SP affiliate TikTok đã ghép với SP chung */
    public static function product(Product $p): ?array
    {
        $rows = KolProduct::with('shop.store')->withCount('samples')->where('product_id', $p->id)->get();

        return $rows->isEmpty() ? null : ['title' => 'Booking KOL (TikTok) · SP affiliate', 'table' => ['rows' => $rows,
            'columns' => [['name', 'SP TikTok'], ['shop', 'Shop', 'text', 'value' => fn ($x) => $x->shop?->label()], ['price', 'Giá TikTok', 'money'],
                ['default_rate', 'Hoa hồng mặc định', 'text', 'value' => fn ($x) => KolProduct::rate($x->default_rate)], ['samples_count', 'Đơn mẫu KOC', 'number']],
            'link' => fn ($x) => route('admin.kolb.samples', ['product' => $x->id])]];
    }
}
