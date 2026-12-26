<?php

namespace App\Support\Kol;

use App\Models\Kol\{KolContentStat, KolConversation, KolCreator, KolCreatorStat, KolDeal, KolInvitation, KolMessage, KolProduct, KolSample, KolShop};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Đồng bộ đọc Booking KOL từ TikTok Shop Affiliate , tin IM (30 phút + webhook), mẫu (30 phút — 19/12 giảm từ 5 / 10 phút vì 429 app-group; trạng thái
 * kết thúc 04:00), SP (03:00), hiệu quả lời mời (07:00), đơn affiliate (07:30), Ads (08:00), outreach (CN 13:00), token (30 phút). Upsert theo
 * khoá TikTok vào kol_* (dòng nhập từ hệ khác giữ legacy_id). Không ghi nhật ký từng dòng (thống kê thô); lỗi vào kol_events.
 */
class KolSync
{
    public const TASKS = ['messages' => 'Tin nhắn IM', 'samples' => 'Mẫu (đang xử lý)', 'samples_terminal' => 'Mẫu (đã kết thúc)', 'products' => 'SP affiliate',
        'promotion' => 'Video / LIVE theo lời mời', 'orders' => 'Đơn affiliate', 'ads' => 'TikTok Ads', 'outreach' => 'Outreach tuần', 'tokens' => 'Làm mới token'];

    /** Webhook TikTok Shop của module (Update Shop Webhook 202309) */
    public const WEBHOOK_TOPICS = ['NEW_MESSAGE_LISTENER', 'SELLER_DEAUTHORIZATION', 'UPCOMING_AUTHORIZATION_EXPIRATION'];

    public static function run(KolShop $shop, string $task): array
    {
        return match ($task) {
            'messages' => self::messages($shop),
            'samples' => self::samples($shop, KolRules::SAMPLE_ACTIVE),
            'samples_terminal' => self::samples($shop, KolRules::SAMPLE_TERMINAL),
            'products' => self::products($shop),
            'promotion' => self::promotion($shop),
            'orders' => self::orders($shop),
            'ads' => KolAds::sync($shop),
            'outreach' => self::outreach($shop),
            'tokens' => ['result' => KolApi::refreshIfDue($shop)],
            default => throw new \InvalidArgumentException('Không có việc đồng bộ '.$task),
        };
    }

    // ---------------------------------------------------------------- tin IM

    /** Tin mới nhất (1 phút) + trang hội thoại chưa đọc → đọc lại hội thoại có tin chưa lưu. $hints: [conversation_id => sender_im_id] (webhook) */
    public static function messages(KolShop $shop, array $hints = []): array
    {
        $targets = $hints;
        $newest = KolApi::call($shop, 'GET', '/affiliate_seller/202412/conversations/messages/list/newest');
        foreach ($newest['newest_message_list'] ?? [] as $m) {
            if ($id = (string) ($m['conversation_id'] ?? '')) $targets[$id] = (string) ($m['sender_id'] ?? '') ?: ($targets[$id] ?? null);
        }
        $meta = [];
        try {
            $d = KolApi::call($shop, 'GET', '/affiliate_seller/202412/conversations', ['page_size' => 50, 'conversation_status' => 'UNREAD', 'only_need_conversation_id' => 'false']);
            foreach ($d['conversations'] ?? [] as $c) if (($id = (string) ($c['id'] ?? '')) !== '') $meta[$id] = $c;
        } catch (KolApiException) {
        }
        foreach ($meta as $id => $m) {
            if (array_key_exists($id, $targets)) continue;
            $row = KolConversation::where('kol_shop_id', $shop->id)->where('conversation_id', $id)->first();
            if (! $row || (int) ($m['unread_count'] ?? 0) > $row->unread) $targets[$id] = null;
        }
        $fresh = 0;
        foreach ($targets as $id => $sender) {
            try {
                $fresh += self::conversation($shop, (string) $id, $meta[$id] ?? [], $sender);
            } catch (KolApiException) {
            }
        }

        return ['conversations' => count($targets), 'fresh' => $fresh];
    }

