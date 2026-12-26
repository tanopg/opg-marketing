<?php

namespace App\Portal\Resources;

use App\Models\Brand;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class AdminBrands extends Resource
{
    public string $title = 'Thương Hiệu';
    public string $singular = 'thương hiệu';
    public string $model = Brand::class;

    public function columns(): array { return [['logo_url', '', 'image'], ['name', 'Tên'], ['slug', 'Đường dẫn'], ['is_active', 'Hoạt động', 'bool']]; }

    public function fields(?Model $r): array
    {
        return [['name', 'Tên thương hiệu', 'text', 'required' => true], ['slug', 'Đường dẫn', 'text', 'required' => true, 'help' => 'Chữ thường, không dấu, nối bằng gạch ngang'],
            ['logo_url', 'Logo', 'image', 'span' => 2], ['is_active', 'Hoạt động', 'toggle', 'default' => true]];
    }

    public function rules(?Model $r): array
    {
        return ['name' => 'required|string|max:120', 'slug' => ['required', 'alpha_dash:ascii', 'max:140', Rule::unique('brands', 'slug')->ignore($r?->id)], 'logo_url' => 'nullable|string|max:500', 'is_active' => 'boolean'];
    }
}
