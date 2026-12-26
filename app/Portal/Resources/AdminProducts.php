<?php

namespace App\Portal\Resources;

use App\Models\{Brand, Product, Store};
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Sản phẩm dùng chung: nối với SP affiliate TikTok (Booking KOL), nguồn ảnh / mô tả cho bài viết Marketing */
class AdminProducts extends Resource
{
    public string $title = 'Sản Phẩm';
    public string $singular = 'sản phẩm';
    public string $model = Product::class;
    public array $with = ['brand', 'store'];

    public function columns(): array
    {
        return [['thumbnail', '', 'image'], ['code', 'Mã'], ['name', 'Tên'], ['brand.name', 'Thương hiệu'], ['store.name', 'Gian hàng'], ['price', 'Giá', 'money'], ['sale_price', 'Giá khuyến mãi', 'money'], ['is_active', 'Đang bán', 'bool']];
    }

    public function fields(?Model $r): array
    {
        return [['code', 'Mã SP', 'text', 'required' => true], ['name', 'Tên', 'text', 'required' => true],
            ['brand_id', 'Thương hiệu', 'select', 'options' => Brand::orderBy('name')->pluck('name', 'id')->all()], ['store_id', 'Gian hàng', 'select', 'options' => Store::orderBy('name')->pluck('name', 'id')->all()],
            ['price', 'Giá', 'number', 'required' => true], ['sale_price', 'Giá khuyến mãi', 'number'],
            ['product_url', 'Link sản phẩm', 'text', 'span' => 2, 'help' => 'Trang bán của SP — chèn vào bài viết / link theo dõi ở Marketing'],
            ['thumbnail', 'Ảnh đại diện', 'image', 'span' => 2], ['description', 'Mô tả', 'textarea', 'span' => 2], ['is_active', 'Đang bán', 'toggle', 'default' => true]];
    }

    public function rules(?Model $r): array
    {
        return ['code' => ['required', 'string', 'max:64', Rule::unique('products', 'code')->ignore($r?->id)], 'name' => 'required|string|max:255', 'brand_id' => 'nullable|exists:brands,id', 'store_id' => 'nullable|exists:stores,id',
            'price' => 'required|integer|min:0', 'sale_price' => 'nullable|integer|min:0|lte:price', 'product_url' => 'nullable|url:http,https|max:500', 'thumbnail' => 'nullable|string|max:500', 'description' => 'nullable|string', 'is_active' => 'boolean'];
    }

    public function filters(): array
    {
        return [['key' => 'q', 'label' => 'Tên / mã', 'type' => 'search', 'columns' => ['name', 'code']],
            ['key' => 'brand_id', 'label' => 'Thương hiệu', 'type' => 'select', 'options' => Brand::orderBy('name')->pluck('name', 'id')->all()],
            ['key' => 'store_id', 'label' => 'Gian hàng', 'type' => 'select', 'options' => Store::orderBy('name')->pluck('name', 'id')->all()]];
    }

    public function detail(Model $r): array
    {
        return array_values(array_filter([
            ['title' => 'Thông tin sản phẩm', 'cols' => true, 'fields' => [['Mã', $r->code], ['Tên', $r->name], ['Thương hiệu', $r->brand?->name], ['Gian hàng', $r->store?->name], ['Giá', $r->price, 'money'], ['Giá khuyến mãi', $r->sale_price, 'money'],
                ['Link sản phẩm', $r->product_url, 'link'], ['Đang bán', $r->is_active, 'bool'], ['Mô tả', $r->description]]],
            \App\Support\Kol\KolLinks::product($r),
        ]));
    }

    public function rowLink(Model $record): ?string { return $record->product_url; }
}
