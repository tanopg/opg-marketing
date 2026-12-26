<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ tài khoản quản trị đang hoạt động; mật khẩu tạm phải đổi trước khi dùng */
class PortalRole
{
    public function handle(Request $request, Closure $next, string $portal = 'admin'): Response
    {
        $u = $request->user();
        if (! $u) return redirect()->route('portal.login', $portal);
        abort_unless($u->role === $portal, 403, 'Tài khoản không có quyền vào cổng này.');
        if (! $u->is_active) {
            auth()->logout();
            $request->session()->invalidate();

            return redirect()->route('portal.login', $portal)->withErrors(['login' => 'Tài khoản đã ngừng hoạt động.']);
        }
        if ($u->must_change_password) return redirect()->route('portal.password', $portal);

        return $next($request);
    }
}
