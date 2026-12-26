<?php

namespace App\Support;

use App\Models\AiUsageLog;

/**
 * Ghi thống kê dùng AI — không bao giờ làm hỏng việc chính (lỗi ghi thì bỏ qua). Chi phí USD ước tính theo đơn giá
 * cấu hình `integrations.anthropic.price` (USD / 1 triệu token, .env ANTHROPIC_PRICE_*); chưa đặt giá thì để trống.
 */
final class AiUsage
{
    /** 1 lượt gọi AI chữ (vd soạn nháp tin nhắn KOC) */
    public static function call(string $feature, string $model, array $usage, ?int $subjectId = null, string $provider = 'anthropic'): void
    {
        rescue(function () use ($feature, $model, $usage, $subjectId, $provider) {
            [$in, $out, $cr, $cw] = [(int) ($usage['input_tokens'] ?? 0), (int) ($usage['output_tokens'] ?? 0), (int) ($usage['cache_read_input_tokens'] ?? 0), (int) ($usage['cache_creation_input_tokens'] ?? 0)];
            AiUsageLog::create(['feature' => $feature, 'provider' => $provider, 'model' => $model, 'mode' => 'llm', 'input_tokens' => $in, 'output_tokens' => $out,
                'cache_read_tokens' => $cr, 'cache_write_tokens' => $cw, 'cost_usd' => $provider === 'openai' ? self::openaiCost($in, $out, $cr) : self::claudeCost($in, $out, $cr, $cw), 'subject_id' => $subjectId,
                'user_id' => auth()->id(), 'created_at' => now()]);
        }, null, false);
    }

    /** OpenAI: đơn giá .env OPENAI_PRICE_* (USD / 1 triệu token); token cache tính 25% giá vào; thiếu giá → null */
    public static function openaiCost(int $in, int $out, int $cached): ?float
    {
        $pi = str_replace(',', '.', (string) config('integrations.openai.price.input'));
        $po = str_replace(',', '.', (string) config('integrations.openai.price.output'));
        if (! is_numeric($pi) || ! is_numeric($po)) return null;

        return round(($in * (float) $pi + $cached * (float) $pi * 0.25 + $out * (float) $po) / 1_000_000, 6);
    }

    /** USD theo đơn giá / 1 triệu token; thiếu giá vào hoặc ra → null (không đoán) */
    public static function claudeCost(int $in, int $out, int $cacheRead, int $cacheWrite): ?float
    {
        $p = config('integrations.anthropic.price', []);
        if (! is_numeric($p['input'] ?? null) || ! is_numeric($p['output'] ?? null)) return null;
        $cr = is_numeric($p['cache_read'] ?? null) ? (float) $p['cache_read'] : (float) $p['input'] * 0.1;
        $cw = is_numeric($p['cache_write'] ?? null) ? (float) $p['cache_write'] : (float) $p['input'] * 1.25;

        return round(($in * (float) $p['input'] + $out * (float) $p['output'] + $cacheRead * $cr + $cacheWrite * $cw) / 1_000_000, 6);
    }
}
