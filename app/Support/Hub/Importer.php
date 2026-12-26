<?php

namespace App\Support\Hub;

use App\Models\Hub\HubPost;

/** Lưu bài đã map: upsert theo (kênh, id ngoài), lọc liên quan, dò brand; ảnh đổi link thì tải lại (port hub.importer.ts) */
final class Importer
{
    public const EMPTY = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'excluded' => 0, 'failed' => 0];

    private RelevanceFilter $filter;

    public function __construct(?RelevanceFilter $filter = null)
    {
        $this->filter = $filter ?? RelevanceFilter::forBrands();
    }

    /** @param list<array> $posts kết quả MentionMapper::map */
    public function save(string $platform, array $posts, ?int $brandId = null, array $stats = self::EMPTY): array
    {
        foreach ($posts as $d) {
            try {
                $row = HubPost::firstOrNew(['platform' => $platform, 'external_id' => $d['external_id']]);
                $check = ['platform' => $platform, 'excluded_reason' => $row->exists ? $row->excluded_reason : null] + $d;
                $reason = $this->filter->reason($check);
                $existed = $row->exists;
                if ($existed && $row->thumbnail_url !== $d['thumbnail_url']) $row->thumbnail_local = null;
                if ($existed && json_encode($row->media) !== json_encode($d['media'])) $row->media_local = null;
                $row->fill(array_merge(collect($d)->except(['source_ref'])->all(), [
                    'brand_id' => $this->filter->brandId($check) ?? $brandId ?? $row->brand_id,
                    'hashtags_text' => $d['hashtags'] ? mb_substr(','.implode(',', $d['hashtags']).',', 0, 2000) : null,
                    'excluded_reason' => $reason,
                    'source_ref' => $d['source_ref'] ?? $row->source_ref,
                ]))->save();
                $reason ? $stats['excluded']++ : $stats[$existed ? 'updated' : 'created']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                report($e);
            }
        }

        return $stats;
    }

    /** Chạy lại bộ lọc cho mọi bài (đổi từ khoá / brand) — @return array{shown:int, hidden:int} */
    public function refilter(): array
    {
        $shown = $hidden = 0;
        HubPost::query()->orderBy('id')->select(['id', 'platform', 'author', 'author_name', 'caption', 'hashtags', 'excluded_reason', 'brand_id'])
            ->chunkById(500, function ($rows) use (&$shown, &$hidden) {
                foreach ($rows as $p) {
                    $a = $p->only(['platform', 'author', 'author_name', 'caption', 'hashtags', 'excluded_reason']);
                    $reason = $this->filter->reason($a);
                    $brand = $this->filter->brandId($a) ?? $p->brand_id;
                    if ($reason !== $p->excluded_reason || $brand !== $p->brand_id) HubPost::whereKey($p->id)->update(['excluded_reason' => $reason, 'brand_id' => $brand]);
                    $reason ? $hidden++ : $shown++;
                }
            });

        return ['shown' => $shown, 'hidden' => $hidden];
    }
}
