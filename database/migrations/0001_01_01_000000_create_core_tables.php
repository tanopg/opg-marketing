<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nền: công ty, nhãn, shop, tài khoản, sản phẩm, kết nối, nhật ký */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('code', 32);
            $t->string('name', 190);
            $t->string('legal_name')->nullable();
            $t->string('tax_code', 20)->nullable();
            $t->string('address')->nullable();
            $t->json('settings')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('code');
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->string('logo_url')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('slug');
        });

        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('code', 32);
            $t->string('name');
            $t->string('avatar_url')->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('code');
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->string('remember_token', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('role', 20)->default('admin');
            $t->string('avatar_url')->nullable();
            $t->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false);
            $t->timestamp('password_changed_at')->nullable();
            $t->timestamps();
            $t->unique('email');
            $t->unique('phone');
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $t->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $t->string('code', 64);
            $t->string('name');
            $t->string('thumbnail')->nullable();
            $t->json('images')->nullable();
            $t->text('description')->nullable();
            $t->bigInteger('price');
            $t->bigInteger('sale_price')->nullable();
            $t->string('product_url', 1000)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('code');
        });

        Schema::create('company_api_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('provider', 30);
            $t->text('secret');
            $t->string('base_url', 300)->nullable();
            $t->string('hint', 12)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'provider']);
        });

        Schema::create('connectors', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid');
            $t->foreignId('store_id')->nullable()->constrained('stores')->cascadeOnDelete();
            $t->string('provider', 20);
            $t->string('name');
            $t->string('external_id', 191)->nullable();
            $t->text('credentials')->nullable();
            $t->json('settings')->nullable();
            $t->string('status', 12)->default('active');
            $t->timestamp('token_expires_at')->nullable();
            $t->timestamp('refresh_expires_at')->nullable();
            $t->json('cursors')->nullable();
            $t->json('last_result')->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['store_id', 'provider']);
            $t->unique(['provider', 'external_id']);
            $t->unique('uuid');
        });

        Schema::create('connector_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connector_id')->constrained('connectors')->cascadeOnDelete();
            $t->string('operation', 32);
            $t->string('level', 8)->default('info');
            $t->string('message', 1000);
            $t->json('context')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index('created_at');
        });

        Schema::create('ai_usage_logs', function (Blueprint $t) {
            $t->id();
            $t->string('feature', 24);
            $t->string('provider', 24)->nullable();
            $t->string('model', 64)->nullable();
            $t->string('mode', 16)->nullable();
            $t->integer('input_tokens')->default(0);
            $t->integer('output_tokens')->default(0);
            $t->integer('cache_read_tokens')->default(0);
            $t->integer('cache_write_tokens')->default(0);
            $t->integer('credits')->nullable();
            $t->decimal('cost_usd', 12, 6)->nullable();
            $t->integer('ms')->nullable();
            $t->json('tools')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('session_hash', 16)->nullable();
            $t->bigInteger('subject_id')->nullable();
            $t->timestamp('created_at');
            $t->index('created_at');
            $t->index('feature');
            $t->index('session_hash');
        });

        Schema::create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->string('log_name')->nullable();
            $t->text('description');
            $t->string('subject_type')->nullable();
            $t->bigInteger('subject_id')->nullable();
            $t->string('event')->nullable();
            $t->string('causer_type')->nullable();
            $t->bigInteger('causer_id')->nullable();
            $t->json('attribute_changes')->nullable();
            $t->json('properties')->nullable();
            $t->bigInteger('store_id')->nullable();
            $t->timestamps();
            $t->index('created_at');
            $t->index('event');
            $t->index('log_name');
            $t->index('store_id');
            $t->index(['causer_type', 'causer_id'], 'causer');
            $t->index(['subject_type', 'subject_id'], 'subject');
        });

        Schema::create('portal_saved_searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('portal', 20);
            $t->string('list_key', 120);
            $t->string('name', 120);
            $t->text('query');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_shared')->default(false);
            $t->timestamps();
            $t->index(['portal', 'list_key']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'sessions', 'password_reset_tokens', 'portal_saved_searches', 'activity_log', 'ai_usage_logs', 'connector_logs', 'connectors', 'company_api_keys', 'products', 'users', 'stores', 'brands', 'companies'] as $t) Schema::dropIfExists($t);
    }
};
