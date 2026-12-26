<?php

namespace App\Support;

use Illuminate\Support\Facades\{File, Storage};

/**
 * Cầu nối đĩa local ↔ kho S3 (SeaweedFS, 14/12): code xử lý ảnh (GD, node) cần file thật trên máy. Disk local → dùng thẳng path();
 * disk S3 → tải về bộ đệm storage/app/file-cache rồi trả đường dẫn; kết quả ghi ra thư mục làm việc rồi đẩy ngược lên disk.
 */
final class Files
{
    public static function isLocal(string $disk = 'public'): bool
    {
        return config("filesystems.disks.$disk.driver") === 'local';
    }

    /**
     * Link công khai của file trên disk public: đĩa máy → "/storage/…" (như cũ); S3 → OPG_S3_PUBLIC_URL
     * (https://kho.example.com/bucket/…, dùng thẳng domain kho).
     */
    public static function url(string $path): string
    {
        $path = ltrim($path, '/');

        $base = rtrim((string) config('filesystems.disks.public.url'), '/');

        // cài trong thư mục con (vd /v2/storage) thì trả link đầy đủ, "/storage/…" sẽ trỏ sai chỗ
        return self::isLocal('public') && parse_url($base, PHP_URL_PATH) === '/storage' ? '/storage/'.$path : $base.'/'.$path;
    }

    /** Ngược lại: link ảnh nội bộ (/storage/…, APP_URL/storage/…, link kho S3) → đường dẫn trên disk public; link ngoài → null */
    public static function pathFromUrl(?string $url): ?string
    {
        $u = (string) strtok((string) $url, '?#');
        if ($u === '') return null;
        $app = rtrim((string) config('app.url'), '/');
        $prefixes = array_filter(['/storage/', $app.'/storage/', rtrim((string) config('filesystems.disks.public.url'), '/').'/'],
            fn ($p) => $p !== '/' && $p !== '');
        foreach (array_unique($prefixes) as $prefix) {
            if (str_starts_with($u, $prefix)) return rawurldecode(substr($u, strlen($prefix))) ?: null;
        }

        return null;
    }

    /** Khoá ổn định cho bộ đệm ảnh (thumb, depth): mọi dạng link của cùng 1 file → "/storage/…" */
    public static function canonical(string $url): string
    {
        $p = self::pathFromUrl($url);

        return $p !== null ? '/storage/'.$p : $url;
    }

    private static function cache(string $disk, string $path): string
    {
        return storage_path('app/file-cache/'.$disk.'/'.ltrim($path, '/'));
    }

    /** Đường dẫn file thật để đọc (S3: tải về bộ đệm, tải lại khi chưa có) — null nếu file không tồn tại */
    public static function localPath(string $disk, string $path): ?string
    {
        $path = ltrim($path, '/');
        if (self::isLocal($disk)) {
            $abs = Storage::disk($disk)->path($path);

            return is_file($abs) ? $abs : null;
        }
        $abs = self::cache($disk, $path);
        if (is_file($abs)) return $abs;
        $stream = Storage::disk($disk)->readStream($path);
        if (! $stream) return null;
        File::ensureDirectoryExists(dirname($abs));
        file_put_contents($abs, $stream);
        if (is_resource($stream)) fclose($stream);

        return $abs;
    }

    /** Thư mục / file để ghi kết quả: disk local → ghi thẳng; S3 → thư mục làm việc, xong gọi push() */
    public static function workPath(string $disk, string $path): string
    {
        return self::isLocal($disk) ? Storage::disk($disk)->path(ltrim($path, '/')) : self::cache($disk, $path);
    }

    /** Đẩy thư mục làm việc lên disk S3 (bỏ file đã có cùng dung lượng); disk local thì không cần */
    public static function push(string $disk, string $localDir, string $prefix): int
    {
        if (self::isLocal($disk) || ! is_dir($localDir)) return 0;
        $n = 0;
        foreach (File::allFiles($localDir) as $f) {
            $key = trim($prefix, '/').'/'.str_replace('\\', '/', $f->getRelativePathname());
            $s = Storage::disk($disk);
            if ($s->exists($key) && $s->size($key) === $f->getSize()) continue;
            $h = fopen($f->getPathname(), 'r');
            $s->put($key, $h);
            if (is_resource($h)) fclose($h);
            $n++;
        }

        return $n;
    }
}
