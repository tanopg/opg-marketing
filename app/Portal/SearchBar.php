<?php

namespace App\Portal;

use App\Models\PortalSavedSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Thanh tìm kiếm kiểu Odoo  — phần dùng chung: mốc ngày, URL bỏ chip, chip tham số cũ, yêu thích, gói cấu hình cho
 * partial `portal.partials.search-bar` (+ public/js/search-bar.js). Màn có ColumnTools lấy cấu hình qua `$t->searchBar()` (SearchTools);
 * màn viết tay không có ColumnTools dùng `SearchBar::simple($key, $params)` — thanh ghi vào tham số cũ của màn (q, status…).
 *
 * Tham số cũ ($params): [['key' => 'q', 'label' => 'Tên / mã', 'type' => 'text'|'select'|'date_range', 'options' => [..], 'suggest' => bool,
 *   'keys' => [khoá URL] (date_range: key_from / key_to hoặc 'from' => 'from', 'to' => 'to'), 'group' => 'Nhóm trong bảng Bộ lọc']]
 */
class SearchBar
{
    public const DATE_PRESETS = ['today' => 'Hôm nay', 'yesterday' => 'Hôm qua', '7d' => '7 ngày qua', '30d' => '30 ngày qua', 'week' => 'Tuần này',
        'month' => 'Tháng này', 'lastmonth' => 'Tháng trước', 'year' => 'Năm nay'];

    /** Tham số URL thanh tìm kiếm quản lý (bỏ khi "Xoá tất cả") */
    public const OWN = ['s', 'fl', 'adv', 'gb', 'gx', 'cf', 'nf', 'page'];

    /** [từ ngày, đến ngày] (Y-m-d) của mốc ngày tương đối */
    public static function presetRange(string $k): ?array
    {
        $t = Carbon::now(config('app.timezone'))->startOfDay();
        $r = match ($k) {
            'today' => [$t, $t], 'yesterday' => [$t->copy()->subDay(), $t->copy()->subDay()], '7d' => [$t->copy()->subDays(6), $t], '30d' => [$t->copy()->subDays(29), $t],
            'week' => [$t->copy()->startOfWeek(), $t], 'month' => [$t->copy()->startOfMonth(), $t], 'lastmonth' => [$t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()],
            'year' => [$t->copy()->startOfYear(), $t], default => null,
        };

        return $r ? [$r[0]->format('Y-m-d'), $r[1]->format('Y-m-d')] : null;
    }

    /** URL màn hiện tại với bộ tham số mới (bỏ page); rỗng mà có yêu thích mặc định thì thêm nf=1 để không tự áp lại */
    public static function url(array $query, bool $hasDefault = false): string
    {
        unset($query['page']);
        $query = self::prune($query);
        if (! $query && $hasDefault) $query = ['nf' => 1];

        return url()->current().($query ? '?'.http_build_query($query) : '');
    }