    /** Đọc trang mới nhất của 1 hội thoại, lưu tin chưa có (khử trùng theo message_id); trả số tin mới */
    public static function conversation(KolShop $shop, string $convId, array $meta = [], ?string $senderImId = null): int
    {
        $row = KolConversation::where('kol_shop_id', $shop->id)->where('conversation_id', $convId)->first();
        $imId = (string) ($meta['creator_im_id'] ?? '') ?: ($row?->creator_im_id ?: $senderImId);
        if (! $imId) {
            KolApi::event($shop, 'sync_skipped', ['conversationId' => $convId, 'reason' => 'creator_im_id unknown'], 'skip:'.$convId.':'.now()->format('YmdH'));

            return 0;
        }
        $page = KolApi::call($shop, 'GET', '/affiliate_seller/202412/conversation/'.rawurlencode($convId).'/messages', ['page_size' => 20]);
        $mapped = collect($page['messages'] ?? [])->map(fn ($m) => KolRules::message((array) $m, $imId))->filter(fn ($m) => $m && $m['conversation_id'] === $convId)
            ->sortBy(fn ($m) => [$m['sent_at']->timestamp, strlen($m['index']), $m['index']])->values();
        $known = KolMessage::where('kol_shop_id', $shop->id)->whereIn('message_id', $mapped->pluck('message_id')->all() ?: ['-'])->pluck('message_id')->flip();
        $username = (string) ($meta['username'] ?? '') ?: $row?->username;
        $creatorUserId = $row?->creator_user_id ?: ($username ? KolCreator::where('kol_shop_id', $shop->id)->whereRaw('lower(username) = ?', [mb_strtolower($username)])->value('creator_user_id') : null);

        return \App\Support\Audit::quietly(function () use ($shop, $convId, $meta, $row, $imId, $mapped, $known, $username, $creatorUserId) {
            $conv = $row ?? KolConversation::create(['kol_shop_id' => $shop->id, 'conversation_id' => $convId, 'creator_im_id' => $imId, 'ai_enabled' => false]);
            $fresh = [];
            foreach ($mapped as $m) {
                if (isset($known[$m['message_id']])) continue;
                // tin hệ thống vừa gửi chưa có message_id (local:…) → nhận id thật
                if ($m['direction'] === 'out') {
                    $local = KolMessage::where('kol_conversation_id', $conv->id)->where('message_id', 'like', 'local:%')->where('msg_type', $m['msg_type'])
                        ->whereBetween('sent_at', [$m['sent_at']->copy()->subMinutes(10), $m['sent_at']->copy()->addMinutes(10)])->get()
                        ->first(fn ($l) => json_encode((array) $l->content) === json_encode($m['content']));
                    if ($local) { $local->update(['message_id' => $m['message_id'], 'sent_at' => $m['sent_at']]); continue; }
                }
                unset($m['index']);
                KolMessage::create($m + ['kol_shop_id' => $shop->id, 'kol_conversation_id' => $conv->id]);
                $fresh[] = $m;
            }
            $newest = $mapped->last();
            $newestFresh = $newest && collect($fresh)->contains('message_id', $newest['message_id']);
            $freshIn = collect($fresh)->where('direction', 'in')->count();
            $cutoff = $shop->first_connected_at ?? $shop->connected_at;
            $preConnect = $newest && $cutoff && $newest['sent_at']->lt($cutoff);
            $set = array_filter(['creator_im_id' => $imId, 'username' => $username, 'avatar_url' => $meta['avatar'] ?? null, 'creator_user_id' => $creatorUserId,
                'kol_creator_id' => $creatorUserId ? KolCreator::where('kol_shop_id', $shop->id)->where('creator_user_id', $creatorUserId)->value('id') : null], fn ($v) => $v !== null && $v !== '');
            if ($newest && (! $conv->last_message_at || $newest['sent_at']->gte($conv->last_message_at))) {
                $set['last_message_at'] = $newest['sent_at'];
                $set['last_message_preview'] = KolRules::preview($newest['msg_type'], $newest['content']);
            }
            if ($freshIn) $set['ai_turn_count'] = 0;
            if ($newestFresh) $set['needs_reply'] = $newest['direction'] === 'in' && ! $preConnect;
            $set['unread'] = isset($meta['unread_count']) ? (int) $meta['unread_count'] : $conv->unread + $freshIn;
            $conv->update($set);

            return count($fresh);
        });
    }

