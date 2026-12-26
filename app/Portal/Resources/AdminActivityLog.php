<?php

namespace App\Portal\Resources;

use App\Models\ActivityLog;
use App\Portal\Resource;
use App\Support\Audit;
use Illuminate\Database\Eloquent\{Builder, Model};

/** Nhật ký hoạt động (chỉ xem): ai, lúc nào, ở cổng nào, đổi gì trên bản ghi nào (cũ → mới) — spatie/laravel-activitylog */
class AdminActivityLog extends Resource
{
    public string $title = 'Nhật Ký Hoạt Động';
    public string $singular = 'dòng nhật ký';
    public string $model = ActivityLog::class;
    public bool $canCreate = false;
    public bool $canEdit = false;
    public array $with = ['causer', 'subject'];
    public array $detailHidden = ['properties', 'attribute_changes'];

    public function stats(): array
    {
        return [$this->kpi('Tổng nhật ký', ActivityLog::query(), ['icon' => 'clock-back', 'color' => 'system']),
            $this->kpi('Tạo mới', ActivityLog::where('event', 'created'), ['icon' => 'plus', 'color' => 'ok', 'filter' => ['event' => 'created']]),
            $this->kpi('Cập nhật', ActivityLog::where('event', 'updated'), ['icon' => 'edit', 'color' => 'info', 'filter' => ['event' => 'updated']]),
            $this->kpi('Xoá', ActivityLog::where('event', 'deleted'), ['icon' => 'trash', 'color' => 'danger', 'filter' => ['event' => 'deleted'], 'invert' => true])];
    }

    public function admin(): bool { return $this->portal === 'admin'; }

    public function columns(): array
    {
        return array_values(array_filter([
            ['created_at', 'Thời gian', 'datetime'],
            ['causer_id', 'Người thực hiện', 'text', 'filterable' => false, 'sortable' => false, 'value' => fn ($r) => $r->causerLabel($this->admin())],
            ['portal', 'Cổng', 'badge', 'filterable' => false, 'sortable' => false, 'value' => fn ($r) => $r->portal(), 'map' => Audit::PORTALS, 'colors' => ['admin' => 'blue', 'console' => 'gray', 'queue' => 'gray']],
            ['event', 'Hành động', 'badge', 'map' => Audit::EVENTS, 'colors' => ['created' => 'green', 'updated' => 'blue', 'deleted' => 'red', 'status' => 'orange', 'failed' => 'red', 'settings' => 'orange', 'roles' => 'orange']],
            ['subject_type', 'Đối tượng', 'text', 'filterable' => false, 'value' => fn ($r) => $r->subjectLabel()],
            ['description', 'Mô tả', 'text', 'filterable' => false],
            ['summary', 'Thay đổi', 'text', 'filterable' => false, 'sortable' => false, 'value' => fn ($r) => $r->summary() ?: '—'],
            $this->admin() ? ['ip', 'IP', 'text', 'filterable' => false, 'sortable' => false, 'value' => fn ($r) => $r->getProperty('ip') ?? '—'] : null,
        ]));
    }

    public function filters(): array
    {
        $models = collect(Audit::MODELS)->mapWithKeys(fn ($l, $b) => [($b === 'Role' ? 'Spatie\\Permission\\Models\\Role' : 'App\\Models\\'.$b) => $l])->sort()->all();

        return [
            ['key' => 'q', 'label' => 'Mô tả / IP / mã lô', 'type' => 'search', 'columns' => ['description', 'properties']],
            ['key' => 'event', 'label' => 'Hành động', 'type' => 'select', 'options' => Audit::EVENTS],
            ['key' => 'subject_type', 'label' => 'Loại đối tượng', 'type' => 'select', 'options' => $models],
            ['key' => 'portal', 'label' => 'Cổng', 'type' => 'select', 'options' => Audit::PORTALS, 'apply' => fn ($q, $v) => $q->where('properties->portal', $v)],
            ['key' => 'date', 'label' => 'Ngày', 'type' => 'date_range'],
        ];
    }

    public function query(): Builder
    {
        return ActivityLog::query();
    }

    public function rowLink(Model $record): ?string
    {
        return $record->subjectUrl($this->portal);
    }

    public function detailInfo(Model $r): array
    {
        $p = $r->properties?->toArray() ?? [];

        return array_values(array_filter([
            ['ID', $r->id, 'text'], ['Tạo lúc', $r->created_at, 'datetime'], ['Loại', Audit::eventLabel($r->event), 'text'],
            ['Người thực hiện', $r->causerLabel($this->admin()), 'text'], ['Cổng', Audit::PORTALS[$p['portal'] ?? ''] ?? ($p['portal'] ?? '—'), 'text'],
            ['Đối tượng', $r->subjectLabel(), 'text'], ['Mô tả', $r->description, 'text'], ['Nhóm nhật ký', $r->log_name, 'text'],
            $this->admin() ? ['IP', $p['ip'] ?? null, 'text'] : null, $this->admin() ? ['Trình duyệt', $p['ua'] ?? null, 'text'] : null,
            ['Route', $p['route'] ?? null, 'text'], ['Đường dẫn', isset($p['url']) ? (($p['method'] ?? '').' /'.ltrim($p['url'], '/')) : null, 'text'],
            ['Nguồn hệ thống', $p['source'] ?? null, 'text'], ['Mã lô', $p['batch'] ?? null, 'text'],
        ]));
    }

    public function detail(Model $r): array
    {
        $p = collect($r->properties?->toArray() ?? [])->except(['portal', 'ip', 'ua', 'route', 'method', 'url', 'batch', 'source'])->all();
        $sections = [['title' => 'Trường thay đổi (cũ → mới)', 'table' => ['columns' => [[0, 'Trường'], [1, 'Trước'], [2, 'Sau']], 'rows' => $r->changeRows()]]];
        if ($p) $sections[] = ['title' => 'Dữ liệu thêm', 'fields' => collect($p)->map(fn ($v, $k) => [\App\Portal\Labels::for((string) $k), $v, is_array($v) ? 'json' : 'text'])->values()->all()];
        if ($batch = $r->getProperty('batch')) {
            $same = ActivityLog::query()->where('properties->batch', $batch)->whereKeyNot($r->id)->latest('id')->limit(50)->get();
            if ($same->isNotEmpty()) $sections[] = ['title' => 'Cùng lần thao tác', 'table' => ['columns' => [['created_at', 'Lúc', 'datetime'], ['description', 'Mô tả'], ['x', 'Đối tượng', 'value' => fn ($a) => $a->subjectLabel()], ['y', 'Thay đổi', 'value' => fn ($a) => $a->summary() ?: '—']],
                'rows' => $same, 'limit' => 50, 'link' => fn ($a) => route('portal.crud.show', [$this->portal, $this->key, $a->id])]];
        }

        return $sections;
    }
}
