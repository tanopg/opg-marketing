<?php

namespace App\Support\Hub;

use Illuminate\Support\Carbon;

/** Mention dịch vụ marketing (GET listening/projects/{p}/mentions, kind post) → dữ liệu bài Content Hub */
final class MentionMapper
{
    private const TYPES = ['video' => 'video', 'image' => 'photo', 'carousel' => 'album'];
    private const MAX_IMAGES = 20;

    public static function map(array $m): ?array
    {
        $id = (string) ($m['external_id'] ?? '');
        $url = (string) ($m['url'] ?? '');
        if ($id === '' || $url === '' || ($m['kind'] ?? null) !== 'post') return null;
        $images = array_slice(array_values(array_filter(array_map(fn ($x) => is_array($x) ? ($x['url'] ?? null) : null, (array) ($m['media'] ?? [])))), 0, self::MAX_IMAGES);
        $type = self::TYPES[$m['media_type'] ?? ''] ?? ($images ? (count($images) > 1 ? 'album' : 'photo') : 'text');
        $caption = $m['text'] ?? null;
        $tags = array_values(array_filter(array_map(fn ($t) => mb_strtolower(ltrim((string) $t, '#')), (array) ($m['hashtags'] ?? []))));
        try { $published = ! empty($m['published_at']) ? Carbon::parse($m['published_at'])->setTimezone(config('app.timezone')) : null; } catch (\Throwable) { $published = null; }

        return [
            'external_id' => mb_substr($id, 0, 191), 'url' => mb_substr($url, 0, 1000), 'media_type' => $type,
            'author' => isset($m['author_handle']) ? mb_substr(ltrim((string) $m['author_handle'], '@'), 0, 191) : null,
            'author_name' => isset($m['author_name']) ? mb_substr((string) $m['author_name'], 0, 191) : null,
            'caption' => $caption,
            'thumbnail_url' => ($m['thumbnail_url'] ?? null) ?: ($images[0] ?? null),
            'media' => $type === 'video' ? [] : $images, // video: ảnh bìa là ảnh đầu
            'duration' => (int) ($m['duration_seconds'] ?? 0) ?: null,
            'views' => (int) ($m['views'] ?? 0), 'likes' => (int) ($m['likes'] ?? 0), 'comments' => (int) ($m['comments'] ?? 0), 'shares' => (int) ($m['shares'] ?? 0),
            'hashtags' => $tags ?: Text::hashtags($caption),
            'published_at' => $published,
            'source_ref' => isset($m['source_id']) ? (string) $m['source_id'] : null,
            'raw' => $m,
        ];
    }
}