    // ---------------------------------------------------------------- mẫu

    public static function samples(KolShop $shop, array $statuses): array
    {
        $deals = KolDeal::where('kol_shop_id', $shop->id)->get();
        $seen = $written = $failed = 0;
        foreach ($statuses as $status) {
            try {
                $token = null;
                for ($p = 0; $p < 20; $p++) {
                    $d = KolApi::call($shop, 'POST', '/affiliate_seller/202508/sample_applications/search', ['page_size' => 50, 'page_token' => $token], ['status' => $status]);
                    foreach ($d['sample_applications'] ?? [] as $raw) {
                        if (empty($raw['id']) || empty($raw['creator']['creator_open_id'])) continue;
                        $seen++;
                        if (self::sample($shop, $raw, $deals)) $written++;
                    }
                    if (! ($token = $d['next_page_token'] ?? null)) break;
                }
            } catch (KolApiException) {
                $failed++;
            }
        }
        if ($failed === count($statuses)) throw new \RuntimeException('Đồng bộ mẫu thất bại ở mọi trạng thái');
        if ($written) KolLinker::run();

        return compact('seen', 'written', 'failed');
    }

    private static function sample(KolShop $shop, array $raw, $deals): bool
    {
        $appId = (string) $raw['id'];
        $creator = (string) $raw['creator']['creator_open_id'];
        $product = isset($raw['product']['id']) ? (string) $raw['product']['id'] : null;
        $status = (string) ($raw['status'] ?? 'PENDING');
        $stage = KolRules::sampleStage($status);
        $prev = KolSample::where('kol_shop_id', $shop->id)->where('application_id', $appId)->first();
        $deal = ($prev?->kol_deal_id ? $deals->firstWhere('id', $prev->kol_deal_id) : null)
            ?? ($product ? $deals->filter(fn ($d) => $d->creator_user_id === $creator && in_array($product, (array) $d->product_ids, true)
                && in_array($d->stage, ['proposed', 'negotiating', 'agreed', 'sample_shipping'], true))->sortByDesc('created_at')->first() : null);
        $invitation = $prev?->kol_invitation_id ?? $deal?->kol_invitation_id;
        if (! $invitation && $product) {
            $invitation = KolInvitation::where('kol_shop_id', $shop->id)->where('creator_user_id', $creator)->where('status', 'sent')->latest()->get()
                ->first(fn ($i) => collect((array) $i->products)->contains(fn ($p) => (string) ($p['productId'] ?? '') === $product))?->id;
        }
        if ($deal && $stage && ($next = KolRules::advance($deal->stage, $stage))) {
            if (KolDeal::whereKey($deal->id)->whereIn('stage', KolRules::stagesBefore($next))->update(['stage' => $next, 'updated_at' => now()])) {
                \App\Support\Audit::force('Booking KOL: deal "'.$deal->title.'" chuyển giai đoạn theo mẫu TikTok', $deal, ['stage' => $deal->stage], ['stage' => $next], 'status');
                $deal->stage = $next;
            }
        }
        $old = (array) ($prev?->tracking ?? []);
        $snap = ['trackingNumber' => $raw['tracking_number'] ?? null, 'fulfillmentStatus' => $raw['fulfillment_status'] ?? null,
            'isApprovable' => is_bool($raw['is_approvable'] ?? null) ? $raw['is_approvable'] : null, 'disapprovableReasons' => array_values(array_filter((array) ($raw['disapprovable_reasons'] ?? []), 'is_string')),
            'approveExpiresAt' => $raw['approve_expiration_time'] ?? null, 'shipmentExpiresAt' => $raw['shipment_expiration_time'] ?? null, 'commissionRate' => isset($raw['commission_rate']) ? (string) $raw['commission_rate'] : null,
            'productTitle' => $raw['product']['title'] ?? null,
            'creator' => ['username' => $raw['creator']['username'] ?? null, 'nickname' => $raw['creator']['nickname'] ?? null, 'avatarUrl' => $raw['creator']['avatar_url'] ?? null,
                'followerCount' => $raw['creator']['follower_count'] ?? null]];
        if ($stage === 'sample_received' && $snap['fulfillmentStatus'] && $snap['fulfillmentStatus'] !== ($old['fulfillmentStatus'] ?? null)) {
            try {
                $f = KolApi::call($shop, 'POST', '/affiliate_seller/202409/sample_applications/'.rawurlencode($appId).'/fulfillments/search', [], []);
                $snap['contents'] = array_map(fn ($x) => ['id' => $x['content']['id'] ?? null, 'format' => $x['content']['format'] ?? null, 'url' => $x['content']['page_link'] ?? $x['content']['url'] ?? null,
                    'views' => $x['content']['view_count'] ?? null, 'orders' => $x['content']['paid_order_count'] ?? null], $f['fulfillments'] ?? []);
            } catch (KolApiException) {
                if (isset($old['contents'])) $snap['contents'] = $old['contents'];
            }
        } elseif (isset($old['contents'])) {
            $snap['contents'] = $old['contents'];
        }
        $data = ['creator_user_id' => $creator, 'kol_invitation_id' => $invitation, 'kol_deal_id' => $deal?->id ?? $prev?->kol_deal_id, 'tiktok_product_id' => $product,
            'status' => $status, 'tracking' => $snap, 'received_at' => $prev?->received_at ?? ($stage === 'sample_received' ? now() : null)];
        if ($prev && $prev->status === $status && $prev->kol_invitation_id == $data['kol_invitation_id'] && $prev->kol_deal_id == $data['kol_deal_id']
            && $prev->tiktok_product_id === $product && self::sameTracking($old, $snap + ['status' => $status])) return false;
        $model = $prev ?? new KolSample(['kol_shop_id' => $shop->id, 'application_id' => $appId]);
        // đổi trạng thái mẫu là thay đổi nghiệp vụ → ghi nhật ký (sync); tạo mới / đổi vận đơn thì không
        $oldStatus = $prev?->status;
        $model->fill($data);
        \App\Support\Audit::quietly(fn () => $model->save());
        if ($oldStatus && $oldStatus !== $status) \App\Support\Audit::force('Booking KOL: mẫu TikTok '.$appId.' đổi trạng thái', $model, ['status' => $oldStatus], ['status' => $status], 'status');

        return true;
    }

