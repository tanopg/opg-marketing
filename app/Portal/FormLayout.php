<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Model;

/**
 * Bố cục form chung của cổng quản trị (G17 — học Shopify admin / Medusa / Filament / Odoo form, chỉ học thiết kế).
 * Giữ nguyên API field [key, label, type, ...]; khoá mới đều tuỳ chọn:
 *   'section' => 'Tên nhóm'  — gom field vào thẻ (không có thì tự đoán theo kiểu field)
 *   'sidebar' => true        — đưa field sang cột phải (mặc định: toggle + select trạng thái)
 *   'suffix' / 'prefix'      — đơn vị gắn trong ô (mặc định đoán: đ, %, m², giờ… từ nhãn trong ngoặc)
 *   'width'  => sm|md|lg|full — độ rộng ô (mặc định theo kiểu: số 1/4, chữ 1/2, mô tả / danh sách cả dòng)
 *   'max'    => 500           — bộ đếm ký tự (mặc định lấy từ luật max: của field chuỗi)
 *   'gallery'=> true          — field tags là danh sách URL ảnh (mặc định đoán: nhãn có "Ảnh" / key images, photos)
 *   'icon'   => 'tên icon'    — icon cho thẻ của section
 * Kiểu mới: 'money' (ô số có dấu nghìn, gửi số thô), 'percent'.
 */
class FormLayout
{
    public const SIDE_SELECTS = ['status', 'state', 'visibility', 'approval_status'];

    public const UNITS = ['đ', '%', 'm²', 'm2', 'giờ', 'phút', 'giây', 'ngày', 'tháng', 'năm', 'kg', 'g', 'cm', 'mm', 'm', 'ml', 'lít', 'km', 'lần', 'người'];

    /** Thẻ mặc định: tiêu đề => [icon, mô tả] */
    public const SECTIONS = [
        'Thông tin chung' => ['info', 'Tên, phân loại và nội dung chính'],
        'Giá & số lượng' => ['money', 'Giá trị, hạn mức và số lượng'],
        'Hình ảnh & tệp' => ['image', 'Ảnh hiển thị và tệp đính kèm'],
        'Thời gian' => ['clock', 'Thời điểm bắt đầu, kết thúc và các mốc ngày'],
        'Thiết lập chi tiết' => ['settings', 'Phạm vi áp dụng, điều kiện và danh sách'],
        'Trạng thái & hiển thị' => ['eye', 'Bật / tắt và trạng thái'],
    ];

    /** @return array{main: array, side: array, count: int} */
    public static function build(Resource $res, ?Model $record): array
    {
        try { $rules = $res->rules($record); } catch (\Throwable) { $rules = []; }
        $fields = array_map(fn ($f) => self::field($f, $rules), $res->fields($record));

        $main = []; $side = [];
        $plain = collect($fields)->filter(fn ($f) => ! $f['_side'] && empty($f['section']))->count() <= 5 && ! collect($fields)->contains(fn ($f) => ! empty($f['section']));
        foreach ($fields as $f) {
            if ($f['_side']) { $side[$f['section'] ?? 'Trạng thái & hiển thị'][] = $f; continue; }
            $main[$f['section'] ?? ($plain ? 'Thông tin chung' : self::guessSection($f['_t']))][] = $f;
        }
        // "Thông tin chung" luôn đứng đầu, các thẻ khác theo thứ tự field đầu tiên xuất hiện
        if (isset($main['Thông tin chung'])) $main = ['Thông tin chung' => $main['Thông tin chung']] + $main;

        $card = fn ($title, $list) => ['title' => $title, 'icon' => $list[0]['icon'] ?? self::SECTIONS[$title][0] ?? 'layout', 'desc' => self::SECTIONS[$title][1] ?? null, 'fields' => $list];

        return ['main' => collect($main)->map(fn ($l, $t) => $card($t, $l))->values()->all(), 'side' => collect($side)->map(fn ($l, $t) => $card($t, $l))->values()->all(), 'count' => count($fields)];
    }

