<?php

namespace App\Portal;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Khai báo 1 màn danh sách + form cho cổng quản trị.
 * columns: [key, label, type?, extra?] — type: text|money|date|datetime|badge|bool|image|percent|link|copy|links ([[nhãn, url], …] kèm nút sao chép)
 * filters: [key, label, type(search|select|date_range), options?, columns? (cho search)]
 * fields:  [key, label, type(text|number|email|password|textarea|select|toggle|date|datetime|image|tags|color), options?, required?, span?, help?]
 * actions: [key => [label, style(primary|danger|default), confirm?, visible(fn), handle(fn(Model, Request): ?string), prompt?(fields)]]
 */
abstract class Resource
{
    use ColumnTools;

    public string $title;
    public string $singular;
    public string $model;
    public bool $canCreate = true;
    public bool $canEdit = true;
    public bool $canDelete = false;
    public string $defaultSort = 'id';
    public string $defaultDir = 'desc';
    public array $with = [];
    public bool $canView = true;   // trang chi tiết /{cổng}/m/{màn}/{id}
    public bool $canExport = true; // xuất CSV theo bộ lọc
    public array $detailHidden = []; // cột không hiện ở phần "Thông tin" tự sinh
    public array $technical = []; // cột ép vào tab "Kỹ thuật" ở trang chi tiết (App\Portal\Humanize)
    public array $friendly = [];  // cột ép hiện ở tab "Thông tin" dù trông như kỹ thuật
    public array $groups = [];    // [cột => 'Tên thẻ'] đổi thẻ của trường ở tab "Thông tin"
    public bool $activityTab = true; // tab "Lịch sử thay đổi" ở trang chi tiết (tắt khi người xem không được thấy giá trị cũ / mới, vd liên hệ bị che)

    public function __construct(public string $portal, public string $key) {}

    public function user(): User { return auth()->user(); }

    /** Phạm vi dữ liệu (Data Firewall) */
    public function query(): Builder { return ($this->model)::query(); }

    abstract public function columns(): array;

    public function filters(): array { return []; }

    public function fields(?Model $record): array { return []; }

    public function rules(?Model $record): array { return []; }

    /** Biến đổi dữ liệu trước khi lưu */
    public function prepare(array $data, ?Model $record): array { return $data; }

    /** Cột ngoài $fillable mà form màn này được ghi (đã qua rules + prepare), vd vai trò / shop của tài khoản */
    public array $forceFill = [];

    public function afterSave(Model $record, array $data, bool $created): void {}

    public function actions(): array { return []; }

    /** Nạp sẵn số liệu cho cả trang danh sách trước khi render (cột value() tự tính theo dòng hết N+1) */
    public function preloadPage(\Illuminate\Support\Collection $rows): void {}

    /**
     * Lệnh cho các dòng đã chọn (thanh lệnh nổi ở danh sách): [key => [nhãn, kiểu, 'confirm' => ?, 'prompt' => ?(như actions), 'handle' => fn(Collection $records, Request): ?string]].
     * Mặc định: xoá hàng loạt khi màn cho xoá.
     */
    public function bulkActions(): array
    {
        return $this->canDelete ? ['delete' => ['Xoá', 'danger', 'confirm' => 'Xoá các bản ghi đã chọn?', 'handle' => function ($records) {
            $records->each->delete();

            return 'Đã xoá '.$records->count().' bản ghi.';
        }]] : [];
    }

    /**
     * Cột hiện trên bảng: cột khai báo + cột phụ tự sinh từ bảng DB (ẩn mặc định, bật ở nút "Cột") — như chọn trường của Odoo.
     * Khoá ngoại có quan hệ belongsTo → hiện tên bản ghi liên quan.
     */
    private ?array $allColumnsCache = null;

    public function allColumns(): array
    {
        return $this->allColumnsCache ??= $this->buildAllColumns();
    }

