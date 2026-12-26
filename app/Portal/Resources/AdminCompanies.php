<?php

namespace App\Portal\Resources;

use App\Models\Company;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** Cây công ty mẹ / công ty con. API key và lựa chọn AI đặt ở công ty (nút "Cấu hình công ty") áp xuống mọi công ty con chưa đặt riêng. */
class AdminCompanies extends Resource
{
    public string $title = 'Công Ty';
    public string $singular = 'công ty';
    public string $model = Company::class;
    public string $defaultSort = 'id';

    public function query(): Builder { return Company::query()->with('parent')->withCount(['children', 'stores']); }

    public function columns(): array
    {
        return [['code', 'Mã'], ['name', 'Tên'], ['parent.name', 'Công ty mẹ'], ['tax_code', 'MST'],
            ['children_count', 'Công ty con'], ['stores_count', 'Gian hàng'], ['is_active', 'Hoạt động', 'bool']];
    }

    /** Công ty mẹ: không cho chọn chính nó / con cháu của nó (tránh vòng) */
    private function parents(?Model $r): array
    {
        $deny = $r?->exists ? $r->descendantIds() : [];

        return Company::whereNotIn('id', $deny)->orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->path()])->all();
    }

    public function fields(?Model $r): array
    {
        return [['code', 'Mã', 'text', 'required' => true], ['name', 'Tên ngắn', 'text', 'required' => true],
            ['parent_id', 'Công ty mẹ', 'select', 'options' => $this->parents($r), 'help' => 'Trống = công ty cấp cao nhất. Cấu hình của công ty mẹ áp xuống công ty này nếu công ty này chưa đặt riêng.'],
            ['legal_name', 'Tên pháp lý', 'text', 'span' => 2], ['tax_code', 'Mã số thuế'],
            ['address', 'Địa chỉ', 'text', 'span' => 2], ['is_active', 'Hoạt động', 'toggle', 'default' => true]];
    }

    public function rules(?Model $r): array
    {
        return ['code' => ['required', 'alpha_dash', 'max:32', Rule::unique('companies', 'code')->ignore($r?->id)], 'name' => 'required|string|max:190',
            'parent_id' => ['nullable', 'exists:companies,id', function ($a, $v, $fail) use ($r) { if ($r && ! $r->canHaveParent((int) $v)) $fail('Công ty mẹ không được là chính nó hoặc công ty con của nó.'); }],
            'legal_name' => 'nullable|string|max:255', 'tax_code' => 'nullable|string|max:20', 'address' => 'nullable|string|max:255',
            'is_active' => 'boolean'];
    }

    public function detail(Model $r): array
    {
        $settingsLink = '<a class="text-brand hover:underline" href="'.e(route('admin.company-settings', $r)).'">Mở cấu hình công ty →</a>';
        $set = count(array_filter((array) ($r->settings ?? []), fn ($v) => $v !== null && $v !== ''));

        return [
            ['title' => 'Thông tin công ty', 'cols' => true, 'fields' => [['Mã', $r->code], ['Tên', $r->name], ['Thuộc', $r->parent ? \App\Portal\Detail\Link::to(route('portal.crud.show', ['admin', 'companies', $r->parent_id]), $r->parent->path()) : '— (cấp cao nhất)'],
                ['Tên pháp lý', $r->legal_name], ['Mã số thuế', $r->tax_code], ['Địa chỉ', $r->address],
                ['Cấu hình đặt ở công ty', $set.' mục · '.$settingsLink, 'html'], ['Đang hoạt động', $r->is_active, 'bool']]],
            ['title' => 'Công ty con', 'tab' => 'Công ty con', 'table' => ['rows' => $r->children()->withCount('stores')->orderBy('name')->get(),
                'columns' => [['code', 'Mã'], ['name', 'Tên'], ['tax_code', 'MST'], ['stores_count', 'Gian hàng'], ['is_active', 'Hoạt động', 'bool']],
                'link' => fn ($x) => route('portal.crud.show', ['admin', 'companies', $x->id])]],
            ['title' => 'Gian hàng (cả công ty con)', 'tab' => 'Gian hàng', 'table' => ['rows' => \App\Models\Store::with('company')->whereIn('company_id', $r->descendantIds())->orderBy('name')->get(),
                'columns' => [['code', 'Mã'], ['name', 'Tên'], ['company.name', 'Công ty'], ['is_active', 'Hoạt động', 'bool']],
                'link' => fn ($x) => route('portal.crud.show', ['admin', 'stores', $x->id])]],
        ];
    }
}
