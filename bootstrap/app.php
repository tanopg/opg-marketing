<?php

use App\Http\Middleware\{AdminPermission, PortalRole};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions, Middleware};
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/portal.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['portal' => PortalRole::class, 'admin.can' => AdminPermission::class]);
        $middleware->redirectGuestsTo(fn () => route('portal.login', 'admin'));
        if ($proxies = env('TRUSTED_PROXIES')) $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());
        // link GET có chữ ở chỗ id số → Postgres 22P02 khi tìm model → 404, không phải 500
        $exceptions->map(function (QueryException $e) {
            $r = request();

            return $e->getCode() === '22P02' && $r && in_array($r->method(), ['GET', 'HEAD'], true) ? new NotFoundHttpException('Không tìm thấy', $e) : $e;
        });
    })->create();