    private function buildAllColumns(): array
    {
        $cols = $this->columns();
        $used = collect($cols)->map(fn ($c) => explode('.', $c[0])[0])->all();
        $m = new ($this->model);
        $table = rescue(fn () => \App\Support\SchemaCache::columns($m->getTable()), [], false);
        foreach ($table as $info) {
            $key = $info['name'];
            if (Labels::isSecret($key) || in_array($key, $m->getHidden(), true) || in_array($key, $this->detailHidden, true)) continue;
            $rel = str_ends_with($key, '_id') ? \Illuminate\Support\Str::camel(substr($key, 0, -3)) : null;
            if (in_array($key, $used, true) || ($rel && in_array($rel, $used, true))) continue;
            $type = strtolower((string) ($info['type_name'] ?? $info['type'] ?? ''));
            if (in_array($type, ['json', 'jsonb', 'text', 'longtext', 'mediumtext', 'blob', 'bytea'], true) && ! str_contains($key, 'name')) continue;
            $col = [$key, Labels::for($key), match (true) {
                str_contains($type, 'bool') || (str_starts_with($type, 'tinyint') && str_starts_with($key, 'is_')) => 'bool',
                str_contains($type, 'timestamp') || str_contains($type, 'datetime') => 'datetime',
                $type === 'date' => 'date',
                (bool) preg_match('/^(?!qty_)(.*_)?(price|amount|total|subtotal|fee|discount|cost|revenue|balance|gmv)$/', $key) => 'money',
                default => 'text',
            }, 'optional' => true];
            if ($rel && method_exists($m, $rel)) {
                $r = rescue(fn () => $m->{$rel}(), null, false);
                if ($r instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                    $related = $r->getRelated();
                    $nameCol = collect(['name', 'title', 'code', 'email'])->first(fn ($c) => rescue(fn () => \App\Support\SchemaCache::has($related->getTable(), $c), false, false));
                    if ($nameCol) $col = [$rel.'.'.$nameCol, Labels::for($key), 'text', 'optional' => true];
                }
            }
            $cols[] = $col;
        }

        return $cols;
    }

    /**
     * Lệnh hàng loạt đầy đủ: lệnh màn khai + tự sinh — chạy thao tác của dòng cho mọi dòng chọn, sửa hàng loạt 1 trường,
     * bật / tắt trường Có/Không, xoá. Xuất CSV dòng chọn làm ở giao diện (GET export?ids[]).
     */
    public function allBulkActions(): array
    {
        $out = $this->bulkActions();
        foreach ($this->actions() as $k => $a) {
            if (isset($out[$k]) || ! isset($a['handle'])) continue;
            $out['row:'.$k] = [$a[0], $a[1] ?? 'default', 'confirm' => $a['confirm'] ?? null, 'prompt' => $a['prompt'] ?? null, 'group' => 'Thao tác',
                'handle' => function ($records, $request) use ($a) {
                    $ok = 0; $skip = 0; $errors = [];
                    foreach ($records as $r) {
                        if (isset($a['visible']) && ! ($a['visible'])($r)) { $skip++; continue; }
                        try { ($a['handle'])($r, $request); $ok++; } catch (\Throwable $e) { $errors[] = '#'.$r->getKey().': '.mb_substr($e->getMessage(), 0, 80); }
                    }

                    return $a[0].': '.$ok.' dòng'.($skip ? ', bỏ qua '.$skip.' dòng không áp dụng' : '').($errors ? ', lỗi '.count($errors).' ('.implode('; ', array_slice($errors, 0, 3)).')' : '').'.';
                }];
        }
        if ($this->canEdit && ($editable = $this->massEditable())) {
            foreach ($editable as $f) {
                if (($f[2] ?? '') !== 'toggle') continue;
                foreach ([1 => 'Bật', 0 => 'Tắt'] as $v => $verb) {
                    $out['set:'.$f[0].':'.$v] = [$verb.': '.$f[1], 'default', 'group' => 'Bật / tắt', 'handle' => fn ($records) => $this->massUpdate($records, $f[0], (bool) $v)];
                }
            }
            $out['mass_update'] = ['Sửa hàng loạt…', 'primary', 'mass' => collect($editable)->map(fn ($f) => ['key' => $f[0], 'label' => $f[1], 'type' => $f[2] ?? 'text',
                'options' => isset($f['options']) && is_array($f['options']) ? $f['options'] : null])->values()->all(),
                'handle' => function ($records, $request) use ($editable) {
                    $f = collect($editable)->firstWhere(0, $request->input('mass_field')) ?? throw new \InvalidArgumentException('Chọn trường cần sửa.');
                    $value = $request->input('mass_value');
                    $rule = $this->rules($records->first())[$f[0]] ?? 'nullable';
                    $rule = collect(is_array($rule) ? $rule : explode('|', (string) $rule))->reject(fn ($x) => is_string($x) && str_starts_with($x, 'unique'))->values()->all();
                    validator([$f[0] => $value], [$f[0] => $rule], [], [$f[0] => $f[1]])->validate();
                    if (($f[2] ?? '') === 'toggle') $value = (bool) $value;

                    return $this->massUpdate($records, $f[0], $value === '' ? null : $value);
                }];
        }
        if ($this->canDelete && ! isset($out['delete'])) {
            $out['delete'] = ['Xoá', 'danger', 'confirm' => 'Xoá các bản ghi đã chọn?', 'handle' => function ($records) {
                $records->each->delete();

                return 'Đã xoá '.$records->count().' bản ghi.';
            }];
        }

        return $out;
    }

