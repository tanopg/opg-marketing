<?php

namespace App\Support\Hub;

/** Chỉ giữ hashtag thời trang / của brand để hiển thị (chip + tag dưới bài); bỏ tag kéo reach (#fyp, #xuhuong…) — port hashtag.filter.ts */
final class HashtagFilter
{
    private array $brand;
    private array $contains;
    private array $prefixes;
    private array $blocked;

    public function __construct(array $brandTerms = [])
    {
        $cfg = config('hub.tag_filter');
        $norm = fn (array $items) => array_values(array_unique(array_filter(array_map([Text::class, 'tagKey'], $items))));
        $this->brand = $norm(array_merge((array) config('hub.filter.keywords'), $brandTerms));
        $this->contains = $norm((array) $cfg['contains']);
        $this->prefixes = $norm((array) $cfg['prefixes']);
        $this->blocked = $norm((array) $cfg['blocked']);
    }

    public static function forBrands(): self
    {
        return new self(\App\Models\Hub\HubBrand::where('is_active', true)->get()->flatMap(fn ($b) => array_merge((array) $b->hashtags, (array) $b->keywords))->all());
    }

    public function keep(string $tag): bool
    {
        $k = Text::tagKey($tag);
        if ($k === '') return false;
        foreach ($this->brand as $b) if (str_contains($k, $b)) return true;
        if (! config('hub.tag_filter.enabled')) return true;
        if (in_array($k, $this->blocked, true)) return false;
        foreach ($this->contains as $c) if (str_contains($k, $c)) return true;
        foreach ($this->prefixes as $p) if (str_starts_with($k, $p)) return true;

        return false;
    }

    public function filter(?array $tags): array
    {
        return array_values(array_filter((array) $tags, fn ($t) => $this->keep((string) $t)));
    }
}