    /** So vận đơn / trạng thái mẫu, bỏ link ảnh đại diện (CDN ký lại mỗi lần đọc) và hạn duyệt / gửi (TikTok tính lại theo giờ đọc với mẫu đã xong) */
    private static function sameTracking(array $a, array $b): bool
    {
        unset($a['creator']['avatarUrl'], $b['creator']['avatarUrl']);
        if (! in_array($b['status'] ?? null, ['PENDING', 'AWAITING_SHIPMENT'], true)) unset($a['approveExpiresAt'], $b['approveExpiresAt'], $a['shipmentExpiresAt'], $b['shipmentExpiresAt']);
        unset($a['status'], $b['status']);

        return json_encode(self::sorted($a)) === json_encode(self::sorted($b));
    }

    private static function sorted(mixed $v): mixed
    {
        if (! is_array($v)) return $v;
        if (! array_is_list($v)) ksort($v);

        return array_map([self::class, 'sorted'], $v);
    }

    // ---------------------------------------------------------------- SP affiliate

    public static function products(KolShop $shop): array
    {
        $withImage = KolProduct::where('kol_shop_id', $shop->id)->whereNotNull('image_url')->pluck('tiktok_product_id')->flip();
        $seen = [];
        $token = null;
        $p = 0;
        \App\Support\Audit::quietly(function () use ($shop, $withImage, &$seen, &$token, &$p) {
            for (; $p < 40; $p++) {
                $d = KolApi::call($shop, 'POST', '/product/202502/products/search', ['page_size' => 50, 'page_token' => $token], ['status' => 'ACTIVATE']);
                foreach ($d['products'] ?? [] as $raw) {
                    $id = (string) ($raw['id'] ?? '');
                    if ($id === '') continue;
                    $price = $raw['skus'][0]['price'] ?? [];
                    $cur = (string) ($price['currency'] ?? 'VND');
                    $amount = $price['sale_price'] ?? $price['tax_exclusive_price'] ?? 0;
                    $row = KolProduct::firstOrNew(['kol_shop_id' => $shop->id, 'tiktok_product_id' => $id]);
                    $row->fill(['name' => mb_substr((string) ($raw['title'] ?? $id), 0, 500), 'price' => (int) round((float) $amount * (in_array($cur, ['VND', 'JPY', 'KRW', 'IDR'], true) ? 1 : 100)),
                        'currency' => $cur, 'on_sale' => true]);
                    if (! isset($withImage[$id])) {
                        try {
                            $full = KolApi::call($shop, 'GET', '/product/202309/products/'.rawurlencode($id));
                            $row->image_url = $full['main_images'][0]['urls'][0] ?? $full['main_images'][0]['thumb_urls'][0] ?? $row->image_url;
                        } catch (KolApiException) {
                        }
                    }
                    $row->save();
                    $seen[] = $id;
                }
                if ($p === 0 && ! $seen) { KolApi::event($shop, 'product_sync_empty'); return; }
                if (! ($token = $d['next_page_token'] ?? null)) break;
            }
        });
        // chỉ sau 1 lượt đủ trang mới đánh dấu ngừng bán
        $off = $seen && ! $token ? KolProduct::where('kol_shop_id', $shop->id)->where('on_sale', true)->whereNotIn('tiktok_product_id', $seen)->update(['on_sale' => false, 'updated_at' => now()]) : 0;
        KolLinker::run();

        return ['products' => count($seen), 'off_sale' => $off];
    }

