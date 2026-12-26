<?php

namespace App\Portal\Resources;

use App\Models\{Brand, Company, Connector, Store};
use App\Models\Kol\KolShop;
use App\Portal\Detail\Link;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AdminStores extends Resource
{
    public string $title = 'Gian Hàng';
    public string $singular = 'gian hàng';
    public string $model = Store::class;
    public array $with = ['brand', 'company'];

    public function columns(): array { return [['avatar_url', '', 'image'], ['code', 'Mã'], ['name', 'Tên'], ['brand.name', 'Thương hiệu'], ['company.name', 'Công ty'], ['is_active', 'Hoạt động', 'bool']]; }

    public function fields(?Model $r): array
    {
        return [['name', 'Tên gian hàng', 'text', 'required' => true], ['brand_id', 'Thương hiệu', 'select', 'options' => Brand::orderBy('name')->pluck('name', 'id')->all()],
            ['company_id', 'Thuộc công ty', 'select', 'options' => Company::orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->path()])->all()],
            ['avatar_url', 'Ảnh đại diện', 'image', 'span' => 2], ['description', 'Giới thiệu', 'textarea', 'span' => 2], ['is_active', 'Hoạt động', 'toggle', 'default' => true]];
    }

    public function rules(?Model $r): array
    {
        return ['name' => 'required|string|max:120', 'brand_id' => 'nullable|exists:brands,id', 'company_id' => 'nullable|exists:companies,id', 'avatar_url' => 'nullable|string|max:500', 'description' => 'nullable|string', 'is_active' => 'boolean'];
    }

    public function prepare(array $d, ?Model $r): array { return $r ? $d : $d + ['code' => strtoupper(Str::random(8))]; }

    public function detail(Model $r): array
    {
        return [
            ['title' => 'Thông tin gian hàng', 'cols' => true, 'fields' => [['Mã', $r->code], ['Tên', $r->name], ['Thương hiệu', $r->brand?->name],
                ['Thuộc công ty', $r->company_id ? Link::to(route('portal.crud.show', ['admin', 'companies', $r->company_id]), $r->company?->path()) : null], ['Đang hoạt động', $r->is_active, 'bool'], ['Mô tả', $r->description]]],
            ['title' => 'Shop TikTok (Booking KOL)', 'tab' => 'Shop TikTok & kết nối', 'table' => ['rows' => KolShop::where('store_id', $r->id)->get(), 'columns' => [['shop_name', 'Shop'], ['shop_id', 'Shop ID'], ['live', 'Đang chạy thật', 'bool']],
                'link' => fn ($s) => route('portal.crud.show', ['admin', 'kol-shops', $s->id])]],
            ['title' => 'Kết nối', 'tab' => 'Shop TikTok & kết nối', 'table' => ['rows' => Connector::where('store_id', $r->id)->get(), 'columns' => [['provider', 'Loại'], ['name', 'Tên'], ['status', 'Trạng thái'], ['last_run_at', 'Chạy gần nhất', 'datetime']],
                'link' => fn ($c) => route('admin.connectors.show', $c)]],
            ['title' => 'Sản phẩm mới nhất', 'tab' => 'Sản phẩm', 'table' => ['rows' => $r->products()->latest('id')->limit(15)->get(), 'limit' => 15, 'columns' => [['code', 'Mã'], ['name', 'Tên'], ['price', 'Giá', 'money'], ['is_active', 'Đang bán', 'bool']],
                'link' => fn ($x) => route('portal.crud.show', ['admin', 'products', $x->id])]],
        ];
    }
}
