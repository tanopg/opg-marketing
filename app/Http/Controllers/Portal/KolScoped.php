<?php

namespace App\Http\Controllers\Portal;

use App\Models\Kol\KolShop;
use Illuminate\Http\Request;

/** Màn Booking KOL: quyền kol.manage thấy mọi shop; lọc theo ?shop= */
trait KolScoped
{
    protected function pr(): string { return 'admin'; }

    /** Shop đang lọc (?shop=); null = mọi shop */
    protected function shop(Request $r): ?int
    {
        $id = $r->integer('shop') ?: null;

        return $id && KolShop::whereKey($id)->exists() ? $id : null;
    }
}
