<?php

namespace App\Portal\Resources;

use App\Models\AiUsageLog;
use App\Portal\Resource;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\DB;

/** Thống kê dùng AI: soạn nháp tin nhắn KOC (USD ước tính theo đơn giá .env ANTHROPIC_PRICE_* / OPENAI_PRICE_*) */
class AdminAiUsage extends Resource
{
    public string $title = 'Thống Kê Dùng AI';
    public string $singular = 'lượt dùng AI';
    public string $model = AiUsageLog::class;
    public bool $canCreate = false;
    public bool $canEdit = false;
    public bool $canDelete = false;
    public array $with = ['user'];

    public function stats(): array
    {
        $sum = function (string $feature, string $label, string $color) {
            $q = AiUsageLog::where('feature', $feature);
            $m = (clone $q)->where('created_at', '>=', now()->startOfMonth());

            return [$label, '$'.number_format((float) (clone $m)->sum('cost_usd'), 2), $color, number_format((clone $m)->count(), 0, ',', '.').' lượt · '
                .number_format((int) (clone $m)->sum(DB::raw('input_tokens + output_tokens')), 0, ',', '.').' token · tổng từ trước $'.number_format((float) $q->sum('cost_usd'), 2)];
        };

        return [$sum('kol_draft', 'Soạn nháp tin nhắn tháng này', 'border-t-[#7A5AF8]')];
    }

    public function tabs(): array
    {
        return ['draft' => ['Soạn nháp tin nhắn', fn ($q) => $q->where('feature', 'kol_draft')]];
    }

    public function columns(): array
    {
        return [['created_at', 'Lúc', 'datetime'], ['feature', 'Tính năng', 'badge', 'map' => AiUsageLog::FEATURES],
            ['mode', 'Kết quả', 'badge', 'map' => AiUsageLog::MODES, 'colors' => ['llm' => 'success', 'error' => 'danger']],
            ['model', 'Model', 'text', 'class' => 'font-mono text-[12px]'],
            ['input_tokens', 'Token vào'], ['output_tokens', 'Token ra'], ['cache_read_tokens', 'Đọc cache'],
            ['total', 'Tổng token', 'text', 'sortable' => false, 'filterable' => false, 'class' => 'font-semibold', 'value' => fn ($r) => number_format($r->total_tokens, 0, ',', '.')],
            ['cost_usd', 'Chi phí (USD)', 'text', 'value' => fn ($r) => $r->cost_usd !== null ? '$'.number_format($r->cost_usd, 5) : '—'],
            ['user.name', 'Người dùng']];
    }

    public function filters(): array
    {
        return [['key' => 'feature', 'label' => 'Tính năng', 'type' => 'select', 'options' => AiUsageLog::FEATURES],
            ['key' => 'mode', 'label' => 'Kết quả', 'type' => 'select', 'options' => AiUsageLog::MODES],
            ['key' => 'at', 'label' => 'Ngày', 'type' => 'date_range', 'column' => 'created_at']];
    }

    /** Bảng theo ngày (30 ngày) ở chi tiết 1 dòng bất kỳ — xem nhanh xu hướng */
    public function detail(Model $r): array
    {
        $days = AiUsageLog::where('feature', $r->feature)->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('date(created_at) d, count(*) n, sum(input_tokens) i, sum(output_tokens) o, sum(cache_read_tokens) cr, sum(cache_write_tokens) cw, sum(cost_usd) c')
            ->groupByRaw('date(created_at)')->orderByRaw('date(created_at) desc')->get();

        return [
            ['title' => 'Lượt dùng', 'fields' => [['Lúc', $r->created_at?->format('d/m/Y H:i:s')], ['Tính năng', AiUsageLog::FEATURES[$r->feature] ?? $r->feature],
                ['Kết quả', AiUsageLog::MODES[$r->mode] ?? $r->mode], ['Model', $r->model], ['Token vào / ra', $r->input_tokens.' / '.$r->output_tokens],
                ['Đọc / ghi cache', $r->cache_read_tokens.' / '.$r->cache_write_tokens], ['Chi phí ước tính', $r->cost_usd !== null ? '$'.number_format($r->cost_usd, 5) : '—'],
                ['Người dùng', $r->user?->name]]],
            ['title' => (AiUsageLog::FEATURES[$r->feature] ?? $r->feature).' — 30 ngày gần nhất', 'table' => ['rows' => $days, 'columns' => [['d', 'Ngày'], ['n', 'Lượt'], ['i', 'Token vào'], ['o', 'Token ra'], ['cr', 'Đọc cache'],
                ['c', 'Chi phí (USD)', 'text', 'value' => fn ($x) => $x->c !== null ? '$'.number_format((float) $x->c, 4) : '—']]]],
        ];
    }
}
