<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder của model có nhật ký: `Model::where(...)->update([...])` / `->delete()` không bắn model event nên ghi ở đây —
 * đọc giá trị cũ các cột bị đổi (≤ activitylog.mass_detail_limit dòng) rồi ghi 1 dòng nhật ký / bản ghi; nhiều hơn thì 1 dòng tóm tắt.
 * Lưu / xoá từ model (save(), delete()) đánh dấu auditSkip để không ghi trùng với model event.
 */
class AuditedBuilder extends Builder
{
    public bool $auditSkip = false;

    public function update(array $values)
    {
        if ($this->auditSkip || ! Audit::enabled() || Audit::muted($this->getModel()::class)) return parent::update($values);
        $model = $this->getModel();
        $cols = array_values(array_filter(array_keys($values), fn ($k) => is_string($k) && ! str_contains($k, '.') && ! str_contains($k, '->') && Audit::loggable($model, $k)));
        $secret = array_values(array_filter(array_keys($values), fn ($k) => is_string($k) && Audit::secret($model, $k)));
        if (! $cols && ! $secret) return parent::update($values);

        $limit = (int) config('activitylog.mass_detail_limit', 200);
        $key = $model->getKeyName();
        $before = (clone $this)->toBase()->limit($limit + 1)->get(array_merge([$model->qualifyColumn($key)], array_map(fn ($c) => $model->qualifyColumn($c), $cols)));
        $n = parent::update($values);
        if (! $n || $before->isEmpty()) return $n;

        $new = collect($cols)->mapWithKeys(fn ($c) => [$c => Audit::value($values[$c])])->all();
        if ($before->count() > $limit) {
            Audit::log('Cập nhật hàng loạt '.$n.' '.mb_strtolower(Audit::modelLabel($model::class)), null, [], $new + array_fill_keys($secret, '(đã đổi)'), 'bulk',
                props: ['model' => $model::class, 'count' => $n, 'ids' => $before->take($limit)->pluck($key)->all()]);

            return $n;
        }
        foreach ($before as $row) {
            $old = [];
            $chg = [];
            foreach ($cols as $c) {
                $o = $row->{$c} ?? null;
                $nv = is_bool($new[$c]) ? (int) $new[$c] : $new[$c];
                if (($o === null) === ($nv === null) && (is_scalar($nv) || $nv === null) && (string) $o === (string) $nv) continue; // không đổi
                $old[$c] = $o;
                $chg[$c] = $new[$c];
            }
            foreach ($secret as $c) {
                $old[$c] = '••••';
                $chg[$c] = '(đã đổi)';
            }
            if (! $chg) continue;
            $subject = $model->newInstance([], true);
            $subject->setRawAttributes([$key => $row->{$key}], true);
            Audit::log(Audit::eventLabel('updated').' '.mb_strtolower(Audit::modelLabel($model::class)), $subject, $old, $chg, 'updated', props: ['mass' => true]);
        }

        return $n;
    }

    public function delete()
    {
        if ($this->auditSkip || isset($this->onDelete) || ! Audit::enabled() || Audit::muted($this->getModel()::class)) return parent::delete();
        $model = $this->getModel();
        $limit = (int) config('activitylog.mass_detail_limit', 200);
        $before = (clone $this)->toBase()->limit($limit + 1)->get([$model->qualifyColumn('*')]);
        $n = parent::delete();
        if (! $n || $before->isEmpty()) return $n;
        $label = mb_strtolower(Audit::modelLabel($model::class));
        if ($before->count() > $limit) {
            Audit::log('Xoá hàng loạt '.$n.' '.$label, null, event: 'bulk', props: ['model' => $model::class, 'count' => $n, 'ids' => $before->take($limit)->pluck($model->getKeyName())->all()]);

            return $n;
        }
        foreach ($before as $row) {
            $attrs = (array) $row;
            $subject = $model->newInstance([], true);
            $subject->setRawAttributes($attrs, true);
            $old = collect($attrs)->filter(fn ($v, $k) => Audit::loggable($model, $k))->all();
            Audit::log(Audit::eventLabel('deleted').' '.$label, $subject, $old, [], 'deleted', props: ['mass' => true]);
        }

        return $n;
    }
}
