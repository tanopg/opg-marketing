<?php

namespace App\Support;

use Illuminate\Support\Facades\{Cache, Schema};

/**
 * Cột của bảng cho màn danh sách / lọc : hỏi catalog Postgres ~3 ms / bảng, mỗi màn danh sách 2–6 bảng → nhớ trong
 * cache tới lần deploy sau (khoá theo giờ sửa file config đã cache — deploy chạy `artisan optimize`, migrate xong là khoá mới) và
 * trong process. Chỉ để hiển thị (cột "thêm", ô lọc); ghi / kiểm dữ liệu vẫn hỏi Schema trực tiếp.
 */
final class SchemaCache
{
    private static array $memo = [];

    /** Như Schema::getColumns($table) */
    public static function columns(string $table): array
    {
        $v = @filemtime(app()->getCachedConfigPath()) ?: 0;

        return self::$memo[$table.':'.$v] ??= Cache::remember('schema:cols:'.$table.':'.$v, 86400, fn () => Schema::getColumns($table));
    }

    /** Như Schema::getColumnListing($table) */
    public static function listing(string $table): array { return array_column(self::columns($table), 'name'); }

    /** Như Schema::hasColumn($table, $column) */
    public static function has(string $table, string $column): bool { return in_array(strtolower($column), array_map(strtolower(...), self::listing($table)), true); }
}
