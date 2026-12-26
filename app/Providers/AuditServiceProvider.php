<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\{Failed, Login, Logout};
use Illuminate\Console\Events\{CommandFinished, CommandStarting};
use Illuminate\Queue\Events\{JobFailed, JobProcessed, JobProcessing};
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Support\{ActivityLogStatus, PendingActivityLog};

/**
 * Nhật ký hoạt động: gắn ngữ cảnh (cổng, IP, trình duyệt, route, lô, shop) vào mọi dòng; ghi đăng nhập / đăng xuất / đăng nhập sai;
 * lệnh console / job ghi nguồn "Hệ thống: <lệnh>"; migrate tắt nhật ký; lệnh hàng loạt (activitylog.quiet_commands) chỉ ghi 1 dòng tóm tắt.
 */
class AuditServiceProvider extends ServiceProvider
{
    private static bool $hooked = false;

    /** Trạng thái bật / tắt trước mỗi lệnh lồng nhau (khôi phục khi lệnh xong) */
    private static array $stack = [];

    public function boot(): void
    {
        if (! self::$hooked) {
            self::$hooked = true;
            PendingActivityLog::beforeLogging(function (Activity $a) {
                $a->properties = collect(Audit::context())->merge($a->properties ?? []);
                $a->store_id = Audit::storeIdFor($a->subject);
            });
        }

        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) Audit::log('Đăng nhập', $e->user, event: 'login', logName: 'auth', causer: $e->user, props: ['remember' => $e->remember]);
        });
        Event::listen(Logout::class, function (Logout $e) {
            if ($e->user instanceof User) Audit::log('Đăng xuất', $e->user, event: 'logout', logName: 'auth', causer: $e->user);
        });
        Event::listen(Failed::class, function (Failed $e) {
            $id = collect($e->credentials)->only(['email', 'phone', 'login', 'username'])->map(fn ($v) => is_scalar($v) ? \Illuminate\Support\Str::limit((string) $v, 100) : null)->filter()->all();
            Audit::log('Đăng nhập sai'.($id ? ': '.implode(' / ', $id) : ''), $e->user instanceof User ? $e->user : null, event: 'failed', logName: 'auth', props: ['identifier' => $id]);
        });

        Event::listen(CommandStarting::class, function (CommandStarting $e) {
            $name = (string) $e->command;
            $status = app(ActivityLogStatus::class);
            self::$stack[] = [$status->disabled(), Audit::source()];
            if (str_starts_with($name, 'migrate') || in_array($name, ['db:wipe', 'schema:dump', 'test'], true)) {
                $status->disable(); // bảng activity_log có thể chưa có

                return;
            }
            Audit::begin('Hệ thống: '.\Illuminate\Support\Str::limit(preg_replace(['/\s+/', '/((?:password|secret|token|key)\S*?[=\s]+)\S+/i'], [' ', '$1***'], trim((string) $e->input)) ?: $name, 100));
            if (in_array($name, (array) config('activitylog.quiet_commands', []), true)) $status->disable();
        });
        Event::listen(CommandFinished::class, function (CommandFinished $e) {
            [$wasDisabled, $source] = array_pop(self::$stack) ?? [false, null];
            $status = app(ActivityLogStatus::class);
            $quiet = in_array((string) $e->command, (array) config('activitylog.quiet_commands', []), true);
            $wasDisabled ? $status->disable() : $status->enable();
            if ($quiet) Audit::log('Chạy lệnh '.$e->command.' (không ghi chi tiết từng bản ghi) — mã thoát '.$e->exitCode, event: 'system', logName: 'system');
            Audit::begin($source);
        });

        Event::listen(JobProcessing::class, function (JobProcessing $e) {
            if (! Audit::inRequest()) Audit::begin('Hàng đợi: '.class_basename($e->job->resolveName()));
        });
        Event::listen([JobProcessed::class, JobFailed::class], function () {
            if (! Audit::inRequest()) Audit::begin(null);
        });
    }
}
