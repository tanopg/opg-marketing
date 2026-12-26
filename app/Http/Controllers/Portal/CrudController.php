<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Portal\Registry;
use Illuminate\Http\Request;

class CrudController extends Controller
{
    public function index(Request $request, string $portal, string $resource)
    {
        $res = Registry::make($portal, $resource);
        $q = $res->applyFilters($res->query()->with($res->with), $request);
        $dir = $request->query('dir', $res->defaultDir) === 'asc' ? 'asc' : 'desc';
        $rows = $res->applySort($q, $request->query('sort'), $dir)->paginate(\App\Support\PerPage::get())->withQueryString();
        // mọi cột (kể cả cột "thêm" đang ẩn) đều render ở server → nạp sẵn quan hệ của cột dạng quan_hệ.cột (vd brand.name
        // tự sinh từ brand_id) một lần cho cả trang, hết N+1 mỗi dòng. Cột có value() tự tính thì bỏ qua; quan hệ không hợp lệ thì bỏ qua.
        $model = new ($res->model);
        collect($res->allColumns())->reject(fn ($c) => isset($c['value']) || ! str_contains($c[0], '.'))
            ->map(fn ($c) => implode('.', array_slice(explode('.', $c[0]), 0, -1)))->unique()
            ->filter(fn ($path) => method_exists($model, explode('.', $path)[0]))
            ->each(fn ($path) => rescue(fn () => $rows->getCollection()->loadMissing($path), null, false));
        $res->preloadPage($rows->getCollection());
        return view('portal.crud.index', compact('res', 'rows', 'portal'));
    }

    /** Giá trị + số dòng của 1 cột cho popover lọc (đếm theo các bộ lọc khác, bỏ bộ lọc của chính cột này) */
    public function facet(Request $request, string $portal, string $resource)
    {
        $res = Registry::make($portal, $resource);
        $col = collect($res->allColumns())->first(fn ($c) => $res::colParam($c[0]) === $request->query('col'));
        abort_unless($col && $res->isFilterable($col), 404);
        $request->attributes->set('cf_except', $request->query('col'));
        $q = $res->applyFilters($res->query(), $request);

        return response()->json($res->facet($q, $col, $request));
    }

    /** Popover lọc cột cho màn danh sách viết riêng (ListTable); admin kiểm quyền theo màn gốc */
    public function tableFacet(Request $request, string $table)
    {
        $portal = $request->segment(1);
        if ($portal === 'admin') {
            $perm = $table === 'ca-batches' ? 'marketing.manage' : (str_starts_with($table, 'kol-') ? 'kol.manage' : null);
            abort_if(! $perm || ! $request->user()->can($perm), 403);
        }
        $t = \App\Portal\ListTable::make($portal, $table);
        $col = collect($t->columns())->first(fn ($c) => $t::colParam($c[0]) === $request->query('col'));
        abort_unless($col && $t->isFilterable($col), 404);
        $request->attributes->set('cf_except', $request->query('col'));
        $q = $t->query();
        $t->applyColumnFilters($q, $request, $request->query('col'));
        $t->applySearch($q, $request);
        if ($extra = $request->attributes->get('table_filters')) $extra($q);

        return response()->json($t->facet($q, $col, $request));
    }

