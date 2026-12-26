<?php

namespace App\Http\Middleware;

use App\Auth\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Trang không qua CRUD: kiểm quyền theo tên route (Permissions::ADMIN_ROUTES); route chưa khai báo → chỉ quản trị cấp cao, trừ OPEN */
class AdminPermission
{
    private const OPEN = ['admin.dashboard', 'admin.table.facet']; // facet tự kiểm quyền theo bảng

    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();
        abort_if(! in_array($name, self::OPEN, true) && ! $request->user()?->can(Permissions::forRoute($name)), 403, 'Bạn chưa được cấp quyền vào màn này.');

        return $next($request);
    }
}
