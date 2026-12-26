<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tìm kiếm nâng cao kiểu Odoo cho mọi bảng có ColumnTools . Trường + toán tử chỉ lấy từ khai báo cột (danh sách
 * trắng), giá trị luôn bind tham số; biểu thức SQL chỉ đến từ khai báo cột của code (`filter` / `sort` / quan hệ belongsTo).
 *
 * Tham số URL (thêm, không đổi tham số cũ cf / sort / dir):
 *  - s[trường][]=chữ        tìm chứa (không phân biệt hoa thường); nhiều giá trị cùng trường = OR, khác trường = AND; s[__all] = mọi trường chữ
 *  - fl[]=khoá               bộ lọc khai sẵn của màn (searchOptions()['filters']); cùng nhóm OR, khác nhóm AND
 *  - adv[]=JSON              bộ lọc tuỳ chỉnh {"op":"and|or","rules":[{"f":trường,"o":toán tử,"v":giá trị,"v2":?} | {"op":…,"rules":[…]}]}
 *  - gb=trường[:day|month]   nhóm theo; gx[trường[:day|month]]=giá trị — chỉ các dòng của 1 nhóm (mở nhóm)
 *  - cf[cột][]=preset:today|7d|month…   mốc ngày tương đối cho lọc ngày (yêu thích không bị "đóng băng" ngày)
 *
 * Màn khai thêm qua searchOptions(): ['filters' => [khoá => ['label', 'group' => …, 'apply' => fn(Builder)]], 'params' => [tham số cũ
 * như SearchBar], 'all' => [cột / quanhe.cot cho "Tìm tất cả"], 'placeholder' => …, 'keep' => [tham số giữ khi xoá hết]].
 */
trait SearchTools
{
    /** Truy vấn đã áp mọi bộ lọc (chưa sắp xếp) — để tính nhóm cho thanh tìm kiếm */
    public ?Builder $filteredQuery = null;

    private ?array $searchFieldsCache = null;

    public const TEXT_OPS = ['contains' => 'chứa', 'not_contains' => 'không chứa', 'eq' => '=', 'ne' => '≠', 'starts' => 'bắt đầu bằng', 'empty' => 'trống', 'not_empty' => 'không trống'];

