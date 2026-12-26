<?php

namespace App\Providers;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Support\Facades\{Gate, View};
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Quản trị cấp cao có mọi quyền
        Gate::before(fn ($user) => $user instanceof User && Permissions::isSuper($user) ? true : null);
        // Màn Marketing: $pr = tiền tố tên route
        View::composer(['portal.content-hub.*'], fn ($view) => $view->with('pr', 'admin'));
    }
}
