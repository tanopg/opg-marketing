<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // OPG_STORAGE=s3 → 2 disk chính nằm trên kho S3 (AWS, MinIO, SeaweedFS…): public = bucket đọc công khai, local = bucket riêng tư. Mặc định: đĩa máy.
        'local' => env('OPG_STORAGE') === 's3' ? [
            'driver' => 's3', 'key' => env('OPG_S3_KEY'), 'secret' => env('OPG_S3_SECRET'), 'region' => env('OPG_S3_REGION', 'us-east-1'),
            'bucket' => env('OPG_S3_PRIVATE_BUCKET', 'marketing-private'), 'endpoint' => env('OPG_S3_ENDPOINT'), 'use_path_style_endpoint' => true,
            'visibility' => 'private', 'throw' => false, 'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => env('OPG_STORAGE') === 's3' ? [
            'driver' => 's3', 'key' => env('OPG_S3_KEY'), 'secret' => env('OPG_S3_SECRET'), 'region' => env('OPG_S3_REGION', 'us-east-1'),
            'bucket' => env('OPG_S3_PUBLIC_BUCKET', 'marketing-public'), 'endpoint' => env('OPG_S3_ENDPOINT'), 'use_path_style_endpoint' => true,
            // link công khai của bucket (trống = APP_URL/storage, cần proxy sang bucket)
            'url' => env('OPG_S3_PUBLIC_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/storage'), 'visibility' => 'public', 'throw' => false, 'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('ASSET_URL') ?: env('APP_URL', 'http://localhost'), '/').'/storage', // file tĩnh phục vụ ở địa chỉ khác thì theo ASSET_URL
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
