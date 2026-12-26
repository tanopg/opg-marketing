<?php

namespace App\Jobs;

use App\Models\Hub\HubPost;
use App\Support\{Files, SafeUrl};
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Http, Storage};

/**
 * Content Hub: tải ảnh bìa + gallery bài về kho (SeaweedFS opg-public, hub/…) — link ảnh dịch vụ marketing là link ký chỉ sống tới hết ngày hôm sau
 * nên phải giữ bản của mình (port hub.images.service.ts). Mỗi lượt 50 bài, còn thì xếp lượt sau; tải lỗi ghi '' để không thử mãi.
 */
class MirrorHubImages implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const BATCH = 50;
    public const MAX_BYTES = 15 * 1024 * 1024;
    public int $timeout = 900;
    public int $uniqueFor = 900;

    public function handle(): void
    {
        $posts = HubPost::visible()->where(fn ($q) => $q->whereNull('thumbnail_local')->orWhere(fn ($w) => $w->whereNull('media_local')->whereNotNull('media')->where('media', '!=', '[]')))
            ->orderByDesc('id')->limit(self::BATCH)->get();
        foreach ($posts as $p) {
            $dir = 'hub/'.$p->platform.'/'.substr(sha1($p->external_id), 0, 16);
            if ($p->thumbnail_local === null) $p->thumbnail_local = $p->thumbnail_url ? (self::fetch($p->thumbnail_url, $dir.'/cover') ?? '') : '';
            if ($p->media_local === null && $p->media) {
                $p->media_local = array_map(fn ($u, $i) => self::fetch((string) $u, $dir.'/'.$i), $p->media, array_keys($p->media));
            } elseif ($p->media_local === null) {
                $p->media_local = [];
            }
            $p->saveQuietly();
        }
        if ($posts->count() === self::BATCH) self::dispatch()->delay(now()->addSeconds(5));
    }

    /** Tải 1 ảnh → link kho, null khi lỗi / không phải ảnh / quá lớn */
    public static function fetch(string $url, string $base): ?string
    {
        if (! SafeUrl::isPublic($url)) return null;
        try {
            $r = Http::timeout(30)->withHeaders(['User-Agent' => 'Mozilla/5.0 ContentHub'])->get($url);
        } catch (\Throwable) {
            return null;
        }
        $type = strtolower(strtok((string) $r->header('Content-Type'), ';'));
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif', 'image/heic' => 'heic'][$type] ?? null;
        if (! $r->successful() || ! $ext || strlen($r->body()) > self::MAX_BYTES) return null;
        $path = $base.'.'.$ext;

        return Storage::disk('public')->put($path, $r->body()) ? Files::url($path) : null;
    }
}
