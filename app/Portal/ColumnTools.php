<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * Sắp xếp + lọc theo từng cột cho mọi bảng quản trị (bấm tiêu đề để sort, phễu mở danh sách giá trị có
 * số đếm, tìm, chọn nhiều). Tự suy ra từ khai báo cột:
 *  - cột thật của bảng → sort / lọc thẳng;
 *  - "quanhe.cot" với quan hệ belongsTo → sort theo cột bảng liên quan (subquery), lọc theo khoá ngoại;
 *  - cột có 'value' mà khoá là cột thật / quanhe.cot → vẫn sort / lọc theo cột đó;
 *  - cột tính thuần (khoá không phải cột) hoặc accessor → bỏ qua, trừ khi khai 'sort' => 'cot_sql' / 'filter' => 'cot_sql'.
 * Khai 'sortable' => false / 'filterable' => false để tắt. Tham số URL: sort, dir, cf[khoá_cột][]=giá_trị.
 */
trait ColumnTools
{
    use SearchTools; // thanh tìm kiếm kiểu Odoo — s[] / fl[] / adv[] / gb / gx

    private ?array $tableCols = null;

    public static function colParam(string $key): string { return str_replace('.', '__', $key); }

    private function baseModel() { return new ($this->model); }

    private function hasDbColumn(string $c): bool
    {
        $this->tableCols ??= self::columnsOf($this->baseModel()->getTable());

        return in_array($c, $this->tableCols, true);
    }

    /** Cột của 1 bảng, nhớ theo bảng trong request (mỗi cột quanhe.cot hỏi lại schema — 16–20 truy vấn / màn) */
    private static function columnsOf(string $table): array
    {
        static $cache = [];

        return $cache[$table] ??= rescue(fn () => \App\Support\SchemaCache::listing($table), [], false); // + cache tới lần deploy sau
    }

    /** ['kind' => plain|belongs, 'col' => cột SQL, 'rel' => quan hệ, 'relCol' => cột bên quan hệ] hoặc null */
    public function columnMeta(array $col): ?array
    {
        $key = $col[0];
        if (isset($col['sort']) && is_string($col['sort'])) return ['kind' => 'plain', 'col' => $col['sort']];
        // cột có 'value' (chỉ định dạng lại để hiện) vẫn sort / lọc được nếu khoá là cột thật hoặc quanhe.cot — mọi bảng đều có lọc
        if (! str_contains($key, '.')) return $this->hasDbColumn($key) ? ['kind' => 'plain', 'col' => $key] : null;
        [$rel, $relCol] = explode('.', $key, 2);
        if (str_contains($relCol, '.') || ! method_exists($this->model, $rel)) return null;
        $r = rescue(fn () => $this->baseModel()->{$rel}(), null, false);
        if (! $r instanceof BelongsTo) return null;
        if (! in_array($relCol, self::columnsOf($r->getRelated()->getTable()), true)) return null;

        return ['kind' => 'belongs', 'col' => $r->getForeignKeyName(), 'rel' => $r, 'relCol' => $relCol];
    }

    public function isDateColumn(array $col): bool { return in_array($col[2] ?? 'text', ['date', 'datetime'], true); }

    public function isSortable(array $col): bool
    {
        return ($col['sortable'] ?? true) && ($col[2] ?? 'text') !== 'image' && $this->columnMeta($col) !== null;
    }

    public function isFilterable(array $col): bool
    {
        if (! ($col['filterable'] ?? true)) return false;
        if (in_array($col[2] ?? 'text', ['image', 'json', 'links', 'html'], true)) return false;
        if (isset($col['filter'])) return true;

        return $this->columnMeta($col) !== null;
    }

    private function findColumn(string $param): ?array
    {
        foreach (method_exists($this, 'allColumns') ? $this->allColumns() : $this->columns() as $c) {
            if (self::colParam($c[0]) === $param) return $c;
        }

        return null;
    }

    public function applySort(Builder $q, ?string $sort, string $dir): Builder
    {
        $m = $this->baseModel();
        if ($sort && ($c = $this->findColumn(self::colParam($sort))) && $this->isSortable($c)) {
            $meta = $this->columnMeta($c);
            if ($meta['kind'] === 'belongs') {
                $rel = $meta['rel'];
                $related = $rel->getRelated();
                $q->orderBy($related->newQuery()->select($related->qualifyColumn($meta['relCol']))
                    ->whereColumn($related->qualifyColumn($rel->getOwnerKeyName()), $m->qualifyColumn($meta['col']))->limit(1), $dir);
            } elseif (str_contains($meta['col'], '(')) {
                $q->orderByRaw($meta['col'].' '.$dir);
            } else {
                $this->orderNullsLast($q, $m->qualifyColumn($meta['col']), $dir);
            }

            return $q->orderBy($m->qualifyColumn($m->getKeyName()), $dir);
        }
        $sort = $sort && preg_match('/^[a-z_]+$/', $sort) ? $sort : $this->defaultSort;
        if (! $this->hasDbColumn($sort)) $sort = $this->defaultSort; // ?sort= tên lạ không phải cột → bỏ (Postgres báo lỗi cột không tồn tại → 500)
        if (! $this->hasDbColumn($sort)) return $q->orderBy($m->qualifyColumn($m->getKeyName()), $dir);
        $this->orderNullsLast($q, $m->qualifyColumn($sort), $dir);

        return $q->orderBy($m->qualifyColumn($m->getKeyName()), $dir);
    }

