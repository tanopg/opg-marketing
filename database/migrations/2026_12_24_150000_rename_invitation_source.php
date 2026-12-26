<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/** Nguồn lời mời KOC: giá trị "gửi từ hệ thống" là `system` */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('kol_invitations')->whereNotIn('source', ['system', 'seller_center'])->update(['source' => 'system']);
        Schema::table('kol_invitations', fn (Blueprint $t) => $t->string('source', 16)->default('system')->change());
    }

    public function down(): void {}
};
