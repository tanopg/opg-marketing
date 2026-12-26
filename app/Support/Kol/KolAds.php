<?php

namespace App\Support\Kol;

use App\Models\Kol\{KolAdsLive, KolAdsSpend, KolProduct, KolShop};
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;

/**
 * TikTok Marketing API v1.3 (TikTok Ads) cho Booking KOL: token dài hạn của tài khoản quảng cáo (mã hoá trong kol_shops.ads_tokens, không cần
 * làm mới), chi phí GMV Max 30 ngày theo ngày × bài (item_id) / LIVE (room_id) / thẻ SP + quảng cáo thường (Spark Ads…) của shop, đổi sang VND,
 * thay cả cửa sổ trong kol_ads_spend khi mọi tài khoản đọc được; thông tin phòng LIVE vào kol_ads_lives. Chỉ đọc báo cáo, không ghi gì lên Ads.
 */
class KolAds
{
    public const API = 'https://business-api.tiktok.com/open_api/v1.3';
    private const DAYS = 30;
    private const CHUNK = 100;
    private const PAGE = 1000;
    private const MAX_PAGES = 100;

    /** @throws KolApiException */
    private static function api(string $token, string $path, array $params): array
    {
        foreach ([0, 2, 5, 15] as $wait) {
            if ($wait) sleep($wait);
            $q = array_map(fn ($v) => is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE), array_filter($params, fn ($v) => $v !== null));
            try {
                $res = Http::timeout(60)->withHeaders(['Access-Token' => $token])->get(self::API.$path, $q);
            } catch (\Throwable $e) {
                throw new KolApiException(KolApiException::NETWORK, 'network error ('.class_basename($e).')', userMessage: 'Lỗi mạng khi gọi TikTok Ads');
            }
            $d = $res->json();
            $code = (int) ($d['code'] ?? $res->status());
            if ($code === 0) return (array) ($d['data'] ?? []);
            $msg = mb_substr((string) ($d['message'] ?? 'HTTP '.$res->status()), 0, 300);
            if (! ($code === 40100 || ($code === 40000 && preg_match('/too frequent/i', $msg)))) throw new KolApiException($code, $msg);
        }
        throw new KolApiException(429, 'Ads rate limit');
    }

    private static function pages(string $token, string $path, array $params): array
    {
        $rows = [];
        for ($p = 1; $p <= self::MAX_PAGES; $p++) {
            if ($p > 1) usleep(300_000);
            $d = self::api($token, $path, $params + ['page' => $p, 'page_size' => self::PAGE]);
            array_push($rows, ...($d['list'] ?? []));
            if ($p >= (int) ($d['page_info']['total_page'] ?? 1)) return $rows;
        }
        throw new KolApiException(-4, 'report over '.self::MAX_PAGES.' pages');
    }

    private static function report(string $token, array $a, string $start, string $end, array $dims, array $metrics, array $filter): array
    {
        return self::pages($token, '/gmv_max/report/get/', ['advertiser_id' => $a['advertiserId'], 'store_ids' => [$a['storeId']], 'start_date' => $start, 'end_date' => $end,
            'dimensions' => $dims, 'metrics' => $metrics, 'filtering' => $filter]);
    }

    /** Kiểm tra token đọc được thông tin tài khoản quảng cáo (không ghi gì) */
    public static function probe(KolShop $shop): array
    {
        $token = $shop->ads_tokens['access_token'] ?? null;
        if (! $token) throw new KolApiException(KolApiException::NOT_CONNECTED, 'no ads token', userMessage: 'Chưa có token TikTok Ads');
        $ids = collect((array) $shop->ads_advertisers)->pluck('advertiserId')->filter()->values()->all();

        return self::api($token, '/advertiser/info/', ['advertiser_ids' => $ids, 'fields' => ['advertiser_id', 'name', 'currency', 'timezone']])['list'] ?? [];
    }

    /** Đồng bộ chi phí 30 ngày. @return array{skipped?:bool, failed?:int, rows?:int} */
    public static function sync(KolShop $shop): array
    {
        $token = $shop->ads_tokens['access_token'] ?? null;
        $advertisers = array_values(array_filter((array) $shop->ads_advertisers, fn ($a) => ! empty($a['storeId'])));
        if (! $token || ! $advertisers) return ['skipped' => true];
        $tz = 'Asia/Ho_Chi_Minh';
        $start = now($tz)->subDays(self::DAYS - 1)->toDateString();
        $end = now($tz)->toDateString();
        $usd = $shop->usd_vnd_rate ?: 26000;
        $fx = ['VND' => 1, 'USD' => $usd];
        $spus = KolProduct::where('kol_shop_id', $shop->id)->pluck('tiktok_product_id')->all();
        $metrics = ['cost', 'gross_revenue', 'orders'];
        $vnd = function (array $a, array $m, string $f) use ($fx) {
            $rate = $fx[strtoupper((string) ($m['currency'] ?? $a['currency'] ?? ''))] ?? null;
            if ($rate === null) throw new KolApiException(-5, 'currency has no VND rate');

            return (int) round((float) ($m[$f] ?? 0) * $rate);
        };
        $acc = [];
        $add = function (string $gk, array $a, array $r) use (&$acc, $vnd) {
            $cid = (string) ($r['dimensions'][$gk === 'item' ? 'item_id' : 'room_id'] ?? '');
            $day = substr((string) ($r['dimensions']['stat_time_day'] ?? ''), 0, 10);
            if ($cid === '' || $day === '' || ($cid === '-1' && $gk === 'room')) return;
            $kind = $gk;
            if ($cid === '-1') { $kind = 'product_card'; $cid = ''; }
            $k = "$day|$kind|$cid|{$a['advertiserId']}";
            $acc[$k] ??= ['day' => $day, 'kind' => $kind, 'content_id' => $cid, 'advertiser_id' => (string) $a['advertiserId'], 'cost' => 0, 'gross_revenue' => 0, 'orders' => 0];
            $acc[$k]['cost'] += $vnd($a, $r['metrics'] ?? [], 'cost');
            $acc[$k]['gross_revenue'] += $kind === 'product_card' ? 0 : $vnd($a, $r['metrics'] ?? [], 'gross_revenue');
            $acc[$k]['orders'] += (int) ($r['metrics']['orders'] ?? 0);
        };
        $failed = 0;
        $regularFailed = false;
        $spentLive = [];
        foreach ($advertisers as $a) {
            $gmvMax = [];
            try {
                foreach (['PRODUCT', 'LIVE'] as $type) {
                    $camp = self::report($token, $a, $start, $end, ['campaign_id'], ['cost'], ['gmv_max_promotion_types' => [$type]]);
                    $ids = array_values(array_filter(array_map(fn ($r) => (string) ($r['dimensions']['campaign_id'] ?? ''), $camp)));
                    foreach ($ids as $id) $gmvMax[$id] = true;
                    if ($type === 'LIVE') foreach ($camp as $r) if ((float) ($r['metrics']['cost'] ?? 0) > 0 && ! empty($r['dimensions']['campaign_id'])) $spentLive[] = [$a, (string) $r['dimensions']['campaign_id']];
                    foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                        if ($type === 'LIVE') {
                            foreach (self::report($token, $a, $start, $end, ['room_id', 'stat_time_day'], $metrics, ['campaign_ids' => $chunk]) as $r) $add('room', $a, $r);
                            continue;
                        }
                        foreach (array_chunk($spus, self::CHUNK) as $group) {
                            foreach (self::report($token, $a, $start, $end, ['item_id', 'stat_time_day'], $metrics, ['campaign_ids' => $chunk, 'item_group_ids' => $group]) as $r) $add('item', $a, $r);
                        }
                    }
                }
            } catch (KolApiException $e) {
                $failed++;
                KolApi::event($shop, 'ads_sync_failed', ['advertiserId' => $a['advertiserId'], 'code' => $e->tiktokCode, 'message' => $e->getMessage()]);
                continue;
            }
            // quảng cáo thường (ngoài GMV Max): không bắt buộc, lỗi thì giữ số cũ
            try {
                $rows = self::pages($token, '/report/integrated/get/', ['advertiser_id' => $a['advertiserId'], 'report_type' => 'BASIC', 'data_level' => 'AUCTION_AD',
                    'dimensions' => ['ad_id', 'stat_time_day'], 'metrics' => ['spend'], 'start_date' => $start, 'end_date' => $end]);
                $spent = array_values(array_filter($rows, fn ($r) => (float) ($r['metrics']['spend'] ?? 0) > 0 && ! empty($r['dimensions']['ad_id'])));
                $ads = [];
                foreach (array_chunk(array_values(array_unique(array_map(fn ($r) => (string) $r['dimensions']['ad_id'], $spent))), self::CHUNK) as $ids) {
                    foreach (self::pages($token, '/ad/get/', ['advertiser_id' => $a['advertiserId'], 'filtering' => ['ad_ids' => $ids], 'fields' => ['ad_id', 'campaign_id', 'tiktok_item_id']]) as $ad) {
                        if (! empty($ad['ad_id'])) $ads[(string) $ad['ad_id']] = $ad;
                    }
                }
                foreach ($spent as $r) {
                    $ad = $ads[(string) $r['dimensions']['ad_id']] ?? [];
                    if (isset($gmvMax[(string) ($ad['campaign_id'] ?? '')])) continue;
                    $day = substr((string) ($r['dimensions']['stat_time_day'] ?? ''), 0, 10);
                    if ($day === '') continue;
                    $cid = (string) ($ad['tiktok_item_id'] ?? '');
                    $k = "$day|ad|$cid|{$a['advertiserId']}";
                    $acc[$k] ??= ['day' => $day, 'kind' => 'ad', 'content_id' => $cid, 'advertiser_id' => (string) $a['advertiserId'], 'cost' => 0, 'gross_revenue' => 0, 'orders' => 0];
                    $acc[$k]['cost'] += $vnd($a, $r['metrics'], 'spend');
                }
            } catch (KolApiException $e) {
                $regularFailed = true;
                KolApi::event($shop, 'ads_regular_failed', ['advertiserId' => $a['advertiserId'], 'code' => $e->tiktokCode, 'message' => $e->getMessage()]);
            }
        }
        if ($failed) return ['failed' => $failed, 'rows' => 0];
        $kinds = $regularFailed ? ['item', 'room', 'product_card'] : ['item', 'room', 'product_card', 'ad'];
        $rows = array_values(array_filter($acc, fn ($r) => in_array($r['kind'], $kinds, true)));
        DB::transaction(function () use ($shop, $start, $end, $kinds, $rows) {
            KolAdsSpend::where('kol_shop_id', $shop->id)->whereBetween('day', [$start, $end])->whereIn('kind', $kinds)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                KolAdsSpend::insert(array_map(fn ($r) => $r + ['kol_shop_id' => $shop->id, 'created_at' => now()], $chunk));
            }
        });
        self::lives($shop, $token, $start, $end, $spentLive);
        $shop->forceFill(['ads_synced_at' => now()])->saveQuietly();

        return ['rows' => count($rows)];
    }

    /** Tên / giờ bắt đầu / thời lượng / trạng thái phòng LIVE của chiến dịch LIVE có chi tiêu (1 chiến dịch mỗi báo cáo) */
    private static function lives(KolShop $shop, string $token, string $start, string $end, array $campaigns): void
    {
        $text = fn ($v) => is_string($v) && trim($v) !== '' && $v !== '-' ? trim($v) : null;
        foreach ($campaigns as [$a, $cid]) {
            try {
                $rows = self::report($token, $a, $start, $end, ['room_id'], ['live_name', 'live_launched_time', 'live_duration', 'live_status'], ['campaign_ids' => [$cid]]);
            } catch (KolApiException $e) {
                KolApi::event($shop, 'ads_lives_failed', ['campaignId' => $cid, 'code' => $e->tiktokCode, 'message' => $e->getMessage()]);
                continue;
            }
            foreach ($rows as $r) {
                $room = (string) ($r['dimensions']['room_id'] ?? '');
                if ($room === '' || $room === '-1') continue;
                $launched = $text($r['metrics']['live_launched_time'] ?? null);
                KolAdsLive::updateOrInsert(['kol_shop_id' => $shop->id, 'room_id' => $room], ['advertiser_id' => (string) $a['advertiserId'],
                    'name' => Str::limit((string) $text($r['metrics']['live_name'] ?? null), 250, '') ?: null, 'launched_at' => $launched && strtotime($launched) ? date('Y-m-d H:i:s', strtotime($launched)) : null,
                    'duration' => $text($r['metrics']['live_duration'] ?? null), 'status' => $text($r['metrics']['live_status'] ?? null), 'updated_at' => now()]);
            }
        }
    }
}