    // ---------------------------------------------------------------- hiệu quả lời mời, outreach

    /** Số video / LIVE KOC đã làm theo lời mời → chia cho deal đang mở (không giảm, không đụng số người sửa tay); số SP KOC đã thêm giỏ */
    public static function promotion(KolShop $shop): array
    {
        $deals = KolDeal::where('kol_shop_id', $shop->id)->whereNotNull('kol_invitation_id')->whereNotIn('stage', ['done', 'cancelled'])->get();
        $invs = KolInvitation::whereIn('id', $deals->pluck('kol_invitation_id')->unique()->all() ?: [0])->where('status', 'sent')->whereNotNull('target_collaboration_id')->get();
        $updated = 0;
        foreach ($invs as $inv) {
            try {
                $d = KolApi::call($shop, 'POST', '/affiliate_seller/202608/target_collaborations/creator_promotion_details/query', [],
                    ['creator_user_open_id' => $inv->creator_user_id, 'invitation_group_id' => $inv->target_collaboration_id]);
                $details = $d['data']['product_details'] ?? $d['product_details'] ?? [];
                try {
                    $tc = KolApi::call($shop, 'GET', '/affiliate_seller/202508/target_collaborations/'.rawurlencode($inv->target_collaboration_id))['target_collaboration'] ?? [];
                    $me = collect($tc['creators'] ?? [])->first(fn ($c) => (string) ($c['creator_open_id'] ?? '') === $inv->creator_user_id);
                    if ($me) \App\Support\Audit::quietly(fn () => $inv->update(['showcase_count' => (int) ($me['showcase_product_count'] ?? 0)]));
                } catch (KolApiException) {
                }
                $totals = ['video' => array_sum(array_map(fn ($x) => (int) ($x['video_count'] ?? 0), $details)), 'live' => array_sum(array_map(fn ($x) => (int) ($x['live_count'] ?? 0), $details))];
                $all = KolDeal::where('kol_invitation_id', $inv->id)->get();
                foreach (['video', 'live'] as $type) {
                    $shares = KolRules::allocate($totals[$type], $all->where('type', $type));
                    foreach ($all->where('type', $type) as $deal) {
                        if (in_array($deal->stage, ['done', 'cancelled'], true) || $deal->delivered_manual) continue;
                        if (($shares[$deal->id] ?? 0) > $deal->delivered) {
                            $old = $deal->delivered;
                            \App\Support\Audit::quietly(fn () => $deal->update(['delivered' => $shares[$deal->id]]));
                            \App\Support\Audit::force('Booking KOL: deal "'.$deal->title.'" cập nhật số đã giao theo TikTok', $deal, ['delivered' => $old], ['delivered' => $shares[$deal->id]]);
                            $updated++;
                        }
                    }
                }
            } catch (KolApiException) {
            }
        }

        return ['invitations' => $invs->count(), 'updated' => $updated];
    }