    /** Chuẩn hoá 1 field: _t (kiểu hiển thị), _label, _suffix, _prefix, _star, _max, _col, _side */
    public static function field(array $f, array $rules = []): array
    {
        [$name, $label, $type] = $f + [2 => 'text'];
        $rule = $rules[$name] ?? '';
        $rule = is_array($rule) ? implode('|', array_filter($rule, 'is_string')) : (is_string($rule) ? $rule : '');
        $t = $type;
        $unit = null;

        // đơn vị trong ngoặc cuối nhãn: "Giá / giờ (đ)" → nhãn "Giá / giờ" + hậu tố "đ"
        if (in_array($type, ['number', 'money', 'percent'], true) && preg_match('/\s*\(([^()]+)\)\s*$/u', $label, $m) && in_array(trim($m[1]), self::UNITS, true)) {
            $unit = trim($m[1]) === 'm2' ? 'm²' : trim($m[1]);
            $label = trim(mb_substr($label, 0, mb_strlen($label) - mb_strlen($m[0])));
        }
        if ($type === 'number') {
            if ($unit === 'đ' || preg_match('/(^|_)(price|amount|budget|cost|fee|discount)(_|$)/', $name) && $unit === null && ! str_contains($label, '%')) $t = 'money';
            elseif ($unit === '%' || str_contains($label, '%') || preg_match('/(percent|pct)$|(^|_)rate$/', $name)) $t = 'percent';
        }
        if ($type === 'tags') {
            // bỏ gợi ý "cách nhau dấu phẩy" — ô chip tự tách
            $label = preg_replace(['/\s*\((URL,\s*)?cách( nhau)? dấu phẩy\)/u', '/,\s*cách( nhau)? dấu phẩy/u'], ['', ''], $label);
            if (! empty($f['gallery']) || in_array($name, ['images', 'photos', 'gallery'], true) || (! array_key_exists('gallery', $f) && preg_match('/(^|\s)ảnh/iu', $label))) $t = 'gallery';
            $label = preg_replace('/\s*\(URL\)/u', '', $label);
        }

        $f['_t'] = $t;
        $f['_label'] = $label;
        $f['_suffix'] = $f['suffix'] ?? ($unit ?? ($t === 'money' ? 'đ' : ($t === 'percent' ? '%' : null)));
        $f['_prefix'] = $f['prefix'] ?? null;
        $f['_star'] = ! empty($f['required']) || (bool) preg_match('/(^|\|)required(\||$)/', $rule);
        $f['_max'] = $f['max'] ?? (in_array($t, ['textarea', 'text'], true) && preg_match('/(^|\|)max:(\d+)/', $rule, $mm) ? (int) $mm[2] : null);
        $f['_side'] = ! empty($f['sidebar']) || (! array_key_exists('sidebar', $f) && empty($f['section']) && ($t === 'toggle' || ($t === 'select' && in_array($name, self::SIDE_SELECTS, true))));
        $f['_col'] = self::col($f);

        return $f;
    }

    public static function guessSection(string $t): string
    {
        return match ($t) {
            'number', 'money', 'percent' => 'Giá & số lượng',
            'image', 'gallery', 'files' => 'Hình ảnh & tệp',
            'date', 'datetime' => 'Thời gian',
            'checkboxes', 'repeater' => 'Thiết lập chi tiết',
            default => 'Thông tin chung',
        };
    }

    /** Lớp cột trong lưới 12 cột */
    public static function col(array $f): string
    {
        if ($f['_side']) return 'col-span-12';
        $w = $f['width'] ?? null;
        if (! $w) {
            $w = match (true) {
                ($f['span'] ?? 1) === 2, in_array($f['_t'], ['textarea', 'tags', 'gallery', 'image', 'files', 'checkboxes', 'repeater'], true) => 'full',
                in_array($f['_t'], ['number', 'money', 'percent', 'color'], true) => 'sm',
                default => 'md',
            };
        }

        return ['sm' => 'col-span-12 sm:col-span-6 md:col-span-4 2xl:col-span-3', 'md' => 'col-span-12 md:col-span-6', 'lg' => 'col-span-12 md:col-span-8', 'full' => 'col-span-12'][$w] ?? 'col-span-12 md:col-span-6';
    }
}