    /** Trường sửa hàng loạt được: select / toggle / number / text / date của form (bỏ mã duy nhất, ảnh, mật khẩu, mảng) */
    public function massEditable(): array
    {
        return collect(rescue(fn () => $this->fields(null), [], false))->filter(fn ($f) => is_array($f) && isset($f[0], $f[1])
            && in_array($f[2] ?? 'text', ['select', 'toggle', 'number', 'text', 'date', 'datetime', 'textarea'], true)
            && ! in_array($f[0], ['code', 'slug', 'sku', 'email', 'password', 'username', 'phone'], true) && ! str_contains($f[0], '[') && ! Labels::isSecret($f[0]))->values()->all();
    }

    protected function massUpdate($records, string $field, mixed $value): string
    {
        $n = 0;
        foreach ($records as $r) {
            $r->{$field} = $value;
            if ($r->isDirty()) { $r->save(); $n++; }
            rescue(fn () => $this->afterSave($r, [$field => $value], false), null, false);
        }

        return 'Đã cập nhật "'.(collect($this->massEditable())->firstWhere(0, $field)[1] ?? $field).'" cho '.$n.' bản ghi.';
    }

    /**
     * Ô KPI trên danh sách: màn khai stats() trả [[nhãn, giá trị, accent?, sub?]] (kiểu cũ) hoặc mảng từ kpi() (kiểu giàu: sparkline 14 ngày,
     * hôm nay so với hôm qua, icon, màu, bấm lọc). Cache 60 giây theo người xem + tham số URL.
     */
    public function cachedStats(): array
    {
        if (! method_exists($this, 'stats')) return [];

        return \Illuminate\Support\Facades\Cache::remember('pstats:'.$this->portal.':'.$this->key.':'.auth()->id().':'.md5((string) request()->getQueryString()), 60, fn () => $this->stats());
    }

    /**
     * Một ô KPI giàu từ truy vấn: đếm (mặc định) hoặc 'sum' => cột tiền; 'date' => cột ngày cho sparkline (mặc định created_at, false = bỏ);
     * 'tab' => khoá tab / 'filter' => [tham số] để bấm ô là lọc; 'icon', 'color' (khoá khu vực Menu::MODULE_COLORS / ok|warn|danger|info / #hex), 'sub', 'invert' (giảm là tốt).
     */
    protected function kpi(string $label, Builder $q, array $o = []): array
    {
        $sum = $o['sum'] ?? null;
        $raw = $sum ? (float) (clone $q)->sum($sum) : (clone $q)->count();
        $spark = null;
        $delta = null;
        if (($o['date'] ?? 'created_at') !== false) {
            $spark = rescue(fn () => \App\Support\DashboardStats::daily($q, \App\Support\DashboardStats::days(now()->subDays(13), now()), $sum ? "coalesce(sum($sum), 0)" : 'count(*)', $o['date'] ?? 'created_at'), null, false);
            if ($spark) $delta = \App\Support\DashboardStats::delta($spark[13], $spark[12]);
        }
        $href = null;
        if (isset($o['tab'])) $href = route('portal.crud.index', [$this->portal, $this->key]).'?tab='.urlencode($o['tab']);
        if (isset($o['filter'])) $href = route('portal.crud.index', [$this->portal, $this->key]).'?'.http_build_query($o['filter']);
        $color = $o['color'] ?? 'home';
        $color = Menu::MODULE_COLORS[$color] ?? (['ok' => '#16a34a', 'warn' => '#d97706', 'danger' => '#e11d48', 'info' => '#1070B6', 'gray' => '#64748b'][$color] ?? $color);

        return ['label' => $label, 'value' => $sum ? \App\Support\DashboardStats::short($raw) : number_format($raw, 0, ',', '.'), 'raw' => $raw,
            'spark' => $spark, 'delta' => $delta, 'today' => $spark ? $spark[13] : null, 'sub' => $o['sub'] ?? null, 'href' => $href,
            'icon' => $o['icon'] ?? 'chart', 'color' => $color, 'invert' => $o['invert'] ?? false, 'money' => (bool) $sum];
    }