    /** KOC đã "ghép" với shop trong tuần (trả lời / thêm SP) → deal Đề xuất chuyển Thương lượng */
    public static function outreach(KolShop $shop): array
    {
        $paired = [];
        $total = 0;
        for ($page = 1; $page <= 20; $page++) {
            $d = KolApi::call($shop, 'POST', '/affiliate_seller/202608/creator_outreach/records/query', [], ['page_index' => $page, 'page_size' => 50]);
            $list = $d['data']['connect_list'] ?? $d['connect_list'] ?? [];
            $total = (int) ($d['data']['total'] ?? $d['total'] ?? 0);
            foreach ($list as $r) if (! empty($r['is_paired']) && ! empty($r['creator_open_id'])) $paired[(string) $r['creator_open_id']] = true;
            if (count($list) < 50 || $page * 50 >= $total) break;
        }
        $moved = 0;
        foreach (KolDeal::where('kol_shop_id', $shop->id)->where('stage', 'proposed')->whereIn('creator_user_id', array_keys($paired) ?: ['-'])->get() as $deal) {
            if (KolDeal::whereKey($deal->id)->where('stage', 'proposed')->update(['stage' => 'negotiating', 'updated_at' => now()])) {
                \App\Support\Audit::force('Booking KOL: deal "'.$deal->title.'" chuyển Thương lượng (KOC đã phản hồi trên TikTok)', $deal, ['stage' => 'proposed'], ['stage' => 'negotiating'], 'status');
                $moved++;
            }
        }
        KolApi::event($shop, 'outreach_sync', ['total' => $total, 'paired' => count($paired), 'moved' => $moved]);

        return ['total' => $total, 'paired' => count($paired), 'moved' => $moved];
    }

    // ---------------------------------------------------------------- đơn affiliate

