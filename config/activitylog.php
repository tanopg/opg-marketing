<?php

use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Actions\LogActivityAction;

/** Nhật ký hoạt động (spatie/laravel-activitylog v5) */
return [

    'enabled' => env('ACTIVITYLOG_ENABLED', true),

    // opg:activitylog:clean chạy hằng đêm (routes/console.php) xoá bản ghi cũ hơn số ngày này
    'clean_after_days' => (int) env('ACTIVITYLOG_KEEP_DAYS', 365),

    'default_log_name' => 'default',

    'default_auth_driver' => null,

    'include_soft_deleted_subjects' => false,

    'activity_model' => \App\Models\ActivityLog::class,

    // Không ghi ở mọi model (ngoài các cột bí mật lọc theo App\Portal\Labels::isSecret — chỉ ghi "đã đổi", không ghi giá trị)
    'default_except_attributes' => ['created_at', 'updated_at', 'remember_token'],

    // Cột "nhịp" thay đổi liên tục: chỉ đổi các cột này thì không ghi nhật ký (và không hiện trong thay đổi)
    'noise_attributes' => ['last_seen_at', 'last_login_at', 'last_activity_at', 'last_used_at', 'synced_at', 'last_synced_at', 'last_run_at', 'last_error', 'last_result',
        'pushed_qty', 'views', 'view_count', 'views_count', 'clicks', 'click_count', 'clicks_count', 'download_count', 'sold_count', 'rating_count', 'last_message_at', 'last_message_preview',
        'last_viewed_at', 'reminded_at', 'items_count', 'lines_count', 'orders_count'],

    // Khi đồng bộ kết nối, chỉ các model này ghi thay đổi từng dòng; dữ liệu thô (số liệu, bài crawl) không ghi
    'sync_models' => [\App\Models\User::class],

    // Lệnh console chạy hàng loạt: tắt ghi từng bản ghi, chỉ ghi 1 dòng tóm tắt khi lệnh xong
    'quiet_commands' => ['db:seed'],

    // Tối đa số bản ghi ghi chi tiết cho 1 lệnh update / delete hàng loạt qua query builder; vượt thì ghi 1 dòng tóm tắt
    'mass_detail_limit' => 200,

    'buffer' => [
        'enabled' => env('ACTIVITYLOG_BUFFER_ENABLED', false),
    ],

    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanActivityLogAction::class,
    ],
];
