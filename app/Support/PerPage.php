<?php

namespace App\Support;

/** Số dòng mỗi trang của mọi bảng portal: ?per_page=20|50|100|200, mặc định 50  */
final class PerPage
{
    public const OPTIONS = [20, 50, 100, 200];

    public const DEFAULT = 50;

    public static function get(?int $default = null): int
    {
        $v = (int) request()->query('per_page');

        return in_array($v, self::OPTIONS, true) ? $v : ($default ?? self::DEFAULT);
    }
}