    /**
     * Đơn affiliate 14 ngày gần nhất (90 ngày lần đầu hệ thống đọc), cắt lát 7 ngày VN: lát đọc đủ trang thì thay số của các ngày đó trong
     * kol_creator_stats (ORDERS_DAY theo KOC × ngày) và kol_content_stats (ngày × nội dung × KOC × chương trình); lát chạm trần trang giữ số cũ.
     */
    public static function orders(KolShop $shop, ?int $days = null): array
    {
        $tz = 'Asia/Ho_Chi_Minh';
        $days ??= KolApi::event($shop, 'orders_first_run', [], 'opg') ? 90 : 14;
        $from = now($tz)->startOfDay()->subDays($days - 1);
        $now = now($tz);
        $rows = 0;
        $capped = [];
        for ($start = $from->copy(); $start->lt($now); $start->addDays(7)) {
            $end = $start->copy()->addDays(7)->min($now);
            $skus = self::orderSlice($shop, $start->timestamp, $end->timestamp);
            $d1 = $start->format('Ymd');
            $d2 = $end->copy()->subSecond()->format('Ymd');
            if ($skus === null) { $capped[] = $d1; KolApi::event($shop, 'orders_slice_capped', ['fromDay' => $d1, 'toDay' => $d2]); continue; }
            $byName = KolCreator::where('kol_shop_id', $shop->id)->whereNotNull('username')->get(['creator_user_id', 'username'])->mapWithKeys(fn ($c) => [mb_strtolower($c->username) => $c->creator_user_id]);
            $creator = [];
            $content = [];
            $counted = [];
            foreach ($skus as $s) {
                if ($id = $byName[mb_strtolower($s['username'])] ?? null) {
                    $k = $id.'|'.$s['day'];
                    $creator[$k] ??= ['creator_user_id' => $id, 'end_day' => $s['day'], 'orders' => [], 'gmv' => 0, 'commission' => 0, 'currency' => $s['currency']];
                    $creator[$k]['orders'][$s['order']] = true;
                    $creator[$k]['gmv'] += $s['gmv'];
                    $creator[$k]['commission'] += $s['commission'];
                }
                $k = implode('|', [$s['day'], $s['content_id'], $s['content_type'], $s['username'], $s['program'][0], $s['program'][1]]);
                $content[$k] ??= ['day' => Carbon::createFromFormat('Ymd', $s['day'])->toDateString(), 'content_id' => $s['content_id'], 'content_type' => mb_substr($s['content_type'], 0, 20),
                    'creator_username' => mb_substr($s['username'], 0, 100), 'program_type' => $s['program'][0], 'program_id' => $s['program'][1], 'orders' => 0, 'gmv' => 0, 'commission' => 0, 'ads_commission' => 0, 'currency' => $s['currency']];
                $ok = implode('|', [$s['day'], $s['content_id'], $s['content_type'], $s['username'], $s['order']]);
                if (! isset($counted[$ok])) { $counted[$ok] = true; $content[$k]['orders']++; }
                $content[$k]['gmv'] += $s['gmv'];
                $content[$k]['commission'] += $s['commission'];
                $content[$k]['ads_commission'] += $s['ads'];
            }
            DB::transaction(function () use ($shop, $d1, $d2, $creator, $content) {
                KolCreatorStat::where('kol_shop_id', $shop->id)->where('period', 'ORDERS_DAY')->whereBetween('end_day', [$d1, $d2])->delete();
                foreach (array_chunk(array_values($creator), 500) as $chunk) {
                    KolCreatorStat::insert(array_map(fn ($r) => ['kol_shop_id' => $shop->id, 'creator_user_id' => $r['creator_user_id'], 'period' => 'ORDERS_DAY', 'end_day' => $r['end_day'],
                        'videos' => 0, 'lives' => 0, 'orders' => count($r['orders']), 'gmv' => $r['gmv'], 'commission' => $r['commission'], 'currency' => $r['currency'], 'created_at' => now(), 'updated_at' => now()], $chunk));
                }
                KolContentStat::where('kol_shop_id', $shop->id)->whereBetween('day', [Carbon::createFromFormat('Ymd', $d1)->toDateString(), Carbon::createFromFormat('Ymd', $d2)->toDateString()])->delete();
                foreach (array_chunk(array_values($content), 500) as $chunk) {
                    KolContentStat::insert(array_map(fn ($r) => $r + ['kol_shop_id' => $shop->id, 'created_at' => now()], $chunk));
                }
            });
            $rows += count($content);
        }

        return ['days' => $days, 'rows' => $rows, 'capped' => $capped];
    }