    /** Postgres xếp NULL lên đầu khi giảm dần (vd tem lỗi chưa có "Lấy lúc" nằm trên cùng) → ô trống luôn xuống cuối */
    private function orderNullsLast(Builder $q, string $col, string $dir): void
    {
        $dir = strtolower($dir) === 'asc' ? 'asc' : 'desc';
        $q->getConnection()->getDriverName() === 'mysql' ? $q->orderByRaw($col.' is null')->orderBy($col, $dir) : $q->orderByRaw($q->getGrammar()->wrap($col).' '.$dir.' nulls last');
    }

    /** Cột bên quan hệ dùng để nhận diện 1 bản ghi (lọc theo khoá ngoại); cột khác (trạng thái, loại…) lọc theo giá trị */
    private const IDENTITY_COLS = ['name', 'title', 'code', 'sku', 'order_no', 'email', 'phone', 'slug', 'number'];

    private function belongsByValue(?array $meta): bool
    {
        return $meta && $meta['kind'] === 'belongs' && ! in_array($meta['relCol'], self::IDENTITY_COLS, true);
    }

    /** Cột SQL dùng để lọc / đếm giá trị */
    private function filterColumn(array $col): ?string
    {
        if (isset($col['filter'])) return $col['filter'];
        $meta = $this->columnMeta($col);
        if ($this->belongsByValue($meta)) { // vd order.raw_status: gom theo trạng thái, không theo từng đơn
            $rel = $meta['rel'];
            $t = $rel->getRelated()->getTable();

            return '(select x.'.$meta['relCol'].' from '.$t.' x where x.'.$rel->getOwnerKeyName().' = '.$this->baseModel()->qualifyColumn($meta['col']).' limit 1)';
        }

        return $meta ? $this->baseModel()->qualifyColumn($meta['col']) : null;
    }

    public function applyColumnFilters(Builder $q, Request $r, ?string $except = null): Builder
    {
        foreach ((array) $r->query('cf', []) as $param => $vals) {
            if ($param === $except || ! is_array($vals) || ! $vals) continue;
            $c = $this->findColumn((string) $param);
            if (! $c || ! $this->isFilterable($c) || ! ($sql = $this->filterColumn($c))) continue;
            $vals = array_map('strval', $vals);
            if ($this->isDateColumn($c)) { // lọc ngày: cf[cột][]=from:YYYY-MM-DD, to:YYYY-MM-DD; preset:today|7d|month… (mốc tương đối)
                foreach ($vals as $v) {
                    if (preg_match('/^preset:(\w+)$/', $v, $m) && ($rg = SearchBar::presetRange($m[1]))) $vals = array_merge($vals, ['from:'.$rg[0], 'to:'.$rg[1]]);
                }
                foreach ($vals as $v) {
                    if (preg_match('/^(from|to):(\d{4}-\d{2}-\d{2})$/', $v, $m)) $q->whereDate(\DB::raw($sql), $m[1] === 'from' ? '>=' : '<=', $m[2]);
                }
                continue;
            }
            $hasNull = in_array('__null', $vals, true);
            $vals = array_values(array_diff($vals, ['__null']));
            if (($c[2] ?? '') === 'bool') $vals = array_values(array_unique(array_map(fn ($v) => in_array($v, ['1', 'true'], true), $vals))); // Postgres: cột boolean không nhận '1' / ''
            $q->where(function ($w) use ($sql, $vals, $hasNull) {
                if ($vals) $w->whereIn(\DB::raw($sql), $vals);
                if ($hasNull) $w->orWhereNull(\DB::raw($sql));
            });
        }

        return $q;
    }

