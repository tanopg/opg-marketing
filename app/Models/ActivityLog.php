<?php

namespace App\Models;

use App\Portal\{Labels, Registry};
use App\Support\Audit;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/** Dòng nhật ký hoạt động (bảng activity_log, spatie/laravel-activitylog) + hàm hiển thị tiếng Việt */
class ActivityLog extends Activity
{
    protected $table = 'activity_log';

    /** Model => màn CRUD admin có trang chi tiết (link tới đối tượng) */
    private static ?array $resources = null;

    public function portal(): string
    {
        return (string) $this->getProperty('portal', '');
    }

    public function subjectLabel(): string
    {
        if (! $this->subject_type) return '—';
        $name = $this->subject ? ($this->subject->name ?? $this->subject->title ?? $this->subject->code ?? null) : null;

        return Audit::modelLabel($this->subject_type).' #'.$this->subject_id.($name && is_scalar($name) ? ' · '.Str::limit((string) $name, 40) : '');
    }

    public function causerLabel(bool $admin = true): string
    {
        return Audit::causerName($this->causer, $this->properties?->toArray() ?? [], $admin);
    }

    /** Trang chi tiết của đối tượng ở cổng $portal (nếu có màn) */
    public function subjectUrl(string $portal): ?string
    {
        if (! $this->subject_type || ! $this->subject_id || $this->event === 'deleted') return null;
        $base = class_basename($this->subject_type);
        $custom = ['admin' => ['Connector' => fn ($id) => route('admin.connectors.show', $id), 'KolCreator' => fn ($id) => route('admin.kolb.creator', $id), 'KolDeal' => fn ($id) => route('admin.kolb.deal', $id)]];
        try {
            if (isset($custom[$portal][$base])) return $custom[$portal][$base]($this->subject_id);
        } catch (\Throwable) {
            return null;
        }
        if (self::$resources === null) {
            self::$resources = [];
            foreach (Registry::MAP as $p => $map) {
                foreach ($map as $key => $cls) {
                    $model = (new \ReflectionClass($cls))->getProperty('model')->getDefaultValue();
                    $canView = (new \ReflectionClass($cls))->getProperty('canView')->getDefaultValue();
                    if ($canView !== false && $model) self::$resources[$p][$model] ??= $key;
                }
            }
        }
        $key = self::$resources[$portal][$this->subject_type] ?? null;
        if (! $key) return null;
        if ($portal === 'admin' && ! auth()->user()?->can(\App\Auth\Permissions::forResource($key))) return null;

        return route('portal.crud.show', [$portal, $key, $this->subject_id]);
    }

    /** Trường đổi: [[nhãn, cũ, mới]] */
    public function changeRows(): array
    {
        $ch = $this->attribute_changes?->toArray() ?? [];
        $new = (array) ($ch['attributes'] ?? []);
        $old = (array) ($ch['old'] ?? []);
        $rows = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
            $rows[] = [$this->fieldLabel((string) $k), $this->fmt((string) $k, $old[$k] ?? null), $this->fmt((string) $k, $new[$k] ?? null), (string) $k];
        }

        return $rows;
    }

    /** Tóm tắt ngắn ở danh sách: "Trạng thái: Chờ xác nhận → Đang giao; Giá…" */
    public function summary(int $max = 4): string
    {
        $rows = $this->changeRows();
        if (! $rows) return '';
        if ($this->event === 'created' || $this->event === 'deleted') return count($rows).' trường';
        $parts = array_map(fn ($r) => $r[0].': '.Str::limit($r[1], 30).' → '.Str::limit($r[2], 30), array_slice($rows, 0, $max));

        return implode('; ', $parts).(count($rows) > $max ? ' (+'.(count($rows) - $max).')' : '');
    }

    public function fieldLabel(string $k): string
    {
        return Labels::for($k);
    }

    private function fmt(string $k, mixed $v): string
    {
        if ($v === null || $v === '') return '—';
        if (is_bool($v)) return $v ? 'Có' : 'Không';
        if (is_array($v)) return Str::limit(json_encode($v, JSON_UNESCAPED_UNICODE), 300);
        $s = (string) $v;
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $s)) {
            try {
                return \Illuminate\Support\Carbon::parse($s)->timezone(config('app.timezone'))->format('d-m-Y H:i');
            } catch (\Throwable) {}
        }
        if (is_numeric($s) && preg_match('/(^|_)(price|amount|total|subtotal|fee|discount|cost|revenue|balance|commission)$/', $k)) return number_format((float) $s, 0, ',', '.').' đ';

        return Str::limit($s, 300);
    }
}