    /** Mọi SKU của đơn tạo trong [start, end), null khi chạm trần 20 trang */
    private static function orderSlice(KolShop $shop, int $start, int $end): ?array
    {
        $amount = fn ($v) => is_array($v) && isset($v['amount']) && $v['amount'] !== '' ? (int) round((float) $v['amount'] * (in_array(strtoupper((string) ($v['currency'] ?? 'VND')), ['VND', 'JPY', 'KRW', 'IDR'], true) ? 1 : 100)) : 0;
        $pick = fn (array $s, string $a, string $b) => is_array($s[$a] ?? null) && isset($s[$a]['amount']) && $s[$a]['amount'] !== '' ? $s[$a] : ($s[$b] ?? null);
        $skus = [];
        $token = null;
        for ($p = 0; $p < 20; $p++) {
            $d = KolApi::call($shop, 'POST', '/affiliate_seller/202410/orders/search', ['page_size' => 100, 'page_token' => $token], ['create_time_ge' => $start, 'create_time_lt' => $end]);
            foreach ($d['orders'] ?? [] as $o) {
                $created = (int) ($o['create_time'] ?? 0);
                if (! $created || strtoupper((string) ($o['status'] ?? '')) === 'CANCELLED') continue;
                foreach ($o['skus'] ?? [] as $s) {
                    $user = ltrim((string) ($s['creator_username'] ?? ''), '@');
                    $program = KolRules::program($s);
                    if (($user === '' && $program[0] !== 'campaign') || strtolower((string) ($s['fully_return'] ?? '')) === 'yes') continue;
                    $qty = (int) ($s['quantity'] ?? 0);
                    $back = max((int) ($s['refunded_quantity'] ?? 0), (int) ($s['returned_quantity'] ?? 0));
                    if ($qty > 0 && $back >= $qty) continue;
                    $kept = $qty > 0 ? ($qty - $back) / $qty : 1;
                    $skus[] = ['username' => $user, 'order' => (string) $o['id'], 'day' => Carbon::createFromTimestamp($created, 'Asia/Ho_Chi_Minh')->format('Ymd'),
                        'gmv' => (int) round($amount($s['estimated_commission_base'] ?? null) * $kept),
                        'commission' => $amount($pick($s, 'actual_paid_commission', 'estimated_paid_commission')) + $amount($pick($s, 'actual_paid_partner_commission', 'estimated_paid_partner_commission')),
                        'ads' => $amount($pick($s, 'actual_paid_shop_ads_commission', 'estimated_paid_shop_ads_commission')),
                        'currency' => (string) ($s['estimated_commission_base']['currency'] ?? 'VND'), 'content_id' => (string) ($s['content_id'] ?? ''),
                        'content_type' => strtoupper((string) ($s['content_type'] ?? '') ?: 'UNKNOWN'), 'program' => $program];
                }
            }
            if (! ($token = $d['next_page_token'] ?? null)) return $skus;
        }

        return null;
    }

    // ---------------------------------------------------------------- webhook

    public static function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/webhooks/kol-tiktok';
    }

    /**
     * Đăng ký 3 chủ đề webhook về hệ thống. Địa chỉ đang giữ là của hệ cũ ($replace) thì thay; địa chỉ lạ khác thì không đè (báo xung đột).
     * @return array{registered: list<string>, conflicts: list<array>}
     */
    public static function registerWebhooks(KolShop $shop, array $replace = []): array
    {
        $address = self::webhookUrl();
        $current = KolApi::call($shop, 'GET', '/event/202309/webhooks')['webhooks'] ?? [];
        $out = ['registered' => [], 'conflicts' => []];
        foreach (self::WEBHOOK_TOPICS as $topic) {
            $held = rtrim((string) (collect($current)->firstWhere('event_type', $topic)['address'] ?? ''), '/');
            if ($held === $address) { $out['registered'][] = $topic; continue; }
            if ($held !== '' && ! in_array($held, $replace, true)) { $out['conflicts'][] = ['topic' => $topic, 'address' => $held]; continue; }
            KolApi::call($shop, 'PUT', '/event/202309/webhooks', [], ['address' => $address, 'event_type' => $topic]);
            $out['registered'][] = $topic;
        }
        if (in_array('NEW_MESSAGE_LISTENER', $out['registered'], true)) $shop->forceFill(['webhook_registered_at' => now()])->saveQuietly();
        KolApi::event($shop, $out['conflicts'] ? 'webhook_conflict' : 'webhook_registered', ['address' => $address] + $out);

        return $out;
    }
}
