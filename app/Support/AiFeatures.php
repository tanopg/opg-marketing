<?php

namespace App\Support;

use App\Models\Company;

/**
 * AI dùng cho từng tính năng theo công ty: công ty chọn nhà cung cấp + model ở Cấu hình công ty (companies.settings, kế thừa công ty mẹ),
 * key lấy ở API key của công ty (CompanyKeys, kế thừa công ty mẹ → .env). Thêm tính năng AI mới: khai 1 dòng FEATURES.
 */
final class AiFeatures
{
    public const PROVIDERS = ['openai' => 'OpenAI (ChatGPT)', 'anthropic' => 'Claude (Anthropic)'];

    /** tính năng => [nhãn, khoá cấu hình ở companies.settings] */
    public const FEATURES = ['chat' => ['label' => 'Soạn nháp tin nhắn KOC', 'setting' => 'ai.chat_provider']];

    /** Giá trị cấu hình đặt gần nhất: công ty → công ty mẹ → … @return array{0: mixed, 1: ?string} [giá trị, tên công ty đặt] */
    public static function setting(string $key, ?Company $company): array
    {
        foreach ($company ? $company->lineage() : [] as $c) {
            $v = ((array) ($c->settings ?? []))[$key] ?? null;
            if ($v !== null && $v !== '') return [$v, $c->name];
        }

        return [null, null];
    }

    /**
     * AI hiệu lực của 1 tính năng ở 1 công ty.
     *
     * @return array{feature:string, provider:string, chosen:string, model:string, key:?string, base_url:string, key_source:string, provider_source:?string, ok:bool}
     */
    public static function for(string $feature, ?Company $company = null): array
    {
        $company ??= Company::whereNull('parent_id')->orderBy('id')->first();
        [$chosen, $src] = self::setting(self::FEATURES[$feature]['setting'], $company);
        $p = isset(self::PROVIDERS[$chosen]) ? $chosen : 'openai';
        $k = CompanyKeys::resolve($p, $company);

        return ['feature' => $feature, 'provider' => $p, 'chosen' => $p, 'model' => (string) (self::setting('ai.'.$p.'_model', $company)[0] ?: config('integrations.'.$p.'.model')), 'key' => $k['key'],
            'base_url' => rtrim((string) ($k['base_url'] ?: config('integrations.'.$p.'.base_url')), '/'),
            'key_source' => $k['source'] === 'company' ? 'key riêng' : ($k['source'] === 'parent' ? 'key công ty mẹ '.$k['company']->name : ($k['source'] === 'platform' ? 'key chung (.env)' : 'chưa có key')),
            'provider_source' => $src, 'ok' => (bool) $k['key']];
    }
}
