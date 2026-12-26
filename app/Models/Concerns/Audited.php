<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Ghi nhật ký hoạt động cho model: tạo / sửa (chỉ trường đổi, cũ → mới) / xoá; cập nhật / xoá hàng loạt qua query builder
 * cũng được ghi (AuditedBuilder). Cột bí mật chỉ ghi "đã đổi"; cột nhịp (last_seen_at, synced_at, bộ đếm…) bỏ qua.
 * Model khai `public array $auditExcept = [...]` để bỏ thêm cột riêng.
 */
trait Audited
{
    use LogsActivity {
        attributesToBeLogged as protected spatieAttributesToBeLogged;
        buildChanges as protected spatieBuildChanges;
        shouldLogEvent as protected spatieShouldLogEvent;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontLogEmptyChanges()
            ->logExcept(Audit::excluded($this))
            ->dontLogIfAttributesChangedOnly(Audit::excluded($this))
            ->useLogName(Audit::syncing() ? 'sync' : null)
            ->setDescriptionForEvent(fn (string $e) => Audit::eventLabel($e).' '.mb_strtolower(Audit::modelLabel(static::class)));
    }

    /** Đang đồng bộ kết nối: chỉ model nghiệp vụ (activitylog.sync_models) được ghi */
    protected function shouldLogEvent(string $eventName): bool
    {
        return ! Audit::muted(static::class) && $this->spatieShouldLogEvent($eventName);
    }

    /** Bỏ cột bí mật khỏi giá trị ghi */
    public function attributesToBeLogged(): array
    {
        return array_values(array_filter($this->spatieAttributesToBeLogged(), fn ($k) => ! Audit::secret($this, $k)));
    }

    /** Thêm "đã đổi" cho cột bí mật bị sửa (không ghi giá trị) */
    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->spatieBuildChanges($processingEvent);
        if ($processingEvent === 'updated') {
            foreach (array_keys($this->getDirty()) as $k) {
                if (Audit::secret($this, $k) && ! in_array($k, ['remember_token'], true)) {
                    $changes['attributes'][$k] = '(đã đổi)';
                    $changes['old'][$k] = '••••';
                }
            }
        }

        return $changes;
    }

    /** Không đọc lại bản ghi từ DB sau khi lưu (giá trị trên model đã là giá trị mới) — bớt 1 truy vấn / lần ghi */
    protected function resolveModelForLogging(string $processingEvent): static
    {
        return $this;
    }

    /** Builder đánh dấu "lưu từ model" để cập nhật hàng loạt không ghi trùng */
    protected function setKeysForSaveQuery($query)
    {
        $query = parent::setKeysForSaveQuery($query);
        if ($query instanceof AuditedBuilder) $query->auditSkip = true;

        return $query;
    }

    public function newEloquentBuilder($query): Builder
    {
        return new AuditedBuilder($query);
    }
}