    public function tabs(): array { return []; } // [key => [label, fn(Builder)]]

    public function rowLink(Model $record): ?string { return null; }

    /** Link nút Sửa (màn có form riêng thì trả route riêng) */
    public function editLink(Model $record): string { return route('portal.crud.edit', [$this->portal, $this->key, $record->id]); }

    /**
     * Phần thêm ở trang chi tiết, sau phần "Thông tin" (mọi cột của bản ghi):
     * ['title' => …, 'fields' => [[nhãn, giá trị, kiểu?]]] hoặc
     * ['title' => …, 'table' => ['columns' => [[key, nhãn, kiểu?, 'value' => fn]], 'rows' => iterable, 'link' => fn($row): ?string]]
     */
    public function detail(Model $record): array { return []; }

    /** Bản ghi con hiện chung ở tab "Lịch sử thay đổi" (partial portal.crud.activity, tham số related): [Model::class => [id…]] */
    public function activityRelated(Model $record): array { return []; }

    /**
     * Khung đầu trang chi tiết: ảnh (ảnh SP / logo / ảnh đại diện, không có thì chữ cái đầu), nhãn trạng thái, thông tin chính dạng chip,
     * dải ảnh SP. Tự suy từ cột khai báo; màn ghi đè để chỉnh.
     */
    public function hero(Model $r): array
    {
        $attrs = $r->getAttributes();
        $image = null;
        foreach (['thumbnail', 'avatar_url', 'logo', 'logo_url', 'image', 'cover_url'] as $k) {
            if (! empty($attrs[$k]) && is_string($attrs[$k])) { $image = $r->{$k}; break; }
        }
        $cols = collect($this->columns());
        $val = fn ($c) => rescue(fn () => $this->display($r, $c), null, false);
        $statusCol = $cols->first(fn ($c) => in_array($c[2] ?? '', ['badge', 'tag'], true) && preg_match('/status|state|approval/', $c[0])) ?? $cols->first(fn ($c) => in_array($c[2] ?? '', ['badge', 'tag'], true));
        $pills = [];
        if ($statusCol && ($v = $val($statusCol)) !== null && $v !== '') {
            $pills[] = ($statusCol[2] ?? '') === 'tag' ? [$v[0] ?? '', $v[1] ?? 'gray'] : [$statusCol['map'][$v] ?? $v, $statusCol['colors'][$v] ?? 'gray'];
        }
        foreach ($cols->filter(fn ($c) => ($c[2] ?? '') === 'bool' && empty($c['optional']))->take(2) as $c) {
            $v = $val($c);
            $pills[] = [$c[1].': '.($v ? ($c['yes'] ?? 'Có') : ($c['no'] ?? 'Không')), $v ? 'green' : 'gray'];
        }
        $titleKeys = ['name', 'title', 'full_name', 'store_name'];
        $facts = $cols->reject(fn ($c) => $c === $statusCol || in_array($c[2] ?? 'text', ['image', 'bool', 'links', 'copy', 'badge', 'tag'], true) || in_array($c[0], $titleKeys, true) || $c[1] === '' || ! empty($c['optional']))
            ->map(function ($c) use ($val) {
                $v = $val($c);
                if ($v === null || $v === '' || is_array($v) || is_object($v) && ! $v instanceof \DateTimeInterface) return null;
                $type = $c[2] ?? 'text';
                $v = match (true) {
                    $type === 'money' => number_format((float) $v, 0, ',', '.').' đ',
                    $type === 'percent' => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%',
                    $type === 'datetime' => \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'))->format('d-m-Y H:i'),
                    $type === 'date' => \Illuminate\Support\Carbon::parse($v)->format('d-m-Y'),
                    isset($c['map']) => $c['map'][$v] ?? $v,
                    is_int($v) || is_float($v) => number_format($v, 0, ',', '.'),
                    default => \Illuminate\Support\Str::limit((string) $v, 48),
                };

                return [$c[1], $v, $type === 'money' ? 'money' : ($type === 'datetime' || $type === 'date' ? 'clock' : null)];
            })->filter()->take(5)->values()->all();
        if ($r->created_at && ! collect($facts)->contains(fn ($f) => $f[2] === 'clock')) $facts[] = ['Tạo lúc', $r->created_at->timezone(config('app.timezone'))->format('d-m-Y H:i'), 'clock'];
        $gallery = collect(array_key_exists('images', $attrs) && is_array($r->images) ? $r->images : [])->map(fn ($x) => is_array($x) ? ($x['url'] ?? $x['src'] ?? null) : $x)->filter(fn ($x) => is_string($x) && $x !== '')->unique()->take(8)->values()->all();

        return ['image' => $image, 'square' => in_array($this->key, ['products', 'stores', 'brands', 'categories', 'erp-products', 'live-rooms'], true),
            'pills' => $pills, 'facts' => $facts, 'gallery' => $gallery, 'steps' => null];
    }

