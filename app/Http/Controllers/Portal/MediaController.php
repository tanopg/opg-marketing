<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\{Audit, Files};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Media: xem / quản lý toàn bộ file trên kho (đĩa máy hoặc S3). Duyệt theo thư mục, lọc ảnh / video / audio, tìm tên, tải lên, copy link, xoá. */
class MediaController extends Controller
{
    public const SOURCES = ['opg' => ['public', 'Kho file', true]];
    private const TYPES = ['image' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'svg', 'heic', 'jfif'], 'video' => ['mp4', 'mov', 'webm', 'm4v'], 'audio' => ['mp3', 'wav', 'm4a', 'aac', 'ogg'], 'doc' => ['pdf', 'xlsx', 'csv', 'docx', 'zip', 'json', 'txt']];
    public const SHORTCUTS = ['' => 'Tất cả', 'hub' => 'Content Hub', 'uploads' => 'Tải lên'];

    public const SORTS = ['newest' => 'Mới nhất', 'oldest' => 'Cũ nhất', 'name' => 'Tên A → Z', 'name_desc' => 'Tên Z → A', 'size' => 'Dung lượng lớn', 'size_asc' => 'Dung lượng nhỏ'];

    public static function type(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        foreach (self::TYPES as $t => $exts) if (in_array($ext, $exts, true)) return $t;

        return 'other';
    }

    public function index(Request $request)
    {
        $src = isset(self::SOURCES[$request->query('src')]) ? $request->query('src') : 'opg';
        [$disk, , $writable] = self::SOURCES[$src];
        $path = trim(str_replace('..', '', (string) $request->query('path', '')), '/');
        $type = isset(self::TYPES[$request->query('type')]) ? $request->query('type') : null;
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $s = Storage::disk($disk);
        $error = null;
        $sizes = $mtimes = [];
        $sort = isset(self::SORTS[$request->query('sort')]) ? $request->query('sort') : 'newest';
        try {
            $flat = $request->boolean('flat');
            // 1 lần liệt kê kho (có sẵn dung lượng) — không hỏi từng file
            $listing = collect($s->listContents($path, $flat)->toArray());
            $dirs = $flat ? collect() : $listing->filter(fn ($x) => $x->isDir())->map(fn ($x) => $x->path())->sort()->values();
            $listing->filter(fn ($x) => $x->isFile())->each(function ($x) use (&$sizes, &$mtimes) { $sizes[$x->path()] = $x->fileSize(); $mtimes[$x->path()] = $x->lastModified(); });
            $files = collect(array_keys($sizes))->reject(fn ($f) => str_ends_with($f, '/'))
                ->filter(fn ($f) => (! $type || self::type($f) === $type) && ($q === '' || str_contains(mb_strtolower(basename($f)), $q)));
            $files = match ($sort) {
                'oldest' => $files->sortBy(fn ($f) => $mtimes[$f] ?? 0), 'name' => $files->sortBy(fn ($f) => mb_strtolower(basename($f)), SORT_NATURAL),
                'name_desc' => $files->sortByDesc(fn ($f) => mb_strtolower(basename($f)), SORT_NATURAL), 'size' => $files->sortByDesc(fn ($f) => $sizes[$f] ?? 0),
                'size_asc' => $files->sortBy(fn ($f) => $sizes[$f] ?? 0), default => $files->sortByDesc(fn ($f) => $mtimes[$f] ?? 0),
            };
            $files = $files->values();
        } catch (\Throwable $e) {
            [$dirs, $files, $error] = [collect(), collect(), $e->getMessage()];
        }
        $per = 120;
        $page = max(1, $request->integer('page', 1));
        $items = $files->forPage($page, $per)->map(fn ($f) => ['mtime' => $mtimes[$f] ?? null, 'path' => $f, 'name' => basename($f), 'type' => self::type($f), 'size' => $sizes[$f] ?? null,
            'url' => $disk === 'public' ? url(Files::url($f)) : $s->url($f)])->values();

        return view('portal.media', ['sort' => $sort, 'src' => $src, 'flat' => $request->boolean('flat'), 'writable' => $writable, 'path' => $path, 'dirs' => $dirs, 'items' => $items, 'total' => $files->count(),
            'page' => $page, 'pages' => (int) ceil($files->count() / $per), 'type' => $type, 'q' => $q, 'error' => $error]);
    }

    public function upload(Request $request)
    {
        $d = $request->validate(['path' => 'nullable|string|max:300', 'files' => 'required|array|max:50', 'files.*' => 'file|max:204800']);
        $dir = trim(str_replace('..', '', (string) ($d['path'] ?? '')), '/') ?: 'uploads/'.now()->format('Y/m');
        $n = 0;
        foreach ($request->file('files') as $f) {
            $name = Str::slug(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME)) ?: Str::random(8);
            $f->storeAs($dir, $name.'-'.Str::lower(Str::random(5)).'.'.strtolower($f->getClientOriginalExtension()), 'public');
            $n++;
        }
        Audit::log('Media: tải lên '.$n.' file vào '.$dir, event: 'custom', props: ['dir' => $dir, 'count' => $n]);

        return back()->with('status', 'Đã tải lên '.$n.' file vào '.$dir.'.');
    }

    public function delete(Request $request)
    {
        $d = $request->validate(['paths' => 'required|array|max:200', 'paths.*' => 'string|max:500']);
        $paths = array_values(array_filter(array_map(fn ($p) => trim(str_replace('..', '', $p), '/'), $d['paths'])));
        Storage::disk('public')->delete($paths);
        Audit::log('Media: xoá '.count($paths).' file', event: 'deleted', props: ['paths' => array_slice($paths, 0, 50)]);

        return back()->with('status', 'Đã xoá '.count($paths).' file.');
    }
}
