<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/** Gỡ Video AI hàng loạt: xoá bảng ca_* và thống kê / key BytePlus của bản đã cài trước đó */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ca_jobs', 'ca_batches', 'ca_assets'] as $t) Schema::dropIfExists($t);
        DB::table('ai_usage_logs')->where('feature', 'video_ai')->delete();
        DB::table('company_api_keys')->where('provider', 'byteplus_ark')->delete();
    }

    public function down(): void {}
};
