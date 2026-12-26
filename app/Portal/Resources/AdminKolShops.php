<?php

namespace App\Portal\Resources;

use App\Models\{Company, Store};
use App\Models\Kol\KolShop;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Khai báo shop TikTok cho Booking KOL. App key / token nạp bằng `php artisan opg:kol-secrets-import`, bật chạy thật bằng `opg:kol-live` (README) */
class AdminKolShops extends Resource
{
    public string $title = 'Khai Báo Shop TikTok';
    public string $singular = 'shop TikTok';
    public string $model = KolShop::class;
    public bool $canDelete = false;
    public array $with = ['store', 'company'];

    public function columns(): array
    {
        return [['shop_name', 'Shop'], ['shop_id', 'Shop ID TikTok'], ['brand_name', 'Nhãn hiệu'], ['store.name', 'Gian hàng'], ['company.name', 'Công ty'], ['live', 'Đang chạy thật', 'bool']];
    }

    public function fields(?Model $r): array
    {
        return [['shop_name', 'Tên shop', 'text', 'required' => true], ['shop_id', 'Shop ID TikTok', 'text', 'required' => true, 'help' => 'Dãy số ID shop trên TikTok Shop'], ['brand_name', 'Nhãn hiệu'],
            ['store_id', 'Gian hàng', 'select', 'options' => Store::orderBy('name')->pluck('name', 'id')->all()],
            ['company_id', 'Công ty', 'select', 'options' => Company::orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->path()])->all(), 'help' => 'Dùng API key AI của công ty này để soạn nháp tin nhắn']];
    }

    public function rules(?Model $r): array
    {
        return ['shop_name' => 'required|string|max:190', 'shop_id' => ['required', 'string', 'max:64', Rule::unique('kol_shops', 'shop_id')->ignore($r?->id)], 'brand_name' => 'nullable|string|max:190',
            'store_id' => 'nullable|exists:stores,id', 'company_id' => 'nullable|exists:companies,id'];
    }

    public function rowLink(Model $record): ?string { return route('admin.kolb.shops', ['shop' => $record->id]); }
}
