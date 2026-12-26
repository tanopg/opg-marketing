<?php

use App\Http\Controllers\KolWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.dashboard'));

// Webhook TikTok Shop (Booking KOL): xác thực bằng chữ ký app của shop, không dùng CSRF
Route::post('/webhooks/kol-tiktok', KolWebhookController::class)->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:600,1')->name('kol.webhook');