    /** Trang chi tiết dùng chung: mọi cột + phần màn khai thêm */
    public function show(string $portal, string $resource, int $id)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canView, 403);
        $record = $res->query()->with($res->with)->findOrFail($id);

        return view('portal.crud.show', ['res' => $res, 'record' => $record, 'portal' => $portal, 'info' => $res->detailInfo($record), 'sections' => $res->detail($record)]);
    }

    /** Xuất CSV theo bộ lọc đang chọn (đúng phạm vi dữ liệu của cổng), tối đa 50.000 dòng */
    public function export(Request $request, string $portal, string $resource)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canExport, 403);
        $q = $res->applyFilters($res->query()->with($res->with), $request);
        if ($ids = array_filter((array) $request->query('ids'), fn ($v) => ctype_digit((string) $v))) $q->whereKey($ids); // xuất các dòng đã chọn
        $res->applySort($q, $request->query('sort'), $request->query('dir', $res->defaultDir) === 'asc' ? 'asc' : 'desc');
        $want = array_filter((array) $request->query('cols')); // cột đang hiện trên bảng (nút "Cột"), giữ thứ tự
        $cols = collect($want ? collect($want)->map(fn ($k) => collect($res->allColumns())->first(fn ($c) => $c[0] === $k))->filter()->all() : $res->columns())
            ->reject(fn ($c) => ($c[2] ?? '') === 'image')->values();
        $file = $resource.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($q, $cols, $res) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, $cols->map(fn ($c) => $c[1])->all());
            $n = 0;
            foreach ($q->lazy(500) as $row) {
                if (++$n > 50000) break;
                fputcsv($out, $cols->map(function ($c) use ($res, $row) {
                    $v = $res->display($row, $c);
                    $type = $c[2] ?? 'text';
                    if ($type === 'bool') return $v ? ($c['yes'] ?? 'Có') : ($c['no'] ?? 'Không');
                    if ($type === 'tag') return is_array($v) ? ($v[0] ?? '') : (string) $v;
                    if (isset($c['map']) && is_scalar($v)) return $c['map'][$v] ?? $v;
                    if ($v instanceof \DateTimeInterface) return $v->format('Y-m-d H:i:s');

                    return is_scalar($v) || $v === null ? $v : json_encode($v, JSON_UNESCAPED_UNICODE);
                })->all());
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(string $portal, string $resource)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canCreate, 403);

        return view('portal.crud.form', ['res' => $res, 'record' => null, 'portal' => $portal]);
    }

    public function store(Request $request, string $portal, string $resource)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canCreate, 403);
        $data = $res->prepare($this->uploads($request, $res, null, $request->validate($res->rules(null))), null);
        $record = new ($res->model);
        $record->fill($data)->forceFill(array_intersect_key($data, array_flip($res->forceFill)))->save();
        $res->afterSave($record, $data, true);

        return redirect()->route('portal.crud.index', [$portal, $resource])->with('status', 'Đã tạo '.$res->singular.'.');
    }

    public function edit(string $portal, string $resource, int $id)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canEdit, 403);

        return view('portal.crud.form', ['res' => $res, 'record' => $res->query()->findOrFail($id), 'portal' => $portal]);
    }

    public function update(Request $request, string $portal, string $resource, int $id)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canEdit, 403);
        $record = $res->query()->findOrFail($id);
        $data = $res->prepare($this->uploads($request, $res, $record, $request->validate($res->rules($record))), $record);
        $record->fill($data)->forceFill(array_intersect_key($data, array_flip($res->forceFill)))->save();
        $res->afterSave($record, $data, false);

        return redirect()->route('portal.crud.index', [$portal, $resource])->with('status', 'Đã lưu '.$res->singular.'.');
    }

    public function destroy(string $portal, string $resource, int $id)
    {
        $res = Registry::make($portal, $resource);
        abort_unless($res->canDelete, 403);
        $res->query()->findOrFail($id)->delete();

        return back()->with('status', 'Đã xoá '.$res->singular.'.');
    }

    public function action(Request $request, string $portal, string $resource, int $id, string $action)
    {
        $res = Registry::make($portal, $resource);
        $def = $res->actions()[$action] ?? abort(404);
        $record = $res->query()->findOrFail($id);
        abort_unless(! isset($def['visible']) || ($def['visible'])($record), 403);
        if (! empty($def['prompt'])) {
            $request->validate(collect($def['prompt'])->mapWithKeys(fn ($f) => [$f[0] => $f['rules'] ?? 'nullable'])->all());
        }
        try {
            $msg = ($def['handle'])($record, $request);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }
        if ($msg instanceof \Symfony\Component\HttpFoundation\Response) return $msg; // thao tác tự chuyển trang (vd nhân bản SP → form bản sao)

        return back()->with('status', $msg ?: 'Đã thực hiện: '.$def[0]);
    }

    /** Trường ảnh: nếu có file upload thì lưu vào storage/public và thay bằng URL */
    private function uploads(Request $request, $res, $record, array $data): array
    {
        foreach ($res->fields($record) as $f) {
            if (($f[2] ?? '') === 'image' && $request->hasFile($f[0].'_file')) {
                $request->validate([$f[0].'_file' => 'image|max:4096']);
                $data[$f[0]] = \App\Support\Files::url($request->file($f[0].'_file')->store('uploads', 'public'));
            }
        }

        return $data;
    }

    /** Lệnh cho nhiều dòng đã chọn (ids[]), đúng phạm vi dữ liệu của màn */
    public function selected(Request $request, string $portal, string $resource, string $action)
    {
        $res = Registry::make($portal, $resource);
        $def = $res->allBulkActions()[$action] ?? abort(404);
        if ($request->boolean('all')) { // "Chọn tất cả N kết quả theo bộ lọc": áp bộ lọc của trang danh sách (query gửi kèm), tối đa 5.000
            parse_str((string) $request->input('query'), $q);
            $filterReq = Request::create('/', 'GET', $q);
            $records = $res->applyFilters($res->query(), $filterReq)->limit(5000)->get();
        } else {
            $ids = collect($request->input('ids', []))->filter(fn ($v) => ctype_digit((string) $v))->map(fn ($v) => (int) $v)->unique()->take(1000);
            $records = $ids->isEmpty() ? collect() : $res->query()->whereKey($ids->all())->get();
        }
        if ($records->isEmpty()) return back()->withErrors(['action' => 'Chưa chọn dòng nào.']);
        if (! empty($def['prompt'])) {
            $request->validate(collect($def['prompt'])->mapWithKeys(fn ($f) => [$f[0] => $f['rules'] ?? 'nullable'])->all(), [], collect($def['prompt'])->mapWithKeys(fn ($f) => [$f[0] => $f[1]])->all());
        }
        try {
            $msg = ($def['handle'])($records, $request);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', $msg ?: $def[0].': '.$records->count().' bản ghi.');
    }

    /** Action không gắn bản ghi (vd: chốt kỳ, đẩy ERP) */
    public function bulk(Request $request, string $portal, string $resource, string $action)
    {
        $res = Registry::make($portal, $resource);
        $def = (method_exists($res, 'headerActions') ? $res->headerActions() : [])[$action] ?? abort(404);
        if (! empty($def['prompt'])) {
            $request->validate(collect($def['prompt'])->mapWithKeys(fn ($f) => [$f[0] => $f['rules'] ?? 'nullable'])->all());
        }
        try {
            $msg = ($def['handle'])($request);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', $msg ?: 'Đã thực hiện.');
    }
}
