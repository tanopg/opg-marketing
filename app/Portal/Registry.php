<?php

namespace App\Portal;

use App\Auth\Permissions;
use App\Portal\Resources as R;

/** Danh mục màn CRUD: khoá trên đường dẫn /admin/m/{khoá} => lớp màn. Quyền từng màn: Permissions::ADMIN_RESOURCES */
class Registry
{
    public const MAP = ['admin' => [
        'kol-directory' => R\AdminKolDirectory::class, 'kol-shops' => R\AdminKolShops::class,
        'products' => R\AdminProducts::class, 'brands' => R\AdminBrands::class, 'stores' => R\AdminStores::class, 'companies' => R\AdminCompanies::class,
        'users' => R\AdminUsers::class, 'roles' => R\AdminRoles::class, 'ai-usage' => R\AdminAiUsage::class, 'activity-log' => R\AdminActivityLog::class,
    ]];

    public static function make(string $portal, string $key): Resource
    {
        $cls = self::MAP[$portal][$key] ?? abort(404);
        abort_unless(auth()->user()?->can(Permissions::forResource($key)), 403, 'Bạn chưa được cấp quyền vào màn này.');

        return new $cls($portal, $key);
    }
}