    /** Danh sách giá trị + số dòng cho popover lọc cột (đếm theo các bộ lọc khác đang áp) */
    public function facet(Builder $q, array $col, Request $r): array
    {
        $sql = $this->filterColumn($col);
        if (! $sql) return [];
        $meta = $this->columnMeta($col);
        $term = trim((string) $r->query('term'));
        $type = $col[2] ?? 'text';
        $q = $q->reorder();
        if ($term !== '') {
            if ($meta && $meta['kind'] === 'belongs' && ! $this->belongsByValue($meta)) {
                $q->whereHas($meta['rel']->getRelationName(), fn ($w) => $w->where($meta['relCol'], 'like', "%$term%"));
            } elseif (isset($col['map'])) {
                $keys = collect($col['map'])->filter(fn ($l) => mb_stripos((string) $l, $term) !== false)->keys()->all();
                $q->where(fn ($w) => $w->whereIn(\DB::raw($sql), $keys ?: ['__none'])->orWhere(\DB::raw($sql), 'like', "%$term%"));
            } else {
                $q->where(\DB::raw($sql), 'like', "%$term%");
            }
        }
        if ($this->isDateColumn($col)) { // "Xem theo từng ngày": số dòng theo ngày, mới nhất trước
            $day = "date($sql)";
            $rows = rescue(fn () => $q->toBase()->selectRaw("$day as v, count(*) as n")->whereNotNull(\DB::raw($sql))->groupByRaw($day)->orderByDesc('v')->limit(120)->get(), collect(), false);

            return $rows->map(fn ($r) => ['v' => substr((string) $r->v, 0, 10), 'label' => \Illuminate\Support\Carbon::parse($r->v)->format('d-m-Y'), 'n' => (int) $r->n])->values()->all();
        }
        $rows = rescue(fn () => $q->toBase()->selectRaw("$sql as v, count(*) as n")->groupByRaw($sql)->orderByDesc('n')->limit(300)->get(), collect(), false);
        $names = [];
        if ($meta && $meta['kind'] === 'belongs' && ! $this->belongsByValue($meta)) {
            $rel = $meta['rel'];
            $names = $rel->getRelated()->newQuery()->whereIn($rel->getOwnerKeyName(), $rows->pluck('v')->filter()->all())->pluck($meta['relCol'], $rel->getOwnerKeyName())->all();
        }

        return $rows->map(function ($row) use ($col, $type, $names) {
            $v = is_bool($row->v) ? ($row->v ? '1' : '0') : $row->v;
            $label = match (true) {
                $v === null || $v === '' => $col['empty'] ?? '(Trống)',
                $names !== [] => $names[$v] ?? '#'.$v,
                isset($col['map']) => $col['map'][$v] ?? $v,
                $type === 'bool' => $v ? ($col['yes'] ?? 'Có') : ($col['no'] ?? 'Không'),
                $type === 'money' => number_format((float) $v, 0, ',', '.').' đ',
                $type === 'percent' => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%',
                default => (string) $v,
            };

            return ['v' => $v === null ? '__null' : (string) $v, 'label' => mb_strimwidth((string) $label, 0, 80, '…'), 'n' => (int) $row->n];
        })->values()->all();
    }

    /** Chip cho bộ lọc cột đang chọn: [nhãn cột, giá trị hiển thị, tham số] */
    public function columnFilterChips(Request $r): array
    {
        $out = [];
        foreach ((array) $r->query('cf', []) as $param => $vals) {
            if (! is_array($vals) || ! $vals || ! ($c = $this->findColumn((string) $param))) continue;
            $meta = $this->columnMeta($c);
            if ($this->isDateColumn($c)) {
                $pre = collect($vals)->first(fn ($v) => is_string($v) && str_starts_with($v, 'preset:'));
                if ($pre && isset(SearchBar::DATE_PRESETS[substr($pre, 7)])) { $out[] = [$c[1] ?: Labels::for($c[0]), SearchBar::DATE_PRESETS[substr($pre, 7)], $param]; continue; }
                $d = collect($vals)->mapWithKeys(fn ($v) => preg_match('/^(from|to):(.+)$/', $v, $m) ? [$m[1] => \Illuminate\Support\Carbon::parse($m[2])->format('d-m-Y')] : []);
                $out[] = [$c[1] ?: Labels::for($c[0]), isset($d['from'], $d['to']) && $d['from'] === $d['to'] ? $d['from'] : ($d['from'] ?? '…').' → '.($d['to'] ?? '…'), $param];
                continue;
            }
            $labels = collect($vals)->map(function ($v) use ($c, $meta) {
                if ($v === '__null') return $c['empty'] ?? '(Trống)';
                if ($meta && $meta['kind'] === 'belongs' && ! $this->belongsByValue($meta)) return $meta['rel']->getRelated()->newQuery()->where($meta['rel']->getOwnerKeyName(), $v)->value($meta['relCol']) ?? '#'.$v;
                if (isset($c['map'])) return $c['map'][$v] ?? $v;
                if (($c[2] ?? '') === 'bool') return $v ? 'Có' : 'Không';

                return $v;
            });
            $out[] = [$c[1] ?: Labels::for($c[0]), $labels->take(3)->implode(', ').($labels->count() > 3 ? ' +'.($labels->count() - 3) : ''), $param];
        }

        return $out;
    }
}
