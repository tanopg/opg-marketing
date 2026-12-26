<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Collection;

/**
 * công ty trong cây công ty mẹ / công ty con (mẹ → các công ty con).
 * Cấu hình đặt ở công ty (settings) áp cho mọi công ty con và gian hàng bên dưới chưa đặt riêng — xem App\Support\StoreSettings.
 */
class Company extends Model
{
    use Concerns\Audited; // mọi thay đổi quan trọng đều ghi nhật ký
    protected $fillable = ['parent_id', 'code', 'name', 'legal_name', 'tax_code', 'address', 'settings', 'is_active'];

    protected $casts = ['settings' => 'array', 'is_active' => 'bool'];

    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }

    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id'); }

    public function stores(): HasMany { return $this->hasMany(Store::class); }

    /** Chính nó rồi lần lên các công ty mẹ (gần → xa); chặn vòng lặp nếu dữ liệu sai */
    public function lineage(): Collection
    {
        $out = collect();
        for ($c = $this; $c && ! $out->contains('id', $c->id) && $out->count() < 10; $c = $c->parent) $out->push($c);

        return $out;
    }

    /** id của chính nó và mọi công ty con cháu */
    public function descendantIds(): array
    {
        $ids = [$this->id];
        $level = [$this->id];
        while ($level && count($ids) < 1000) {
            $level = self::whereIn('parent_id', $level)->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = array_merge($ids, $level);
        }

        return $ids;
    }

    /** Tên kèm đường cây: "Công ty mẹ › Công ty con" */
    public function path(): string { return $this->lineage()->reverse()->pluck('name')->join(' › '); }

    /** Đặt công ty mẹ không được tạo vòng (mẹ không được là chính nó / con cháu của nó) */
    public function canHaveParent(?int $parentId): bool { return ! $parentId || ! $this->exists || ! in_array($parentId, $this->descendantIds(), true); }
}
