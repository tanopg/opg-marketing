<?php

use Illuminate\Support\Facades\Schedule;

// Kết nối: kéo số Facebook / Instagram / TikTok cho Marketing › Báo cáo (1 lần / ngày, kéo lại N ngày gần nhất theo cài đặt kết nối)
Schedule::command('opg:connectors-sync social --provider=meta')->dailyAt('06:15')->withoutOverlapping(120);
Schedule::command('opg:connectors-sync social --provider=tiktok_social')->dailyAt('06:45')->withoutOverlapping(120);

// Dọn dẹp
Schedule::command('opg:connectors-sync prune')->dailyAt('03:10');
Schedule::command('activitylog:clean --force')->dailyAt('03:30')->withoutOverlapping(60); // giữ activitylog.clean_after_days ngày

// Marketing
Schedule::command('opg:marketing-spec')->dailyAt('04:10')->withoutOverlapping(60); // đặc tả API dịch vụ marketing
Schedule::command('opg:hub-tick')->everyTenMinutes()->withoutOverlapping(30);    // Content Hub: crawl theo lịch

// Booking KOL TikTok — chỉ shop đang "live" (opg:kol-live)
Schedule::command('opg:kol-sync messages')->everyThirtyMinutes()->withoutOverlapping(20); // kéo bù ngoài webhook
Schedule::command('opg:kol-sync samples')->everyThirtyMinutes()->withoutOverlapping(20);
Schedule::command('opg:kol-sync tokens')->everyThirtyMinutes()->withoutOverlapping(20);
Schedule::command('opg:kol-sync products')->dailyAt('03:00')->withoutOverlapping(60);
Schedule::command('opg:kol-sync samples_terminal')->dailyAt('04:00')->withoutOverlapping(60);
Schedule::command('opg:kol-sync promotion')->dailyAt('07:00')->withoutOverlapping(60);
Schedule::command('opg:kol-sync orders')->dailyAt('07:30')->withoutOverlapping(60);
Schedule::command('opg:kol-sync ads')->dailyAt('08:00')->withoutOverlapping(60);
Schedule::command('opg:kol-sync outreach')->weeklyOn(0, '13:00')->withoutOverlapping(60);