    public const NUM_OPS = ['eq' => '=', 'ne' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤', 'between' => 'trong khoảng', 'empty' => 'trống', 'not_empty' => 'không trống'];

    public const DATE_OPS = ['on' => 'là ngày', 'before' => 'trước', 'after' => 'sau', 'between' => 'trong khoảng', 'today' => 'hôm nay', 'last_n' => 'N ngày qua', 'this_month' => 'tháng này', 'empty' => 'trống', 'not_empty' => 'không trống'];

    public const SELECT_OPS = ['is' => 'là', 'is_not' => 'không là', 'in' => 'trong danh sách', 'not_in' => 'không trong danh sách', 'empty' => 'trống', 'not_empty' => 'không trống'];

    public const BOOL_OPS = ['is' => 'là'];

    /** Tuỳ chọn riêng của màn (ghi đè ở Resource / ListTable) */
    public function searchOptions(): array { return property_exists($this, 'search') && is_array($this->search) ? $this->search : []; }

    /** Khoá danh sách cho yêu thích: cổng/màn */
    public function searchKey(): string { return $this->portal.'/'.$this->key; }

    private function searchColumns(): array { return method_exists($this, 'allColumns') ? $this->allColumns() : $this->columns(); }

    /** Cột belongsTo nhận diện bản ghi (lọc theo khoá ngoại) → tìm chữ trên cột bên quan hệ */
    private function isIdentityBelongs(array $c): bool
    {
        $m = isset($c['filter']) ? null : $this->columnMeta($c);

        return $m && $m['kind'] === 'belongs' && ! $this->belongsByValue($m);
    }

    /** Trường tìm / lọc tự suy từ cột: [param => [key, col, label, type, options, search, group, optional]] */
    public function searchFields(): array
    {
        if ($this->searchFieldsCache !== null) return $this->searchFieldsCache;
        $out = [];
        foreach ($this->searchColumns() as $c) {
            if (! $this->isFilterable($c) || ! $this->filterColumn($c)) continue;
            $t = $c[2] ?? 'text';
            $type = match (true) {
                $t === 'bool' => 'bool',
                isset($c['map']) && is_array($c['map']) => 'select',
                in_array($t, ['date', 'datetime'], true) => $t,
                in_array($t, ['money', 'number', 'percent'], true) => $t,
                default => 'text',
            };
            $label = $c[1] !== '' && $c[1] !== null ? (string) $c[1] : Labels::for($c[0]);
            $options = match ($type) {
                'select' => collect($c['map'])->map(fn ($l) => is_array($l) ? (string) ($l[0] ?? '') : (string) $l)->all(),
                'bool' => ['1' => $c['yes'] ?? 'Có', '0' => $c['no'] ?? 'Không'],
                default => [],
            };
            $optional = ! empty($c['optional']);
            $out[self::colParam($c[0])] = ['key' => self::colParam($c[0]), 'col' => $c[0], 'label' => $label, 'type' => $type, 'options' => $options, 'optional' => $optional,
                'search' => ! $optional && ($c['searchable'] ?? in_array($type, ['text', 'select'], true)),
                'group' => $c['groupable'] ?? (in_array($type, ['select', 'bool', 'date', 'datetime'], true) || $this->isIdentityBelongs($c))];
        }

        return $this->searchFieldsCache = $out;
    }

    private function fieldColumn(string $param): ?array
    {
        $f = $this->searchFields()[$param] ?? null;

        return $f ? $this->findColumn($param) : null;
    }

    /** Biểu thức chữ để tìm: belongsTo nhận diện → cột tên bên quan hệ (subquery), còn lại = cột lọc */
    private function textExpr(array $c): ?string
    {
        if ($this->isIdentityBelongs($c)) {
            $m = $this->columnMeta($c);
            $rel = $m['rel'];

            return '(select x.'.$m['relCol'].' from '.$rel->getRelated()->getTable().' x where x.'.$rel->getOwnerKeyName().' = '.$this->baseModel()->qualifyColumn($m['col']).' limit 1)';
        }

        return $this->filterColumn($c);
    }

    private static function likeEsc(string $v): string { return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($v)); }

    private static function lower(string $expr): string { return 'lower(cast('.$expr.' as varchar))'; }

    /** Điều kiện "chứa chữ" của 1 trường (OR các giá trị đã gom bên ngoài) */
    private function whereContains($w, string $param, string $v, string $boolean = 'and'): void
    {
        $f = $this->searchFields()[$param] ?? null;
        $c = $f ? $this->findColumn($param) : null;
        if (! $c) return;
        if ($f['type'] === 'select' || $f['type'] === 'bool') { // trường chọn: khớp nhãn → khoá
            $keys = collect($f['options'])->filter(fn ($l) => mb_stripos($l, $v) !== false)->keys()->map(fn ($k) => (string) $k)->all();
            $sql = $this->filterColumn($c);
            if ($f['type'] === 'bool') $keys = array_values(array_unique(array_map(fn ($k) => $k === '1', $keys)));
            $keys ? $w->whereIn(DB::raw($sql), $keys, $boolean) : $w->whereRaw('1 = 0', [], $boolean);

            return;
        }
        $w->whereRaw(self::lower($this->textExpr($c))." like ? escape '!'", ['%'.self::likeEsc($v).'%'], $boolean);
    }

    /** "Tìm tất cả": mọi trường chữ của bảng + cột khai thêm ở searchOptions()['all'] / bộ lọc search cũ của Resource (cột quan hệ được lồng nhiều cấp: variants.bindings.external_sku) */
    private function whereAll($w, string $v): void
    {
        $cols = $this->searchOptions()['all'] ?? null;
        if ($cols === null && method_exists($this, 'filters')) $cols = collect(rescue(fn () => $this->filters(), [], false))->firstWhere('type', 'search')['columns'] ?? null;
        $w->where(function ($x) use ($cols, $v) {
            $like = '%'.self::likeEsc($v).'%';
            foreach ((array) $cols as $col) {
                if (str_contains($col, '.')) {
                    $pos = strrpos($col, '.');
                    [$rel, $rc] = [substr($col, 0, $pos), substr($col, $pos + 1)];
                    $x->orWhereHas($rel, fn ($y) => $y->whereRaw(self::lower($y->getModel()->qualifyColumn($rc))." like ? escape '!'", [$like]));
                } else {
                    $x->orWhereRaw(self::lower($this->baseModel()->qualifyColumn($col))." like ? escape '!'", [$like]);
                }
            }
            foreach ($this->searchFields() as $p => $f) { // luôn tìm cả mọi trường chữ đang có trên bảng
                if ($f['search']) $this->whereContains($x, $p, $v, 'or');
            }
        });
    }

