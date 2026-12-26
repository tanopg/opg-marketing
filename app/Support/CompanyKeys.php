<?php

namespace App\Support;

use App\Models\{Company, CompanyApiKey, User};

/**
 * API key theo công ty: tìm key ở công ty → công ty mẹ → … → key chung (.env). Công ty con chưa gắn dùng của công ty mẹ.
 */
final class CompanyKeys
{
    public const PROVIDERS = [
        'openai' => ['label' => 'OpenAI (soạn nháp tin nhắn KOC)', 'env' => 'integrations.openai.key', 'env_url' => 'integrations.openai.base_url',
            'help' => 'Key OpenAI (platform.openai.com › API keys). Dùng khi công ty chọn AI là OpenAI.'],
        'anthropic' => ['label' => 'Anthropic Claude (soạn nháp tin nhắn KOC)', 'env' => 'integrations.anthropic.key', 'env_url' => 'integrations.anthropic.base_url',
            'help' => 'Key Claude (console.anthropic.com). Dùng khi công ty chọn AI là Claude.'],
    ];

    /** Mọi key của công ty + các đời công ty mẹ trong 1 truy vấn */
    public static function lineageKeys(?Company $company): \Illuminate\Support\Collection
    {
        return $company ? CompanyApiKey::whereIn('company_id', $company->lineage()->pluck('id'))->get() : collect();
    }

    /** @return array{key:?string, base_url:?string, source:string, company:?Company} source: company | parent | platform | none; $keys = lineageKeys() nạp sẵn */
    public static function resolve(string $provider, ?Company $company, ?\Illuminate\Support\Collection $keys = null): array
    {
        foreach ($company ? $company->lineage() : [] as $i => $c) {
            $row = $keys ? $keys->first(fn ($k) => (int) $k->company_id === (int) $c->id && $k->provider === $provider) : CompanyApiKey::where('company_id', $c->id)->where('provider', $provider)->first();
            if ($row && $row->secret) return ['key' => $row->secret, 'base_url' => $row->base_url, 'source' => $i === 0 ? 'company' : 'parent', 'company' => $c];
        }
        $env = (string) config(self::PROVIDERS[$provider]['env'] ?? '');

        return $env !== '' ? ['key' => $env, 'base_url' => null, 'source' => 'platform', 'company' => null] : ['key' => null, 'base_url' => null, 'source' => 'none', 'company' => null];
    }

    public static function set(Company $c, string $provider, string $secret, ?string $baseUrl, ?User $by): CompanyApiKey
    {
        $secret = trim($secret);

        return CompanyApiKey::updateOrCreate(['company_id' => $c->id, 'provider' => $provider],
            ['secret' => $secret, 'base_url' => ($baseUrl ?? '') ?: null, 'hint' => '…'.substr($secret, -4), 'updated_by' => $by?->id]);
    }

    public static function forget(Company $c, string $provider): void
    {
        CompanyApiKey::where('company_id', $c->id)->where('provider', $provider)->first()?->delete();
    }

    /** Mô tả nguồn key để hiện trên màn hình */
    public static function describe(string $provider, ?Company $c, ?\Illuminate\Support\Collection $keys = null): string
    {
        $r = self::resolve($provider, $c, $keys);

        return match ($r['source']) {
            'company' => 'Key riêng của công ty', 'parent' => 'Dùng key của công ty mẹ '.$r['company']->name,
            'platform' => 'Dùng key chung (.env)', default => 'Chưa có key',
        };
    }
}
