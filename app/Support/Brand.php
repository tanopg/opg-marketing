<?php

namespace App\Support;

/** Nhận diện của hệ thống: tên, màu — đọc config opg.site.*, opg.theme.* (.env) */
final class Brand
{
    /** Màu gốc trong resources/css/*.css — trùng thì không in đè (giữ đúng màu "dark" đã chỉnh tay) */
    private const DEFAULT_THEME = ['brand' => '#1070B6', 'cta' => '#F5B301', 'ink' => '#18181B', 'gold' => '#B47D0E'];

    public static function name(): string
    {
        return (string) config('opg.site.name');
    }

    /** <style> đè biến @theme của Tailwind (unlayered :root thắng @layer theme) — chỉ màu đã đổi */
    public static function css(): string
    {
        $vars = [];
        foreach (self::DEFAULT_THEME as $k => $def) {
            $v = strtoupper((string) config('opg.theme.'.$k, $def));
            if (! preg_match('/^#[0-9A-F]{6}$/', $v) || $v === $def) continue;
            $vars[] = "--color-$k: $v";
            if (in_array($k, ['brand', 'cta'], true)) $vars[] = "--color-$k-dark: color-mix(in oklab, $v 85%, black)";
            if ($k === 'ink') $vars[] = '--color-navy: '.$v;
        }

        return $vars ? '<style>:root{'.implode(';', $vars).'}</style>' : '';
    }
}