    /** Tiêu đề trang chi tiết dễ đọc (mặc định: tên bản ghi; không có tên → "Giao dịch VNPay 700.320 đ · Đơn …") */
    public function title(Model $record): string { return Humanize::title($this, $record); }

    /** Phần "Thông tin" tự sinh: mọi cột (trừ khoá bí mật), khoá ngoại hiện tên bản ghi liên quan */
    public function detailInfo(Model $record): array
    {
        $casts = $record->getCasts();
        $out = [];
        foreach ($record->getAttributes() as $key => $raw) {
            if (Labels::isSecret($key) || in_array($key, $record->getHidden(), true) || in_array($key, $this->detailHidden, true)) continue;
            $value = $record->getAttribute($key);
            $type = match (true) {
                in_array($casts[$key] ?? '', ['bool', 'boolean'], true) => 'bool',
                str_starts_with((string) ($casts[$key] ?? ''), 'date') || str_ends_with($key, '_at') => 'datetime',
                is_array($value) || is_object($value) && ! $value instanceof \DateTimeInterface => 'json',
                (bool) preg_match('/^(?!qty_)(.*_)?(price|amount|total|subtotal|fee|discount|cost|revenue|balance)$/', $key) && is_numeric($raw) => 'money',
                default => 'text',
            };
            if (str_ends_with($key, '_id') && $raw !== null && method_exists($record, $rel = \Illuminate\Support\Str::camel(substr($key, 0, -3)))) {
                try {
                    $related = $record->{$rel}()->getResults();
                    if ($related) $value = trim(($related->name ?? $related->title ?? $related->code ?? $related->email ?? '').' #'.$raw);
                } catch (\Throwable) {}
            }
            $out[] = [Labels::for($key), $value, $type];
        }

        return $out;
    }

    public function applyFilters(Builder $q, Request $r): Builder
    {
        foreach ($this->filters() as $f) {
            $v = $r->query($f['key']);
            if ($f['type'] === 'date_range' && isset($f['apply'])) { // khoảng ngày tự xử lý (vd: kỳ báo cáo áp vào cột số liệu, không lọc dòng)
                ($f['apply'])($q, $r->query($f['key'].'_from'), $r->query($f['key'].'_to'));
                continue;
            }
            if ($f['type'] === 'date_range') {
                if ($from = $r->query($f['key'].'_from')) $q->whereDate($f['column'] ?? 'created_at', '>=', $from);
                if ($to = $r->query($f['key'].'_to')) $q->whereDate($f['column'] ?? 'created_at', '<=', $to);
                continue;
            }
            if ($v === null || $v === '') continue;
            if ($f['type'] === 'search') {
                $op = $q->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like'; // không phân biệt hoa thường (Postgres)
                $q->where(function ($w) use ($f, $v, $op) {
                    foreach ($f['columns'] as $col) {
                        str_contains($col, '.')
                            ? $w->orWhereHas(substr($col, 0, strrpos($col, '.')), fn ($x) => $x->where(substr($col, strrpos($col, '.') + 1), $op, "%$v%")) // quan hệ lồng (variants.bindings.external_sku)
                            : $w->orWhere($col, $op, "%$v%");
                    }
                });
            } elseif (isset($f['apply'])) {
                ($f['apply'])($q, $v);
            } else {
                $q->where($f['column'] ?? $f['key'], $v);
            }
        }
        if (($tab = $r->query('tab')) && isset($this->tabs()[$tab])) ($this->tabs()[$tab][1])($q);
        $this->applyColumnFilters($q, $r, $r->attributes->get('cf_except'));
        $this->applySearch($q, $r); // thanh tìm kiếm kiểu Odoo
        $this->filteredQuery = clone $q;

        return $q;
    }

    public function display(Model $r, array $col): mixed
    {
        [$key, , $type] = $col + [2 => 'text'];

        return isset($col['value']) ? ($col['value'])($r) : data_get($r, $key);
    }
}
