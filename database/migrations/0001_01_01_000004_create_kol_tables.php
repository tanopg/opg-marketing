<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Booking KOL TikTok + danh bạ KOL. legacy_id = mã ở hệ thống cũ khi nhập dữ liệu, bình thường để trống */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kol_shops', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->string('shop_id', 32);
            $t->string('shop_name')->nullable();
            $t->string('brand_name')->nullable();
            $t->integer('position')->nullable();
            $t->foreignId('connector_id')->nullable()->constrained('connectors')->nullOnDelete();
            $t->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('status', 20)->default('disconnected');
            $t->json('granted_scopes')->nullable();
            $t->json('scoring')->nullable();
            $t->integer('usd_vnd_rate')->nullable();
            $t->json('guardrails')->nullable();
            $t->text('deal_policy')->nullable();
            $t->json('sensitive_words')->nullable();
            $t->json('seller_contact')->nullable();
            $t->json('ads_advertisers')->nullable();
            $t->timestamp('connected_at')->nullable();
            $t->timestamp('first_connected_at')->nullable();
            $t->timestamp('webhook_registered_at')->nullable();
            $t->timestamp('ads_connected_at')->nullable();
            $t->timestamp('ads_synced_at')->nullable();
            $t->timestamp('imported_at')->nullable();
            $t->text('app_key')->nullable();
            $t->text('app_secret')->nullable();
            $t->string('service_id', 32)->nullable();
            $t->text('tokens')->nullable();
            $t->text('shop_cipher')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->timestamp('refresh_expires_at')->nullable();
            $t->timestamp('token_refreshed_at')->nullable();
            $t->text('ads_tokens')->nullable();
            $t->text('ads_app')->nullable();
            $t->json('scope_check')->nullable();
            $t->timestamp('scope_checked_at')->nullable();
            $t->timestamp('credentials_at')->nullable();
            $t->boolean('live')->default(false);
            $t->timestamp('live_at')->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
            $t->unique('shop_id');
        });

        Schema::create('kol_ads_lives', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('room_id', 64);
            $t->string('advertiser_id', 32);
            $t->string('name')->nullable();
            $t->timestamp('launched_at')->nullable();
            $t->string('duration', 20)->nullable();
            $t->string('status', 16)->nullable();
            $t->timestamp('updated_at')->nullable();
            $t->unique(['kol_shop_id', 'room_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_ads_spend', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->date('day');
            $t->string('kind', 16);
            $t->string('content_id', 64)->default('');
            $t->string('advertiser_id', 32);
            $t->bigInteger('cost')->default(0);
            $t->bigInteger('gross_revenue')->default(0);
            $t->integer('orders')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->index('content_id');
            $t->index(['kol_shop_id', 'day']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_content_costs', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('content_id', 64);
            $t->bigInteger('ads_cost')->default(0);
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->unique(['kol_shop_id', 'content_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_content_stats', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->date('day');
            $t->string('content_id', 64)->default('');
            $t->string('content_type', 20);
            $t->string('creator_username', 100);
            $t->string('program_type', 10);
            $t->string('program_id', 64)->default('');
            $t->integer('orders')->default(0);
            $t->bigInteger('gmv')->default(0);
            $t->bigInteger('commission')->default(0);
            $t->bigInteger('ads_commission')->default(0);
            $t->string('currency', 8)->default('VND');
            $t->timestamp('created_at')->nullable();
            $t->index('content_id');
            $t->index('creator_username');
            $t->index(['kol_shop_id', 'day']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_partners', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('name');
            $t->string('kind', 12)->default('agency');
            $t->json('mcn_names')->nullable();
            $t->json('campaign_ids')->nullable();
            $t->string('fee_type', 16)->default('none');
            $t->bigInteger('fee_value')->nullable();
            $t->string('contact')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
        });

        Schema::create('kol_directory', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('avatar_url', 500)->nullable();
            $t->text('bio')->nullable();
            $t->string('city', 120)->nullable();
            $t->string('gender', 8)->nullable();
            $t->json('niches')->nullable();
            $t->string('niches_text', 500)->nullable();
            $t->json('channels')->nullable();
            $t->string('platforms', 120)->nullable();
            $t->string('handles', 1000)->nullable();
            $t->bigInteger('followers_total')->default(0);
            $t->bigInteger('rate_video_min')->nullable();
            $t->bigInteger('rate_video_max')->nullable();
            $t->bigInteger('rate_live_min')->nullable();
            $t->bigInteger('rate_live_max')->nullable();
            $t->bigInteger('rate_post_min')->nullable();
            $t->bigInteger('rate_post_max')->nullable();
            $t->bigInteger('rate_story_min')->nullable();
            $t->bigInteger('rate_story_max')->nullable();
            $t->bigInteger('price_min')->nullable();
            $t->bigInteger('price_max')->nullable();
            $t->text('audience_notes')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('zalo', 60)->nullable();
            $t->string('source', 20)->default('manual');
            $t->string('source_ref', 190)->nullable();
            $t->timestamp('consent_at');
            $t->text('consent_text');
            $t->string('consent_by', 190);
            $t->string('consent_ip', 45)->nullable();
            $t->string('status', 20)->default('new');
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('tags', 500)->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('last_contacted_at')->nullable();
            $t->timestamps();
            $t->index('source');
            $t->index(['status', 'followers_total']);
        });

        Schema::create('kol_creators', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('creator_user_id', 64);
            $t->string('username', 100)->nullable();
            $t->string('nickname')->nullable();
            $t->string('avatar_url', 1000)->nullable();
            $t->json('metrics')->nullable();
            $t->bigInteger('followers')->default(0);
            $t->bigInteger('gmv30d')->default(0);
            $t->smallInteger('score')->nullable();
            $t->foreignId('kol_partner_id')->nullable()->constrained('kol_partners')->nullOnDelete();
            $t->string('mcn_name')->nullable();
            $t->timestamp('saved_at')->nullable();
            $t->json('group_ids')->nullable();
            $t->string('eligibility', 20)->nullable();
            $t->timestamp('eligibility_at')->nullable();
            $t->foreignId('kol_directory_id')->nullable()->constrained('kol_directory')->nullOnDelete();
            $t->timestamps();
            $t->index('username');
            $t->unique(['kol_shop_id', 'creator_user_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_conversations', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('conversation_id', 100);
            $t->string('creator_user_id', 64)->nullable();
            $t->foreignId('kol_creator_id')->nullable()->constrained('kol_creators')->nullOnDelete();
            $t->string('creator_im_id', 64)->nullable();
            $t->string('username', 100)->nullable();
            $t->string('avatar_url', 1000)->nullable();
            $t->boolean('ai_enabled')->default(true);
            $t->boolean('needs_reply')->default(false);
            $t->boolean('escalated')->default(false);
            $t->string('escalation_reason', 500)->nullable();
            $t->timestamp('ai_locked_until')->nullable();
            $t->integer('ai_turn_count')->default(0);
            $t->boolean('starred')->default(false);
            $t->boolean('archived')->default(false);
            $t->timestamp('last_message_at')->nullable();
            $t->string('last_message_preview', 500)->nullable();
            $t->integer('unread')->default(0);
            $t->timestamps();
            $t->unique(['kol_shop_id', 'conversation_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_creator_stats', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('creator_user_id', 64);
            $t->string('period', 20);
            $t->string('end_day', 8);
            $t->integer('videos')->default(0);
            $t->integer('lives')->default(0);
            $t->integer('orders')->default(0);
            $t->bigInteger('gmv')->default(0);
            $t->bigInteger('commission')->default(0);
            $t->string('currency', 8)->default('VND');
            $t->timestamps();
            $t->index(['kol_shop_id', 'creator_user_id']);
            $t->unique(['kol_shop_id', 'creator_user_id', 'period', 'end_day'], 'kol_creator_stats_kol_shop_id_creator_user_id_period_end_day_un');
            $t->unique('legacy_id');
        });

        Schema::create('kol_packages', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('name');
            $t->string('type', 8);
            $t->integer('position')->default(0);
            $t->boolean('enabled')->default(true);
            $t->json('conditions')->nullable();
            $t->json('terms')->nullable();
            $t->text('message_template')->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
        });

        Schema::create('kol_invitations', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('creator_user_id', 64);
            $t->foreignId('kol_creator_id')->nullable()->constrained('kol_creators')->nullOnDelete();
            $t->string('target_collaboration_id', 64)->nullable();
            $t->json('products')->nullable();
            $t->boolean('free_sample')->default(false);
            $t->boolean('sample_approval_exempt')->default(false);
            $t->string('status', 12);
            $t->text('error')->nullable();
            $t->string('link', 1000)->nullable();
            $t->string('name')->nullable();
            $t->json('pending_deals')->nullable();
            $t->text('pending_message')->nullable();
            $t->string('source', 16)->default('system');
            $t->integer('showcase_count')->nullable();
            $t->timestamps();
            $t->index(['kol_shop_id', 'creator_user_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_deals', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('creator_user_id', 64);
            $t->foreignId('kol_creator_id')->nullable()->constrained('kol_creators')->nullOnDelete();
            $t->foreignId('kol_invitation_id')->nullable()->constrained('kol_invitations')->nullOnDelete();
            $t->foreignId('kol_package_id')->nullable()->constrained('kol_packages')->nullOnDelete();
            $t->string('type', 8);
            $t->string('title');
            $t->timestamp('start_date')->nullable();
            $t->timestamp('due_date')->nullable();
            $t->bigInteger('cast_amount')->nullable();
            $t->string('currency', 8)->default('VND');
            $t->json('commitment')->nullable();
            $t->integer('delivered')->default(0);
            $t->boolean('delivered_manual')->default(false);
            $t->string('stage', 20)->default('proposed');
            $t->json('payment')->nullable();
            $t->json('product_ids')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['kol_shop_id', 'stage']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_deal_files', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->foreignId('kol_deal_id')->constrained('kol_deals')->cascadeOnDelete();
            $t->string('name');
            $t->string('path', 1000)->nullable();
            $t->string('mime_type', 100)->nullable();
            $t->bigInteger('size')->nullable();
            $t->string('uploaded_by', 64)->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
        });

        Schema::create('kol_directory_contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kol_directory_id')->constrained('kol_directory')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $t->timestamp('contacted_at');
            $t->string('channel', 20);
            $t->string('outcome', 20);
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['kol_directory_id', 'contacted_at']);
        });

        Schema::create('kol_events', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('kind', 40);
            $t->string('ref', 191)->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
            $t->index(['kol_shop_id', 'kind', 'created_at']);
            $t->unique(['kol_shop_id', 'kind', 'ref']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_groups', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('name');
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
        });

        Schema::create('kol_messages', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->foreignId('kol_conversation_id')->nullable()->constrained('kol_conversations')->cascadeOnDelete();
            $t->string('message_id', 100);
            $t->string('conversation_id', 100);
            $t->string('direction', 4);
            $t->string('msg_type', 40);
            $t->json('content')->nullable();
            $t->string('sent_by', 10);
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->index(['kol_conversation_id', 'sent_at']);
            $t->unique(['kol_shop_id', 'message_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_products', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('tiktok_product_id', 32);
            $t->string('name', 500);
            $t->string('image_url', 1000)->nullable();
            $t->bigInteger('price')->default(0);
            $t->string('currency', 8)->default('VND');
            $t->boolean('on_sale')->default(true);
            $t->integer('default_rate')->nullable();
            $t->integer('min_rate')->nullable();
            $t->integer('max_rate')->nullable();
            $t->bigInteger('sample_cost')->nullable();
            $t->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $t->timestamps();
            $t->unique(['kol_shop_id', 'tiktok_product_id']);
            $t->unique('legacy_id');
        });

        Schema::create('kol_proposals', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->foreignId('kol_invitation_id')->nullable()->constrained('kol_invitations')->nullOnDelete();
            $t->foreignId('kol_deal_id')->nullable()->constrained('kol_deals')->nullOnDelete();
            $t->string('kind', 16);
            $t->json('value')->nullable();
            $t->string('source', 8);
            $t->string('status', 10)->default('pending');
            $t->text('note')->nullable();
            $t->string('decided_by', 64)->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique('legacy_id');
        });

        Schema::create('kol_samples', function (Blueprint $t) {
            $t->id();
            $t->string('legacy_id', 80)->nullable();
            $t->foreignId('kol_shop_id')->constrained('kol_shops')->cascadeOnDelete();
            $t->string('application_id', 64);
            $t->string('creator_user_id', 64);
            $t->foreignId('kol_creator_id')->nullable()->constrained('kol_creators')->nullOnDelete();
            $t->foreignId('kol_invitation_id')->nullable()->constrained('kol_invitations')->nullOnDelete();
            $t->foreignId('kol_deal_id')->nullable()->constrained('kol_deals')->nullOnDelete();
            $t->string('tiktok_product_id', 32)->nullable();
            $t->foreignId('kol_product_id')->nullable()->constrained('kol_products')->nullOnDelete();
            $t->string('status', 32);
            $t->json('tracking')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
            $t->index(['kol_shop_id', 'status']);
            $t->unique(['kol_shop_id', 'application_id']);
            $t->unique('legacy_id');
        });
    }

    public function down(): void
    {
        foreach (['kol_samples', 'kol_proposals', 'kol_products', 'kol_messages', 'kol_groups', 'kol_events', 'kol_directory_contacts', 'kol_deal_files', 'kol_deals', 'kol_invitations', 'kol_packages', 'kol_creator_stats', 'kol_conversations', 'kol_creators', 'kol_directory', 'kol_partners', 'kol_content_stats', 'kol_content_costs', 'kol_ads_spend', 'kol_ads_lives', 'kol_shops'] as $t) Schema::dropIfExists($t);
    }
};
