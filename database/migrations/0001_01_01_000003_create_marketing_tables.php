<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marketing: Content Hub (hub_*), báo cáo social */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_brands', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $t->string('name', 120);
            $t->string('slug', 80);
            $t->json('hashtags');
            $t->json('keywords')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('slug');
        });

        Schema::create('hub_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->nullable()->constrained('hub_brands')->nullOnDelete();
            $t->string('platform', 20);
            $t->string('external_id', 191);
            $t->string('author', 191)->nullable();
            $t->string('author_name', 191)->nullable();
            $t->text('caption')->nullable();
            $t->string('url', 1000);
            $t->string('media_type', 10)->default('video');
            $t->string('thumbnail_url', 2000)->nullable();
            $t->string('thumbnail_local', 500)->nullable();
            $t->json('media')->nullable();
            $t->json('media_local')->nullable();
            $t->integer('duration')->nullable();
            $t->bigInteger('views')->default(0);
            $t->integer('likes')->default(0);
            $t->integer('comments')->default(0);
            $t->integer('shares')->default(0);
            $t->json('hashtags')->nullable();
            $t->string('hashtags_text', 2000)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->string('excluded_reason', 20)->nullable();
            $t->string('source_ref', 64)->nullable();
            $t->json('raw')->nullable();
            $t->timestamps();
            $t->index('author');
            $t->index('brand_id');
            $t->index(['excluded_reason', 'published_at']);
            $t->unique(['platform', 'external_id']);
        });

        Schema::create('hub_saved_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('hub_post_id')->constrained('hub_posts')->cascadeOnDelete();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'hub_post_id']);
        });

        Schema::create('hub_settings', function (Blueprint $t) {
            $t->id();
            $t->string('listening_project_id', 64)->nullable();
            $t->json('crawl')->nullable();
            $t->json('cursors')->nullable();
            $t->timestamps();
        });

        Schema::create('hub_sync_runs', function (Blueprint $t) {
            $t->id();
            $t->string('trigger', 12);
            $t->string('status', 12)->default('running');
            $t->string('stage', 12)->default('start');
            $t->json('options')->nullable();
            $t->json('stats')->nullable();
            $t->json('collections')->nullable();
            $t->text('log')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->index('started_at');
        });

        Schema::create('social_daily', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connector_id')->constrained('connectors')->cascadeOnDelete();
            $t->string('platform', 12);
            $t->string('channel_id', 64);
            $t->string('channel_name')->nullable();
            $t->date('date');
            $t->bigInteger('views')->default(0);
            $t->bigInteger('views_organic')->default(0);
            $t->bigInteger('views_ads')->default(0);
            $t->bigInteger('reach')->default(0);
            $t->bigInteger('engagement')->default(0);
            $t->bigInteger('page_visits')->default(0);
            $t->integer('follows')->default(0);
            $t->integer('posts')->default(0);
            $t->integer('posts_photo')->default(0);
            $t->integer('posts_video')->default(0);
            $t->integer('followers')->nullable();
            $t->timestamps();
            $t->index('date');
            $t->unique(['connector_id', 'platform', 'channel_id', 'date']);
        });

        Schema::create('social_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('connector_id')->constrained('connectors')->cascadeOnDelete();
            $t->string('platform', 12);
            $t->string('channel_id', 64);
            $t->string('channel_name')->nullable();
            $t->string('external_id', 96);
            $t->timestamp('posted_at')->nullable();
            $t->string('kind', 12)->default('text');
            $t->string('caption', 500)->nullable();
            $t->string('permalink', 500)->nullable();
            $t->bigInteger('views_organic')->default(0);
            $t->bigInteger('views_ads')->default(0);
            $t->bigInteger('reach')->default(0);
            $t->bigInteger('reactions')->default(0);
            $t->bigInteger('comments')->default(0);
            $t->bigInteger('shares')->default(0);
            $t->bigInteger('clicks')->default(0);
            $t->timestamp('synced_at')->nullable();
            $t->bigInteger('views')->default(0);
            $t->timestamps();
            $t->index(['platform', 'posted_at']);
            $t->unique(['connector_id', 'external_id']);
        });
    }

    public function down(): void
    {
        foreach (['social_posts', 'social_daily', 'hub_sync_runs', 'hub_settings', 'hub_saved_posts', 'hub_posts', 'hub_brands'] as $t) Schema::dropIfExists($t);
    }
};
