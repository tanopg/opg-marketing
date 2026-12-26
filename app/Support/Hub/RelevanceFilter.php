<?php

namespace App\Support\Hub;

/**
 * Bài crawl có thuộc Content Hub không, và của brand nào (port relevance.filter.ts). Tìm theo hashtag trên TikTok / IG trả cả bài
 * không mang tag → giữ bài khi tác giả / tên / caption / hashtag nhắc 1 từ khoá brand, hoặc tác giả / kênh tin cậy.
 */
final class RelevanceFilter
{
    public const MANUAL = 'manual';

    private array $keywords;
    private array $trusted;
    private array $blocked;
    /** @var list<array{id:int, keywords:list<string>}> */
    private array $brands;

    public function __construct(array $brands)
    {
        $cfg = config('hub.filter');
        $this->keywords = array_values(array_filter(array_map([Text::class, 'keyword'], (array) $cfg['keywords'])));
        $this->trusted = array_map([Text::class, 'keyword'], (array) $cfg['trusted_authors']);
        $this->blocked = array_map([Text::class, 'keyword'], (array) $cfg['blocked_authors']);
        $this->brands = array_map(fn ($b) => ['id' => $b['id'], 'keywords' => array_values(array_filter(array_map([Text::class, 'keyword'], $b['keywords'])))], $brands);
    }

    public static function forBrands(): self
    {
        return new self(\App\Models\Hub\HubBrand::where('is_active', true)->get()->map(fn ($b) => ['id' => $b->id, 'keywords' => $b->terms()])->all());
    }

    /** null = hiện; không thì lý do ẩn */
    public function reason(array $post): ?string
    {
        if (($post['excluded_reason'] ?? null) === self::MANUAL) return self::MANUAL; // ẩn tay không tự bỏ
        $author = Text::keyword($post['author'] ?? '');
        if ($author !== '' && in_array($author, $this->blocked, true)) return 'blocked_author';
        if (in_array($post['platform'] ?? '', (array) config('hub.filter.trusted_platforms'), true) || ($author !== '' && in_array($author, $this->trusted, true))) return null;
        if (! config('hub.filter.enabled') || (! $this->keywords && ! $this->brands)) return null;
        $hay = $this->haystack($post);
        if ($this->matches($hay, $this->keywords)) return null;
        foreach ($this->brands as $b) if ($this->matches($hay, $b['keywords'])) return null;

        return 'no_keyword';
    }

    public function brandId(array $post): ?int
    {
        $hay = $this->haystack($post);
        foreach ($this->brands as $b) if ($this->matches($hay, $b['keywords'])) return $b['id'];

        return null;
    }

    private function haystack(array $p): string
    {
        return Text::keyword(implode(' ', array_filter([$p['author'] ?? null, $p['author_name'] ?? null, $p['caption'] ?? null, implode(' ', (array) ($p['hashtags'] ?? []))])));
    }

    private function matches(string $hay, array $keywords): bool
    {
        foreach ($keywords as $k) if ($k !== '' && str_contains($hay, $k)) return true;

        return false;
    }
}