    /** Áp s / fl / gx / adv */
    public function applySearch(Builder $q, Request $r): Builder
    {
        foreach ((array) $r->query('s', []) as $param => $vals) {
            $vals = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) $vals), 'strlen'));
            if (! $vals) continue;
            if ($param === '__all') {
                $q->where(function ($w) use ($vals) { foreach ($vals as $v) $w->orWhere(fn ($x) => $this->whereAll($x, $v)); });
            } elseif (isset($this->searchFields()[$param])) {
                $q->where(function ($w) use ($param, $vals) { foreach ($vals as $v) $this->whereContains($w, (string) $param, $v, 'or'); });
            }
        }
        $defs = $this->searchOptions()['filters'] ?? [];
        $fl = collect((array) $r->query('fl', []))->filter(fn ($k) => is_string($k) && isset($defs[$k]))->unique();
        foreach ($fl->groupBy(fn ($k) => $defs[$k]['group'] ?? $k) as $keys) {
            $q->where(function ($w) use ($keys, $defs) { foreach ($keys as $k) $w->orWhere(fn ($x) => ($defs[$k]['apply'])($x)); });
        }
        foreach ((array) $r->query('gx', []) as $spec => $v) {
            if (is_scalar($v)) $this->whereGroup($q, (string) $spec, (string) $v);
        }
        foreach (array_slice((array) $r->query('adv', []), 0, 10) as $json) {
            $tree = is_string($json) ? json_decode($json, true) : null;
            if (is_array($tree) && isset($tree['rules'])) $q->where(fn ($w) => $this->applyAdvGroup($w, $tree, 0));
        }

        return $q;
    }

    private function applyAdvGroup($w, array $g, int $depth): void
    {
        $bool = ($g['op'] ?? 'and') === 'or' ? 'or' : 'and';
        foreach (array_slice((array) ($g['rules'] ?? []), 0, 30) as $rule) {
            if (! is_array($rule)) continue;
            if (isset($rule['rules'])) {
                if ($depth < 2) $w->where(fn ($x) => $this->applyAdvGroup($x, $rule, $depth + 1), null, null, $bool);
                continue;
            }
            $this->applyRule($w, $rule, $bool);
        }
    }

    /** 1 điều kiện (trường ▸ toán tử ▸ giá trị) */
    private function applyRule($w, array $rule, string $bool): void
    {
        $param = (string) ($rule['f'] ?? '');
        $f = $this->searchFields()[$param] ?? null;
        $c = $f ? $this->findColumn($param) : null;
        if (! $c) return;
        $o = (string) ($rule['o'] ?? '');
        $v = $rule['v'] ?? null;
        $v2 = $rule['v2'] ?? null;
        $type = $f['type'];
        $sql = $type === 'text' ? $this->textExpr($c) : $this->filterColumn($c);
        $raw = DB::raw($sql);
        $num = fn ($x) => is_numeric($x) ? $x + 0 : null;
        $day = fn ($x) => is_string($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) ? $x : null;
        switch ($type) {
            case 'text':
                $s = is_scalar($v) ? trim((string) $v) : '';
                $L = self::lower($sql);
                match ($o) {
                    'contains' => $s === '' ?: $w->whereRaw("$L like ? escape '!'", ['%'.self::likeEsc($s).'%'], $bool),
                    'not_contains' => $s === '' ?: $w->whereRaw("($sql is null or $L not like ? escape '!')", ['%'.self::likeEsc($s).'%'], $bool),
                    'starts' => $s === '' ?: $w->whereRaw("$L like ? escape '!'", [self::likeEsc($s).'%'], $bool),
                    'eq' => $w->whereRaw("$L = ?", [mb_strtolower($s)], $bool),
                    'ne' => $w->whereRaw("($sql is null or $L <> ?)", [mb_strtolower($s)], $bool),
                    'empty' => $w->whereRaw("($sql is null or cast($sql as varchar) = '')", [], $bool),
                    'not_empty' => $w->whereRaw("($sql is not null and cast($sql as varchar) <> '')", [], $bool),
                    default => null,
                };
                break;
            case 'number': case 'money': case 'percent':
                $a = $num($v); $b = $num($v2);
                $cmp = ['eq' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$o] ?? null;
                if ($cmp && $a !== null) $w->whereRaw("$sql $cmp ?", [$a], $bool);
                elseif ($o === 'ne' && $a !== null) $w->whereRaw("($sql is null or $sql <> ?)", [$a], $bool);
                elseif ($o === 'between' && $a !== null && $b !== null) $w->whereRaw("$sql between ? and ?", [min($a, $b), max($a, $b)], $bool);
                elseif ($o === 'empty') $w->whereNull($raw, $bool);
                elseif ($o === 'not_empty') $w->whereNotNull($raw, $bool);
                break;
            case 'date': case 'datetime':
                $today = Carbon::now(config('app.timezone'))->format('Y-m-d');
                $range = match ($o) {
                    'on' => $day($v) ? [$day($v), $day($v)] : null,
                    'before' => $day($v) ? ['<', $day($v)] : null,
                    'after' => $day($v) ? ['>', $day($v)] : null,
                    'between' => $day($v) && $day($v2) ? [min($day($v), $day($v2)), max($day($v), $day($v2))] : null,
                    'today' => [$today, $today],
                    'last_n' => ($n = (int) $v) > 0 ? [Carbon::now(config('app.timezone'))->subDays(min($n, 3650) - 1)->format('Y-m-d'), $today] : null,
                    'this_month' => SearchBar::presetRange('month'),
                    default => null,
                };
                if ($o === 'empty') $w->whereNull($raw, $bool);
                elseif ($o === 'not_empty') $w->whereNotNull($raw, $bool);
                elseif ($range && in_array($range[0], ['<', '>'], true)) $w->whereDate($raw, $range[0], $range[1], $bool);
                elseif ($range) $w->where(fn ($x) => $x->whereDate($raw, '>=', $range[0])->whereDate($raw, '<=', $range[1]), null, null, $bool);
                break;
            case 'select': case 'bool':
                $vals = array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, (array) $v), fn ($x) => $x !== null && $x !== ''));
                if ($f['options']) $vals = array_values(array_intersect($vals, array_map('strval', array_keys($f['options']))));
                if ($type === 'bool') $vals = array_values(array_unique(array_map(fn ($x) => $x === '1', $vals)));
                if (in_array($o, ['is', 'in'], true) && $vals) $w->whereIn($raw, $o === 'is' ? [$vals[0]] : $vals, $bool);
                elseif (in_array($o, ['is_not', 'not_in'], true) && $vals) $w->where(fn ($x) => $x->whereNull($raw)->orWhereNotIn($raw, $o === 'is_not' ? [$vals[0]] : $vals), null, null, $bool);
                elseif ($o === 'empty') $w->whereNull($raw, $bool);
                elseif ($o === 'not_empty') $w->whereNotNull($raw, $bool);
                break;
        }
    }

    /** [param, độ chi tiết ngày|null] của gb / gx */
    private function groupSpec(string $spec): ?array
    {
        [$param, $gran] = explode(':', $spec, 2) + [1 => null];
        $f = $this->searchFields()[$param] ?? null;
        if (! $f || ! ($f['group'] || in_array($f['type'], ['text', 'select', 'bool', 'date', 'datetime'], true))) return null;
        $isDate = in_array($f['type'], ['date', 'datetime'], true);

        return [$param, $isDate ? (in_array($gran, ['day', 'month'], true) ? $gran : 'month') : null];
    }

    private function groupExpr(string $param, ?string $gran): string
    {
        $sql = $this->filterColumn($this->findColumn($param));

        return match ($gran) { 'day' => "date($sql)", 'month' => "substr(cast(date($sql) as varchar), 1, 7)", default => $sql };
    }

    /** gx: chỉ các dòng của 1 nhóm */
    private function whereGroup(Builder $q, string $spec, string $v): void
    {
        if (! ($g = $this->groupSpec($spec))) return;
        [$param, $gran] = $g;
        $sql = $this->filterColumn($this->findColumn($param));
        $raw = DB::raw($sql);
        if ($v === '__null') { $q->whereNull($raw); return; }
        if ($gran === 'day' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $q->whereDate($raw, '=', $v); return; }
        if ($gran === 'month' && preg_match('/^(\d{4})-(\d{2})$/', $v, $m)) {
            $d = Carbon::create((int) $m[1], (int) $m[2], 1);
            $q->whereDate($raw, '>=', $d->format('Y-m-d'))->whereDate($raw, '<=', $d->copy()->endOfMonth()->format('Y-m-d'));

            return;
        }
        if ($gran) return;
        $q->whereIn($raw, [$this->searchFields()[$param]['type'] === 'bool' ? in_array($v, ['1', 'true'], true) : $v]);
    }

    /** Cột cộng tổng khi nhóm: tiền / số có biểu thức SQL (bỏ id, 'sum' => false) */
    private function sumColumns(): array
    {
        return collect($this->columns())->filter(fn ($c) => in_array($c[2] ?? '', ['money', 'number'], true) && $c[0] !== 'id' && ($c['sum'] ?? true) && empty($c['optional']))
            ->mapWithKeys(function ($c) {
                $m = $this->columnMeta($c);
                $sql = $m ? ($m['kind'] === 'plain' ? (str_contains($m['col'], '(') ? $m['col'] : $this->baseModel()->qualifyColumn($m['col'])) : null) : null;

                return $sql ? [$c[0] => [$sql, $c[2]]] : [];
            })->all();
    }

    /** Tóm tắt nhóm (gb) trên toàn bộ dữ liệu đã lọc: [[v, label, n, sums[cột => chuỗi], gx]] */
    public function searchGroups(?Builder $q, string $gb): ?array
    {
        if (! $q || ! ($g = $this->groupSpec($gb))) return null;
        [$param, $gran] = $g;
        $c = $this->findColumn($param);
        $f = $this->searchFields()[$param];
        $expr = $this->groupExpr($param, $gran);
        $base = fn () => $q->toBase()->cloneWithout(['columns', 'orders', 'limit', 'offset', 'unionOrders', 'unionLimit', 'unionOffset'])->cloneWithoutBindings(['select', 'order']);
        $sums = $this->sumColumns();
        $sel = "$expr as v, count(*) as n";
        $i = 0;
        foreach ($sums as $k => [$sql]) $sel .= ', sum('.$sql.') as s'.($i++);
        $run = fn ($s) => $base()->selectRaw($s)->groupByRaw($expr)->orderBy('v', $gran ? 'desc' : 'asc')->limit(300)->get();
        $rows = rescue(fn () => $run($sel), null, false);
        if ($rows === null) { $sums = []; $rows = rescue(fn () => $run("$expr as v, count(*) as n"), collect(), false); }
        $names = [];
        if ($this->isIdentityBelongs($c)) {
            $m = $this->columnMeta($c);
            $names = $m['rel']->getRelated()->newQuery()->whereIn($m['rel']->getOwnerKeyName(), $rows->pluck('v')->filter()->all())->pluck($m['relCol'], $m['rel']->getOwnerKeyName())->all();
        }

        return $rows->map(function ($row) use ($c, $f, $gran, $names, $sums) {
            $v = is_bool($row->v) ? ($row->v ? '1' : '0') : $row->v;
            $label = match (true) {
                $v === null || $v === '' => $c['empty'] ?? '(Trống)',
                $gran === 'month' => substr((string) $v, 5, 2).'/'.substr((string) $v, 0, 4),
                $gran === 'day' => Carbon::parse($v)->format('d/m/Y'),
                $names !== [] => $names[$v] ?? '#'.$v,
                $f['options'] !== [] => $f['options'][(string) $v] ?? $f['options'][(int) $v] ?? (string) $v,
                default => (string) $v,
            };
            $out = [];
            $i = 0;
            foreach ($sums as $k => [, $type]) {
                $s = $row->{'s'.$i++} ?? null;
                $out[$k] = $s === null ? '' : ($type === 'money' ? vnd((float) $s) : number_format((float) $s, 0, ',', '.'));
            }

            return ['v' => $v === null ? '__null' : (string) $v, 'label' => mb_strimwidth((string) $label, 0, 90, '…'), 'n' => (int) $row->n, 'sums' => $out];
        })->values()->all();
    }

    /** Tóm tắt 1 bộ lọc tuỳ chỉnh thành chữ cho chip */
    private function advSummary(array $g): string
    {
        $join = ($g['op'] ?? 'and') === 'or' ? ' hoặc ' : ' và ';
        $parts = [];
        foreach ((array) ($g['rules'] ?? []) as $r) {
            if (! is_array($r)) continue;
            if (isset($r['rules'])) { $parts[] = '('.$this->advSummary($r).')'; continue; }
            $f = $this->searchFields()[$r['f'] ?? ''] ?? null;
            if (! $f) continue;
            $ops = ['text' => self::TEXT_OPS, 'select' => self::SELECT_OPS, 'bool' => self::BOOL_OPS, 'date' => self::DATE_OPS, 'datetime' => self::DATE_OPS][$f['type']] ?? self::NUM_OPS;
            $o = (string) ($r['o'] ?? '');
            $val = collect((array) ($r['v'] ?? []))->map(fn ($x) => is_scalar($x) ? ($f['options'][(string) $x] ?? (string) $x) : '')->filter(fn ($x) => $x !== '')->implode(', ');
            if (in_array($f['type'], ['money', 'number', 'percent'], true) && is_numeric($r['v'] ?? null)) $val = number_format((float) $r['v'], 0, ',', '.');
            if ($o === 'between') $val .= ' – '.(is_scalar($r['v2'] ?? null) ? $r['v2'] : '');
            if (in_array($f['type'], ['date', 'datetime'], true)) $val = preg_replace('/(\d{4})-(\d{2})-(\d{2})/', '$3/$2/$1', $val);
            if ($o === 'last_n') { $parts[] = $f['label'].' '.((int) ($r['v'] ?? 0)).' ngày qua'; continue; }
            $parts[] = trim($f['label'].' '.($ops[$o] ?? $o).(in_array($o, ['empty', 'not_empty', 'today', 'this_month'], true) ? '' : ' '.$val));
        }

        return implode($join, $parts);
    }

    /** Chip cho mọi điều kiện đang áp: [kind, label, value, remove, edit?] */
    public function searchChips(Request $r, bool $hasDefault = false): array
    {
        $q = $r->query();
        $out = [];
        $fields = $this->searchFields();
        foreach ((array) ($q['s'] ?? []) as $param => $vals) {
            $vals = array_values(array_filter((array) $vals, fn ($v) => is_scalar($v) && trim((string) $v) !== ''));
            if (! $vals || ($param !== '__all' && ! isset($fields[$param]))) continue;
            $rest = $q; unset($rest['s'][$param]);
            $out[] = ['kind' => 's', 'label' => $param === '__all' ? 'Tìm' : $fields[$param]['label'], 'value' => implode(' hoặc ', $vals), 'remove' => SearchBar::url($rest, $hasDefault), 'icon' => 'search'];
        }
        foreach ($this->columnFilterChips($r) as [$label, $val, $param]) {
            $rest = $q; unset($rest['cf'][$param]);
            $out[] = ['kind' => 'cf', 'label' => $label, 'value' => str_replace(', ', ' hoặc ', (string) $val), 'remove' => SearchBar::url($rest, $hasDefault), 'icon' => 'filter'];
        }
        $defs = $this->searchOptions()['filters'] ?? [];
        $fl = collect((array) ($q['fl'] ?? []))->filter(fn ($k) => is_string($k) && isset($defs[$k]))->unique();
        foreach ($fl->groupBy(fn ($k) => $defs[$k]['group'] ?? $k) as $g => $keys) {
            $rest = $q; $rest['fl'] = array_values(array_diff((array) ($q['fl'] ?? []), $keys->all()));
            $out[] = ['kind' => 'fl', 'label' => isset($defs[$keys[0]]['group']) ? $g : 'Lọc', 'value' => $keys->map(fn ($k) => $defs[$k][0] ?? $defs[$k]['label'] ?? $k)->implode(' hoặc '), 'remove' => SearchBar::url($rest, $hasDefault), 'icon' => 'filter'];
        }
        foreach (array_values((array) ($q['adv'] ?? [])) as $i => $json) {
            $tree = is_string($json) ? json_decode($json, true) : null;
            if (! is_array($tree)) continue;
            $rest = $q; $adv = array_values((array) $q['adv']); unset($adv[$i]); $rest['adv'] = array_values($adv);
            $out[] = ['kind' => 'adv', 'label' => 'Tuỳ chỉnh', 'value' => $this->advSummary($tree) ?: '…', 'remove' => SearchBar::url($rest, $hasDefault), 'edit' => $i, 'icon' => 'filter'];
        }
        foreach ((array) ($q['gx'] ?? []) as $spec => $v) {
            if (! ($g = $this->groupSpec((string) $spec))) continue;
            $rest = $q; unset($rest['gx'][$spec]);
            $f = $fields[$g[0]];
            $label = $v === '__null' ? '(Trống)' : ($f['options'][(string) $v] ?? ($g[1] === 'month' && is_string($v) ? substr($v, 5, 2).'/'.substr($v, 0, 4) : (string) $v));
            if ($this->isIdentityBelongs($this->findColumn($g[0])) && $v !== '__null') {
                $m = $this->columnMeta($this->findColumn($g[0]));
                $label = $m['rel']->getRelated()->newQuery()->where($m['rel']->getOwnerKeyName(), $v)->value($m['relCol']) ?? $label;
            }
            $out[] = ['kind' => 'gx', 'label' => 'Nhóm '.$f['label'], 'value' => (string) $label, 'remove' => SearchBar::url($rest, $hasDefault), 'icon' => 'group'];
        }
        if (is_string($q['gb'] ?? null) && ($g = $this->groupSpec($q['gb']))) {
            $rest = $q; unset($rest['gb']);
            $out[] = ['kind' => 'gb', 'label' => 'Nhóm theo', 'value' => $fields[$g[0]]['label'].($g[1] ? ($g[1] === 'day' ? ' (ngày)' : ' (tháng)') : ''), 'remove' => SearchBar::url($rest, $hasDefault), 'icon' => 'group'];
        }

        return $out;
    }

    /** Tham số cũ: khai ở searchOptions()['params'], Resource thêm từ filters() (search / select / date_range) */
    public function searchParams(): array
    {
        $params = $this->searchOptions()['params'] ?? [];
        if (method_exists($this, 'filters')) {
            foreach (rescue(fn () => $this->filters(), [], false) as $f) {
                if (! isset($f['key'], $f['type'])) continue;
                $params[] = match ($f['type']) {
                    'search' => ['key' => $f['key'], 'label' => $f['label'] ?? 'Tìm', 'type' => 'text', 'suggest' => false],
                    'select' => ['key' => $f['key'], 'label' => $f['label'] ?? $f['key'], 'type' => 'select', 'options' => $f['options'] ?? []],
                    'date_range' => ['key' => $f['key'], 'label' => $f['label'] ?? $f['key'], 'type' => 'date_range'],
                    default => ['key' => $f['key'], 'label' => $f['label'] ?? $f['key'], 'type' => 'text'],
                };
            }
        }

        return SearchBar::normalizeParams($params);
    }

    /** Cấu hình đầy đủ cho partial portal.partials.search-bar */
    public function searchBar(array $opt = []): array
    {
        $r = request();
        $key = $opt['key'] ?? $this->searchKey();
        $favs = SearchBar::favorites($key);
        $hasDefault = collect($favs)->contains('is_default', true);
        $fields = $this->searchFields();
        $params = $this->searchParams();
        $cf = (array) $r->query('cf', []);
        $filters = [];
        $defs = $this->searchOptions()['filters'] ?? [];
        $fl = (array) $r->query('fl', []);
        foreach (collect($defs)->groupBy(fn ($d, $k) => $d['group'] ?? 'Bộ lọc', true) as $g => $items) {
            $filters[] = ['label' => $g, 'items' => $items->map(fn ($d, $k) => ['kind' => 'fl', 'key' => $k, 'label' => $d[0] ?? $d['label'] ?? $k, 'active' => in_array($k, $fl, true)])->values()->all()];
        }
        foreach ($fields as $p => $f) { // trường chọn ít giá trị + Có/Không (cột đang hiện)
            if ($f['optional'] || ! in_array($f['type'], ['select', 'bool'], true) || count($f['options']) > 14 || ! $f['options']) continue;
            $cur = array_map('strval', (array) ($cf[$p] ?? []));
            $filters[] = ['label' => $f['label'], 'items' => collect($f['options'])->map(fn ($l, $v) => ['kind' => 'cf', 'key' => $p, 'v' => (string) $v, 'label' => $l, 'active' => in_array((string) $v, $cur, true)])->values()->all()];
        }
        $dates = collect($fields)->filter(fn ($f) => ! $f['optional'] && in_array($f['type'], ['date', 'datetime'], true))->take(3);
        foreach ($dates as $p => $f) {
            $cur = (array) ($cf[$p] ?? []);
            $pick = fn ($pre) => (string) (collect($cur)->first(fn ($v) => is_string($v) && str_starts_with($v, $pre.':')) ? substr(collect($cur)->first(fn ($v) => is_string($v) && str_starts_with($v, $pre.':')), strlen($pre) + 1) : '');
            $filters[] = ['label' => $f['label'], 'date' => true, 'kind' => 'cf', 'key' => $p, 'preset' => $pick('preset'), 'from' => $pick('from'), 'to' => $pick('to'), 'presets' => SearchBar::DATE_PRESETS, 'active' => (bool) $cur];
        }
        $filters = array_merge($filters, SearchBar::paramFilters($params, $r));
        $groupBys = [];
        foreach ($fields as $p => $f) {
            if (! $f['group']) continue;
            if (in_array($f['type'], ['date', 'datetime'], true)) {
                $groupBys[] = ['key' => $p.':month', 'label' => $f['label'].' (tháng)', 'optional' => $f['optional']];
                $groupBys[] = ['key' => $p.':day', 'label' => $f['label'].' (ngày)', 'optional' => $f['optional']];
            } else {
                $groupBys[] = ['key' => $p, 'label' => $f['label'], 'optional' => $f['optional']];
            }
        }
        $gb = is_string($r->query('gb')) && $this->groupSpec($r->query('gb')) ? $r->query('gb') : null;
        $gbNorm = $gb ? implode(':', array_filter($this->groupSpec($gb))) : null;
        $adv = collect(array_values((array) $r->query('adv', [])))->map(fn ($j) => is_string($j) ? json_decode($j, true) : null)->all();

        return SearchBar::pack($key, [
            'fields' => collect($fields)->map(fn ($f) => array_diff_key($f, ['col' => 1]))->values()->all(),
            'params' => $params, 'filters' => $filters, 'groupBys' => $groupBys,
            'chips' => array_merge($this->searchChips($r, $hasDefault), SearchBar::paramChips($params, $r, $hasDefault)),
            'favorites' => $favs, 'gb' => $gbNorm, 'groups' => $gb ? $this->searchGroups($this->filteredQuery, $gb) : null, 'adv' => $adv,
            'ops' => ['text' => self::TEXT_OPS, 'number' => self::NUM_OPS, 'money' => self::NUM_OPS, 'percent' => self::NUM_OPS, 'date' => self::DATE_OPS, 'datetime' => self::DATE_OPS, 'select' => self::SELECT_OPS, 'bool' => self::BOOL_OPS],
            'keep' => $this->searchOptions()['keep'] ?? [], 'placeholder' => $this->searchOptions()['placeholder'] ?? null,
        ]);
    }
}
