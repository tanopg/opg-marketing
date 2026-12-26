<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Hỗ trợ trang chủ 3 cổng: chuỗi số theo ngày, % thay đổi, sparkline / biểu đồ vùng SVG, rút gọn tiền */
class DashboardStats
{
    public const TTL = 300; // giây — cache tổng hợp nặng 5 phút

    public const PRESETS = ['today' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày', '90' => '90 ngày', 'month' => 'Tháng này', 'custom' => 'Tuỳ chọn'];

    /** Kỳ xem của trang chủ admin / seller: ?range=today|7|30|90|month|custom (&from=&to=) — link cũ chỉ có from/to coi là tuỳ chọn; tối đa $max ngày */
    public static function range(\Illuminate\Http\Request $r, int $max = 366): array
    {
        $preset = (string) $r->query('range', $r->filled('from') ? 'custom' : '30');
        if (! isset(self::PRESETS[$preset])) $preset = '30';
        $to = today()->endOfDay();
        $from = match ($preset) {
            'today' => today(), '7' => today()->subDays(6), '90' => today()->subDays(89), 'month' => today()->startOfMonth(),
            'custom' => $r->date('from') ?? today()->subDays(29), default => today()->subDays(29),
        };
        if ($preset === 'custom') {
            $to = ($r->date('to') ?? today())->endOfDay();
            if ($from->gt($to)) [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            if ($from->diffInDays($to) > $max) $from = $to->copy()->subDays($max - 1)->startOfDay();
        }

        return [$from->startOfDay(), $to, $preset];
    }

    /** Nhãn kỳ: "30 ngày (17/11 – 15/12)" */
    public static function rangeLabel(CarbonInterface $from, CarbonInterface $to, string $preset): string
    {
        $span = $from->format('d/m').($from->isSameDay($to) ? '' : ' – '.$to->format('d/m'));

        return $preset === 'custom' ? $span : self::PRESETS[$preset].' ('.$span.')';
    }

    /** Danh sách ngày [from..to] (Carbon đầu ngày) */
    public static function days(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $n = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());

        return collect(range($n, 0))->map(fn ($d) => $to->copy()->startOfDay()->subDays($d));
    }

    /** Gom theo ngày: $expr là biểu thức SQL (vd 'count(*)', 'sum(total)') → mảng số theo $days */
    public static function daily(Builder $q, Collection $days, string $expr = 'count(*)', string $col = 'created_at'): array
    {
        $table = $q->getModel()->getTable();
        $rows = (clone $q)->whereBetween("$table.$col", [$days->first()->copy()->startOfDay(), $days->last()->copy()->endOfDay()])
            ->selectRaw("date($table.$col) as d, $expr as v")->groupByRaw("date($table.$col)")->pluck('v', 'd');

        return $days->map(fn ($d) => (float) ($rows[$d->format('Y-m-d')] ?? 0))->all();
    }

    /** % thay đổi so với kỳ trước; null khi kỳ trước = 0 */
    public static function delta(float|int $now, float|int $prev): ?float
    {
        if (! $prev) return $now ? null : 0.0;

        return round(($now - $prev) * 100 / abs($prev), 1);
    }

    /** Tiền rút gọn: 68,4 tr · 1,2 tỷ · 950 k */
    public static function short(float|int|null $v): string
    {
        $v = (float) $v;
        $a = abs($v);
        if ($a >= 1e9) return self::num($v / 1e9).' tỷ';
        if ($a >= 1e6) return self::num($v / 1e6).' tr';
        if ($a >= 1e3) return self::num($v / 1e3).' k';

        return number_format($v, 0, ',', '.').' đ';
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
    }

    /** points cho <polyline> sparkline trong khung $w × $h */
    public static function spark(array $vals, int $w = 80, int $h = 28): string
    {
        $vals = array_values($vals);
        $n = count($vals);
        if ($n < 2) $vals = [0, $vals[0] ?? 0];
        $n = count($vals);
        $mx = max($vals);
        $mn = min($vals);

        return collect($vals)->map(fn ($v, $i) => round($i / ($n - 1) * $w, 1).','.round($h - 2 - ($v - $mn) / (($mx - $mn) ?: 1) * ($h - 4), 1))->join(' ');
    }

    /** Dữ liệu biểu đồ vùng: điểm trong khung 1000×300, trục y "đẹp" */
    public static function area(array $vals, int $w = 1000, int $h = 300): array
    {
        $vals = array_values($vals);
        $n = max(2, count($vals));
        $max = self::niceMax(max($vals ?: [0]));
        $pts = collect($vals)->map(fn ($v, $i) => [round($i / ($n - 1) * $w, 1), round($h - ($v / $max) * $h, 1)]);
        $line = $pts->map(fn ($p) => $p[0].','.$p[1])->join(' ');

        return ['line' => $line, 'fill' => "0,$h $line $w,$h", 'max' => $max, 'ticks' => [$max, $max * 2 / 3, $max / 3, 0],
            'last' => $pts->last(), 'n' => count($vals)];
    }

    /** Đỉnh trục y = 3 × bước "đẹp" (1 · 2 · 2,5 · 5 × 10ⁿ) để 3 vạch chia tròn số */
    private static function niceMax(float $v): float
    {
        if ($v <= 0) return 3;
        $step = $v * 1.05 / 3;
        $p = 10 ** floor(log10($step));
        foreach ([1, 2, 2.5, 5, 10] as $m) if ($m * $p >= $step) return 3 * $m * $p;

        return 30 * $p;
    }
}