    private static function prune(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_array($v)) { $v = self::prune($v); if ($v === []) { unset($a[$k]); continue; } $a[$k] = $v; }
            elseif ($v === null || $v === '') unset($a[$k]);
        }

        return $a;
    }

    /** Chuẩn hoá khai báo tham số cũ */
    public static function normalizeParams(array $params): array
    {
        return collect($params)->map(function ($p) {
            $p += ['type' => 'text', 'options' => [], 'suggest' => ($p['type'] ?? 'text') === 'text'];
            $p['keys'] ??= $p['type'] === 'date_range' ? [$p['from'] ?? $p['key'].'_from', $p['to'] ?? $p['key'].'_to'] : [$p['key']];

            return $p;
        })->values()->all();
    }

    /** Chip cho tham số cũ đang có trên URL */
    public static function paramChips(array $params, Request $r, bool $hasDefault): array
    {
        $out = [];
        $q = $r->query();
        foreach ($params as $p) {
            if ($p['type'] === 'date_range') {
                [$a, $b] = [$r->query($p['keys'][0]), $r->query($p['keys'][1])];
                if (! is_string($a) && ! is_string($b) || ! $a && ! $b) continue;
                $fmt = fn ($d) => $d ? rescue(fn () => Carbon::parse($d)->format('d/m/Y'), $d, false) : '…';
                $val = $a && $a === $b ? $fmt($a) : $fmt($a).' → '.$fmt($b);
            } else {
                $v = $r->query($p['key']);
                if (! is_string($v) || $v === '') continue;
                $val = $p['type'] === 'select' ? ($p['options'][$v] ?? $v) : $v;
            }
            $out[] = ['kind' => 'param', 'label' => $p['label'], 'value' => (string) $val, 'remove' => self::url(array_diff_key($q, array_flip($p['keys'])), $hasDefault)];
        }

        return $out;
    }

    /** Nhóm bộ lọc trong bảng "Bộ lọc" cho tham số cũ kiểu chọn / khoảng ngày */
    public static function paramFilters(array $params, Request $r): array
    {
        $out = [];
        foreach ($params as $p) {
            if (($p['panel'] ?? true) === false) continue;
            if ($p['type'] === 'select' && $p['options']) {
                $cur = (string) $r->query($p['key']);
                $out[] = ['label' => $p['group'] ?? $p['label'], 'items' => collect($p['options'])->map(fn ($l, $v) => ['kind' => 'param', 'key' => $p['key'], 'v' => (string) $v, 'label' => (string) $l, 'active' => $cur !== '' && $cur === (string) $v])->values()->all()];
            } elseif ($p['type'] === 'date_range') {
                $out[] = ['label' => $p['label'], 'date' => true, 'kind' => 'param', 'keys' => $p['keys'], 'from' => (string) $r->query($p['keys'][0]), 'to' => (string) $r->query($p['keys'][1]),
                    'presets' => self::DATE_PRESETS, 'active' => $r->filled($p['keys'][0]) || $r->filled($p['keys'][1])];
            }
        }

        return $out;
    }

    /** Yêu thích của tôi + được chia sẻ cho màn */
    public static function favorites(string $listKey): array
    {
        $u = auth()->user();
        if (! $u) return [];
        [$portal] = explode('/', $listKey, 2) + [1 => ''];

        return rescue(fn () => PortalSavedSearch::visibleFor($portal, $listKey, $u->id)->orderByDesc('is_default')->orderBy('name')->get()
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'query' => $f->query, 'is_default' => $f->is_default, 'is_shared' => $f->is_shared,
                'mine' => $f->user_id === $u->id])->all(), [], false);
    }

    /** Có được chia sẻ yêu thích cho mọi người không (admin sàn) */
    public static function canShare(string $listKey): bool
    {
        return str_starts_with($listKey, 'admin/') && auth()->user()?->role === 'admin';
    }

    /** Màn mở không tham số + có yêu thích mặc định → chuỗi query để tự áp */
    public static function defaultQuery(array $favorites, Request $r): ?string
    {
        if ($r->query() !== []) return null;
        $mine = collect($favorites)->first(fn ($f) => $f['is_default'] && $f['mine']) ?? collect($favorites)->first(fn ($f) => $f['is_default']);

        return $mine['query'] ?? null;
    }

    /** Cấu hình cho màn viết tay (chỉ tham số cũ) */
    public static function simple(string $listKey, array $params, array $opt = []): array
    {
        $r = request();
        $params = self::normalizeParams($params);
        $favs = self::favorites($listKey);
        $hasDefault = collect($favs)->contains('is_default', true);

        return self::pack($listKey, [
            'fields' => [], 'params' => $params,
            'filters' => array_merge($opt['filters'] ?? [], self::paramFilters($params, $r)),
            'groupBys' => [], 'chips' => self::paramChips($params, $r, $hasDefault),
            'favorites' => $favs, 'keep' => $opt['keep'] ?? [], 'placeholder' => $opt['placeholder'] ?? null,
        ]);
    }

    /** Gói cấu hình cuối cùng cho view */
    public static function pack(string $listKey, array $c): array
    {
        $r = request();
        $keep = array_merge(['tab', 'per_page', 'sort', 'dir'], $c['keep'] ?? []);
        $paramKeys = collect($c['params'] ?? [])->flatMap(fn ($p) => $p['keys'])->all();
        $clear = array_intersect_key($r->query(), array_flip(array_diff($keep, $paramKeys)));
        $hasDefault = collect($c['favorites'] ?? [])->contains('is_default', true);

        return $c + [
            'key' => $listKey,
            'clearUrl' => self::url($clear, $hasDefault),
            'favUrl' => route('portal.saved-searches.store', explode('/', $listKey)[0] ?: 'admin'),
            'canShare' => self::canShare($listKey),
            'defaultQuery' => $r->boolean('nf') ? null : self::defaultQuery($c['favorites'] ?? [], $r),
            'presets' => self::DATE_PRESETS,
            'groups' => $c['groups'] ?? null, 'gb' => $c['gb'] ?? null, 'adv' => $c['adv'] ?? [],
            'placeholder' => $c['placeholder'] ?? null,
        ];
    }
}
