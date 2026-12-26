<?php

namespace App\Support\Kol;

use App\Models\Kol\{KolConversation, KolCreator, KolDeal, KolInvitation, KolMessage, KolProduct, KolSample, KolShop};
use App\Support\{AiFeatures, AiUsage, Audit};
use Illuminate\Support\Facades\{Cache, Http};
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Thao tác thật lên TikTok của Booking KOL : nhắn IM (người gửi; AI chỉ soạn nháp để người duyệt), đánh dấu đọc / gắn sao / lưu trữ,
 * duyệt / từ chối mẫu, tìm KOC marketplace + chấm điểm + lưu, kiểm tra đủ điều kiện, gửi lời mời target collaboration (kiểm tra trùng, đối soát
 * khi không rõ kết quả), gỡ lời mời. Mọi thao tác ghi nhật ký (Audit); lỗi TikTok → InvalidArgumentException câu tiếng Việt cho CrudController / form.
 * Chỉ shop `live` (KolApi chặn ghi khi shop còn chạy ở hệ cũ).
 */
final class KolActions
{
    private const CONTENT_KEY = ['TEXT' => 'content', 'PRODUCT_CARD' => 'product_id', 'TARGET_COLLABORATION_CARD' => 'target_collaboration_id', 'FREE_SAMPLE_CARD' => 'apply_id'];

    private static function fail(KolApiException $e, bool $write = true): never
    {
        throw new InvalidArgumentException($write && $e->ambiguous() ? 'TikTok không trả lời, thao tác có thể đã được thực hiện. Xem lại trước khi làm lại' : $e->userMessage);
    }

    // ---------------------------------------------------------------- tin nhắn

    /** Chặn gửi: hạn mức TikTok, ngưỡng IM / ngày của shop, từ nhạy cảm, chính sách nhắn tin */
    public static function assertCanSend(KolShop $shop, string $text): void
    {
        $g = KolRules::guardrails($shop->guardrails);
        if ($why = KolRules::sendBlock($text, KolApi::imToday($shop), (int) $g['shopImStop'], (array) $shop->sensitive_words, KolApi::quotaReached($shop))) throw new InvalidArgumentException($why);
    }

    /** Gửi 1 tin (người): TEXT / thẻ SP / thẻ lời mời / thẻ mẫu. Trả tin đã lưu */
    public static function send(KolConversation $conv, string $type, string $value, string $sentBy = 'human'): KolMessage
    {
        $shop = $conv->shop;
        $key = self::CONTENT_KEY[$type] ?? throw new InvalidArgumentException('Loại tin không hỗ trợ');
        $value = trim($value);
        if ($value === '') throw new InvalidArgumentException($type === 'TEXT' ? 'Nhập nội dung tin nhắn' : 'Thiếu mã của thẻ');
        if ($type === 'TEXT' && mb_strlen($value) > 2000) throw new InvalidArgumentException('Tin nhắn tối đa 2.000 ký tự');
        self::assertCanSend($shop, $type === 'TEXT' ? $value : '');
        $content = [$key => $type === 'TEXT' ? $value : mb_substr($value, 0, 64)];
        try {
            $res = KolApi::call($shop, 'POST', '/affiliate_seller/202412/conversations/'.rawurlencode($conv->conversation_id).'/messages', [],
                ['msg_type' => $type, 'content' => json_encode($content, JSON_UNESCAPED_UNICODE)], ['im' => true]);
        } catch (KolApiException $e) {
            if ($e->tiktokCode === 16030100) $conv->forceFill(['ai_locked_until' => now()->addHours((int) KolRules::guardrails($shop->guardrails)['lockHours'])])->saveQuietly();
            self::fail($e);
        }
        $msg = Audit::quietly(fn () => KolMessage::create(['kol_shop_id' => $shop->id, 'kol_conversation_id' => $conv->id, 'conversation_id' => $conv->conversation_id,
            'message_id' => (string) ($res['message_id'] ?? '') ?: 'local:'.Str::uuid(), 'direction' => 'out', 'msg_type' => $type, 'content' => $content, 'sent_by' => $sentBy, 'sent_at' => now()]));
        Audit::quietly(fn () => $conv->update(['last_message_at' => now(), 'last_message_preview' => KolRules::preview($type, $content), 'needs_reply' => false]));
        Audit::log('Booking KOL: gửi '.mb_strtolower(KolMessage::TYPES[$type] ?? $type).' cho KOC '.$conv->name(), $conv, props: ['type' => $type, 'preview' => KolRules::preview($type, $content)]);

        return $msg;
    }

    /** Mở (hoặc lấy) hội thoại với KOC (Get Or Create Creator Conversation 202508) */
    public static function open(KolShop $shop, KolCreator $creator): KolConversation
    {
        try {
            $c = KolApi::call($shop, 'POST', '/affiliate_seller/202508/conversations', [], ['creator_open_id' => $creator->creator_user_id, 'only_need_conversation_id' => false], ['im' => true]);
        } catch (KolApiException $e) {
            self::fail($e);
        }
        $id = (string) ($c['conversation_id'] ?? '');
        if ($id === '') throw new InvalidArgumentException('TikTok không mở được hội thoại');

        return Audit::quietly(fn () => KolConversation::updateOrCreate(['kol_shop_id' => $shop->id, 'conversation_id' => $id], array_filter([
            'creator_user_id' => $creator->creator_user_id, 'kol_creator_id' => $creator->id, 'creator_im_id' => (string) ($c['creator_im_id'] ?? '') ?: null,
            'username' => (string) ($c['username'] ?? '') ?: $creator->username, 'avatar_url' => (string) ($c['avatar'] ?? '') ?: null], fn ($v) => $v !== null)));
    }

    public static function markRead(KolConversation $conv): void
    {
        if (! $conv->unread) return;
        try {
            $res = KolApi::call($conv->shop, 'POST', '/affiliate_seller/202412/conversatons/read', [], ['conversation_ids' => [$conv->conversation_id]]);
        } catch (KolApiException $e) {
            self::fail($e);
        }
        if (in_array($conv->conversation_id, array_map('strval', $res['failed_conversation_ids'] ?? []), true)) throw new InvalidArgumentException('TikTok chưa đánh dấu đã đọc, thử lại sau');
        $conv->update(['unread' => 0]);
    }

    /** Gắn sao / bỏ sao / lưu trữ lên TikTok (Update Conversation Status 202608); bỏ lưu trữ, AI, chuyển người chỉ ở hệ thống */
    public static function setStatus(KolConversation $conv, array $set): void
    {
        $call = function (string $action) use ($conv) {
            try {
                KolApi::call($conv->shop, 'POST', '/affiliate_seller/202608/conversations/'.rawurlencode($conv->conversation_id).'/status', [], ['action' => $action]);
            } catch (KolApiException $e) {
                self::fail($e);
            }
        };
        if (isset($set['starred']) && (bool) $set['starred'] !== $conv->starred) $call($set['starred'] ? 'STARRED' : 'UNSTARRED');
        if (! empty($set['archived']) && ! $conv->archived) $call('ARCHIVED');
        if (array_key_exists('escalated', $set)) $set['escalation_reason'] = $set['escalated'] ? 'Người xử lý đánh dấu' : null;
        $conv->update(array_intersect_key($set, array_flip(['starred', 'archived', 'ai_enabled', 'escalated', 'escalation_reason'])));
    }

    /**
     * AI soạn NHÁP trả lời (không gửi): người đọc, sửa, bấm gửi. Nháp nêu % hoa hồng khác mức hiện tại / vi phạm chính sách → cảnh báo kèm theo.
     * @return array{text: string, warnings: list<string>}
     */
    public static function aiDraft(KolConversation $conv): array
    {
        $shop = $conv->shop;
        $ai = AiFeatures::for('chat', $shop->company);
        if (! $ai['ok']) throw new InvalidArgumentException('Chưa có key AI cho công ty này (Cấu hình công ty › AI)');
        $history = $conv->messages()->latest('sent_at')->limit(20)->get()->reverse()
            ->map(fn ($m) => ($m->direction === 'in' ? 'KOC' : 'Shop').': '.KolRules::preview($m->msg_type, (array) $m->content))->join("\n");
        $rates = KolInvitation::where('kol_shop_id', $shop->id)->where('creator_user_id', $conv->creator_user_id)->where('status', 'sent')->get()
            ->flatMap(fn ($i) => collect((array) $i->products)->pluck('rate'))->filter()->unique()->values();
        $system = 'Bạn là nhân viên booking KOC của shop TikTok "'.$shop->label().'". Soạn 1 tin trả lời ngắn, lịch sự, tiếng Việt, cho tin mới nhất của KOC. '
            .'Không hứa tiền / cát-xê / hoa hồng mới (chỉ nhắc mức hiện tại nếu có: '.($rates->map(fn ($r) => KolProduct::rate((int) $r))->join(', ') ?: 'chưa có').'). '
            .'Không đưa số điện thoại, email, link hay kênh ngoài TikTok. Chỉ trả về nội dung tin.'.($shop->deal_policy ? "\nChính sách deal của shop:\n".$shop->deal_policy : '');
        try {
            if ($ai['provider'] === 'anthropic') {
                $res = Http::withHeaders(['x-api-key' => $ai['key'], 'anthropic-version' => '2023-06-01'])->timeout(60)
                    ->post($ai['base_url'].'/v1/messages', ['model' => $ai['model'], 'max_tokens' => 600, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $history ?: '(chưa có tin)']]]);
                $text = (string) collect($res->json('content') ?? [])->where('type', 'text')->pluck('text')->join('');
            } else {
                $res = Http::withToken($ai['key'])->timeout(60)->post($ai['base_url'].'/chat/completions', ['model' => $ai['model'], 'max_completion_tokens' => 600,
                    'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $history ?: '(chưa có tin)']]]);
                $text = (string) ($res->json('choices.0.message.content') ?? '');
            }
        } catch (\Throwable) {
            throw new InvalidArgumentException('Không gọi được AI, thử lại sau');
        }
        $u = (array) $res->json('usage');
        AiUsage::call('kol_draft', $ai['model'], $ai['provider'] === 'anthropic' ? $u : ['input_tokens' => $u['prompt_tokens'] ?? 0, 'output_tokens' => $u['completion_tokens'] ?? 0], $conv->id, $ai['provider']);
        $text = trim($text);
        if ($text === '') throw new InvalidArgumentException('AI không trả lời, thử lại sau');
        $warn = [];
        if (collect(KolRules::percentages($text))->diff($rates)->isNotEmpty()) $warn[] = 'Nháp có mức % khác hoa hồng hiện tại — đổi tiền / hoa hồng phải được duyệt, sửa trước khi gửi';
        if ($i = KolRules::policyIssue($text)) $warn[] = 'Nháp có '.$i[1].' ("'.$i[0].'") — trái chính sách TikTok';
        foreach ((array) $shop->sensitive_words as $w) if (trim($w) !== '' && str_contains(mb_strtolower($text), mb_strtolower(trim($w)))) $warn[] = 'Nháp có từ nhạy cảm "'.trim($w).'"';
        Audit::log('Booking KOL: AI soạn nháp trả lời KOC '.$conv->name().' (chưa gửi)', $conv, event: 'custom');

        return ['text' => $text, 'warnings' => $warn];
    }

    // ---------------------------------------------------------------- mẫu

    public static function reviewSample(KolSample $sample, string $decision, ?string $reason): void
    {
        if (! in_array($decision, ['APPROVE', 'REJECT'], true)) throw new InvalidArgumentException('Quyết định không hợp lệ');
        if ($decision === 'REJECT' && ! isset(KolRules::SAMPLE_REJECT_REASONS[$reason])) throw new InvalidArgumentException('Chọn lý do từ chối');
        if ($sample->status !== 'PENDING') throw new InvalidArgumentException('Yêu cầu mẫu này không còn chờ duyệt');
        if ($decision === 'APPROVE' && ($sample->tracking['isApprovable'] ?? null) === false) {
            throw new InvalidArgumentException('TikTok không cho duyệt yêu cầu này'.(($r = $sample->tracking['disapprovableReasons'] ?? []) ? ': '.implode(', ', $r) : ''));
        }
        try {
            KolApi::call($sample->shop, 'POST', '/affiliate_seller/202507/sample_applications/'.rawurlencode($sample->application_id).'/review', [],
                ['review_result' => $decision] + ($decision === 'REJECT' ? ['reject_reason' => $reason] : []));
        } catch (KolApiException $e) {
            if ($e->ambiguous()) KolApi::event($sample->shop, 'sample_review_unknown', ['applicationId' => $sample->application_id, 'decision' => $decision, 'by' => auth()->id()]);
            self::fail($e);
        }
        $old = $sample->status;
        Audit::quietly(fn () => $sample->update(['status' => $decision === 'APPROVE' ? 'AWAITING_SHIPMENT' : 'REJECT_CANCELLED']));
        Audit::log('Booking KOL: '.($decision === 'APPROVE' ? 'duyệt' : 'từ chối ('.KolRules::SAMPLE_REJECT_REASONS[$reason].')').' yêu cầu mẫu TikTok '.$sample->application_id,
            $sample, ['status' => $old], ['status' => $sample->status], 'status');
    }

    // ---------------------------------------------------------------- tìm KOC

    /**
     * Bộ lọc Search Creators: khoá form → lựa chọn hiển thị. GMV / số bán theo USD 30 ngày (TikTok chỉ cho khoảng); level lấy từ
     * Get Seller Search Creator Marketplace Advanced Filters (theo nước, nhớ 1 ngày), các bộ lọc khác giá trị cố định của API.
     */
    public const SEARCH_FILTERS = [
        'gmv' => ['GMV_RANGE_0_100' => '$0–100', 'GMV_RANGE_100_1000' => '$100–1K', 'GMV_RANGE_1000_10000' => '$1K–10K', 'GMV_RANGE_10000_AND_ABOVE' => '$10K+'],
        'units' => ['UNITS_SOLD_RANGE_0_10' => '0–10', 'UNITS_SOLD_RANGE_10_100' => '10–100', 'UNITS_SOLD_RANGE_100_1000' => '100–1K', 'UNITS_SOLD_RANGE_1000_AND_ABOVE' => '1K+'],
        'age' => ['AGE_RANGE_18_24' => '18–24', 'AGE_RANGE_25_34' => '25–34', 'AGE_RANGE_35_44' => '35–44', 'AGE_RANGE_45_54' => '45–54', 'AGE_RANGE_55_AND_ABOVE' => '55+'],
        'gender' => ['FEMALE' => 'Nữ', 'MALE' => 'Nam'],
        'commission' => ['LESS_THAN_20%' => 'dưới 20%', 'LESS_THAN_15%' => 'dưới 15%', 'LESS_THAN_10%' => 'dưới 10%', 'LESS_THAN_5%' => 'dưới 5%'],
        'agency' => ['AGENCY_MANAGED' => 'Thuộc agency / MCN', 'INDEPENDENT' => 'Độc lập'],
        'post_rate' => ['OK' => 'Khá', 'GOOD' => 'Tốt', 'BETTER' => 'Rất tốt'],
    ];

    /** Khoá form của trang Tìm KOC (giữ khi sang trang sau) */
    public const SEARCH_KEYS = ['keyword', 'min_followers', 'max_followers', 'gmv', 'units', 'adv', 'cat', 'age', 'gender', 'gender_pct', 'commission', 'agency',
        'post_rate', 'engagement', 'engagement_type', 'video_views', 'video_type', 'live_viewers', 'live_type', 'fast_growing', 'not_invited'];

    /** Chỉ số nội dung: khoá form → [trường mọi nội dung, trường nội dung gắn SP, tối đa]; API chỉ nhận 1 trong 2 trường mỗi cặp */
    public const CONTENT_FILTERS = [
        'engagement' => ['avg_engagement_rate', 'avg_shopable_engagement_rate', 20],
        'video_views' => ['avg_video_views', 'avg_shoppable_video_views', 100000],
        'live_viewers' => ['avg_live_avg_viewers_ge', 'avg_shoppable_live_avg_viewers_ge', 100000],
    ];

    /**
     * Bộ lọc nâng cao theo nước (Get Seller Search Creator Marketplace Advanced Filters 202601, không tính vào giới hạn tìm; nhớ 1 ngày):
     * creator_level / language / category_pro — nước nào không hỗ trợ thì không có khoá. Lỗi → chỉ level Lv. 0–8 (VN).
     * @return array<string, list<string>>
     */
    public static function advancedFilters(KolShop $shop): array
    {
        $fallback = ['creator_level' => array_map(fn ($i) => 'Lv. '.$i, range(0, 8))];
        try {
            $d = Cache::remember('kol:adv:'.$shop->id, 86400, fn () => KolApi::call($shop, 'POST', '/affiliate_seller/202601/marketplace_creators/search/filter', [], (object) [])['advanced_filters'] ?? []);
        } catch (KolApiException) {
            return $fallback;
        }
        $out = [];
        foreach ((array) $d as $k => $values) {
            if (in_array($k, ['creator_level', 'language', 'category_pro'], true) && ($v = array_values(array_filter((array) $values, 'is_string')))) $out[$k] = $v;
        }

        return $out ?: $fallback;
    }

    /**
     * Ngành hàng gốc + ngành con cấp 1 của TikTok (Get Categories 202309 — cùng mã với category_ids của creator; nhớ 1 ngày).
     * @return array<string, array{name: string, children: array<string, string>}>
     */
    public static function creatorCategories(KolShop $shop): array
    {
        try {
            $all = Cache::remember('kol:cats:'.$shop->id, 86400, fn () => collect(KolApi::call($shop, 'GET', '/product/202309/categories', [], null)['categories'] ?? [])
                ->map(fn ($c) => ['id' => (string) $c['id'], 'parent' => (string) ($c['parent_id'] ?? ''), 'name' => (string) ($c['local_name'] ?? $c['id'])])->all());
        } catch (KolApiException) {
            return [];
        }
        $all = collect($all);
        $roots = $all->where('parent', '0');

        return $roots->mapWithKeys(fn ($r) => [$r['id'] => ['name' => $r['name'], 'children' => $all->where('parent', $r['id'])->pluck('name', 'id')->all()]])->all();
    }

    /**
     * Thân request Search Creators từ form; giá trị ngoài danh sách bị bỏ. $adv = advancedFilters(), $cats = creatorCategories() để kiểm giá trị
     * (null = không kiểm, dùng khi test).
     */
    public static function searchBody(array $f, ?string $searchKey = null, ?array $adv = null, ?array $cats = null): array
    {
        $pick = fn (string $k) => array_values(array_intersect((array) ($f[$k] ?? []), array_keys(self::SEARCH_FILTERS[$k])));
        $one = fn (string $k) => isset(self::SEARCH_FILTERS[$k][$f[$k] ?? '']) ? $f[$k] : null;
        $followers = array_filter(['count_ge' => (int) ($f['min_followers'] ?? 0) ?: null, 'count_le' => (int) ($f['max_followers'] ?? 0) ?: null]);
        $gender = $one('gender') ? ['gender' => $f['gender'], 'percentage_ge' => max(0, min(100, (int) ($f['gender_pct'] ?? 0) ?: 50)) * 100] : null;
        $advanced = [];
        foreach (['creator_level', 'language', 'category_pro'] as $k) {
            $v = array_values(array_filter((array) ($f['adv'][$k] ?? []), fn ($x) => is_string($x) && $x !== '' && ($adv === null || in_array($x, $adv[$k] ?? [], true))));
            if ($v) $advanced[$k] = $v;
        }
        $category = [];
        foreach ((array) ($f['cat'] ?? []) as $v) { // "gốc" hoặc "gốc:con"
            [$parent, $child] = array_pad(explode(':', (string) $v, 2), 2, null);
            if (! preg_match('/^\d{1,20}$/', $parent) || ($child !== null && ! preg_match('/^\d{1,20}$/', $child))) continue;
            if ($cats !== null && (! isset($cats[$parent]) || ($child !== null && ! isset($cats[$parent]['children'][$child])))) continue;
            $category[$parent] ??= [];
            if ($child !== null) $category[$parent][] = $child;
        }
        $content = [];
        foreach (self::CONTENT_FILTERS as $k => [$all, $shoppable, $max]) {
            if (($f[$k] ?? '') !== '' && is_numeric($f[$k]) && ($n = max(0, min($max, (int) $f[$k])))) {
                $content[($f[$k === 'engagement' ? 'engagement_type' : ($k === 'video_views' ? 'video_type' : 'live_type')] ?? '') === 'shop' ? $shoppable : $all] = (string) $n;
            }
        }

        return array_filter([
            'keyword' => trim((string) ($f['keyword'] ?? '')) ?: null,
            'search_key' => $searchKey,
            'gmv_ranges' => $pick('gmv') ?: null,
            'units_sold_ranges' => $pick('units') ?: null,
            'advanced_filters' => $advanced ?: null,
            'category' => $category ? array_map(fn ($p, $children) => array_filter(['parent_category_id' => (string) $p, 'child_category_id_list' => array_values(array_unique($children)) ?: null]),
                array_keys($category), $category) : null,
            'follower_demographics' => array_filter(['count_range' => $followers ?: null, 'age_ranges' => $pick('age') ?: null, 'gender_distribution' => $gender]) ?: null,
            'affiliate_data' => array_filter(['avg_commission_rate' => $one('commission'), 'creator_agency_staus' => $one('agency'), 'post_rate' => $one('post_rate'),
                'is_fast_growing' => ! empty($f['fast_growing']) ?: null, 'not_invited_l90_days' => ! empty($f['not_invited']) ?: null]) ?: null,
            'content_performance' => $content ?: null,
        ]);
    }

    /**
     * Search Creators in Creator Marketplace 202608 (1 trang 20 KOC; đọc). Kết quả nhớ 30 phút theo người dùng để "Lưu" không tin dữ liệu trình duyệt gửi.
     * @return array{creators: list<array>, next: ?string, search_key: ?string}
     */
    public static function search(KolShop $shop, array $f, ?string $pageToken = null, ?string $searchKey = null): array
    {
        $body = self::searchBody($f, $searchKey, self::advancedFilters($shop), self::creatorCategories($shop));
        $cacheKey = 'kol:search:'.$shop->id.':'.md5(json_encode([$body, $pageToken]));
        try {
            $d = Cache::remember($cacheKey, 300, fn () => KolApi::call($shop, 'POST', '/affiliate_seller/202608/marketplace_creators/search', ['page_size' => 20, 'page_token' => $pageToken], $body));
        } catch (KolApiException $e) {
            self::fail($e, false);
        }
        $raws = collect($d['creators'] ?? [])->filter(fn ($c) => preg_match('/^[\w-]{6,80}$/', (string) ($c['creator_open_id'] ?? '')))->unique('creator_open_id')->values();
        $parsed = $raws->map(fn ($c) => KolRules::metrics($c, (int) $shop->usd_vnd_rate));
        $p90 = KolRules::p90($parsed->map(fn ($p) => $p[0]['gmv30d'] ?? null)->all());
        $saved = KolCreator::where('kol_shop_id', $shop->id)->whereIn('creator_user_id', $raws->pluck('creator_open_id')->map(fn ($x) => (string) $x)->all() ?: ['-'])->get()->keyBy('creator_user_id');
        $rows = $raws->map(fn ($c, $i) => ['creator_user_id' => (string) $c['creator_open_id'], 'username' => $c['username'] ?? null, 'nickname' => $c['nickname'] ?? null,
            'avatar_url' => $c['avatar']['url'] ?? null, 'metrics' => $parsed[$i][0], 'approx' => $parsed[$i][1], 'score' => KolRules::score($parsed[$i][0], null, (array) $shop->scoring, $p90),
            'mcn' => $c['creator_profile']['creator_bind_mcn_name'] ?? null, 'level' => $c['creator_profile']['creator_level'] ?? null,
            'saved' => (bool) $saved->get((string) $c['creator_open_id'])?->saved_at, 'id' => $saved->get((string) $c['creator_open_id'])?->id])->all();
        Cache::put('kol:found:'.$shop->id.':'.auth()->id(), collect(Cache::get('kol:found:'.$shop->id.':'.auth()->id(), []))->merge(collect($rows)->keyBy('creator_user_id'))->take(-500)->all(), 1800);

        return ['creators' => $rows, 'next' => $d['next_page_token'] ?? null, 'search_key' => $d['search_key'] ?? $searchKey];
    }

    /** Lưu KOC đã tìm (từ kết quả nhớ ở server) vào shop + nhóm */
    public static function saveFound(KolShop $shop, array $ids, ?int $groupId): int
    {
        $found = Cache::get('kol:found:'.$shop->id.':'.auth()->id(), []);
        $n = 0;
        foreach (array_unique($ids) as $id) {
            if (! $row = $found[$id] ?? null) continue;
            $c = KolCreator::firstOrNew(['kol_shop_id' => $shop->id, 'creator_user_id' => $id]);
            $metrics = KolRules::mergeMetrics((array) $c->metrics, $row['metrics'], $row['approx']);
            $c->fill(['username' => $row['username'] ?? $c->username, 'nickname' => $row['nickname'] ?? $c->nickname, 'avatar_url' => $row['avatar_url'] ?? $c->avatar_url,
                'metrics' => $metrics, 'followers' => (int) ($metrics['followers'] ?? 0), 'gmv30d' => (int) ($metrics['gmv30d'] ?? 0), 'score' => $row['score'],
                'mcn_name' => $row['mcn'] ?? $c->mcn_name, 'saved_at' => $c->saved_at ?? now()]);
            if ($groupId) $c->group_ids = array_values(array_unique([...(array) $c->group_ids, $groupId]));
            $c->save(); // Audited: tạo / sửa KOC ghi nhật ký
            $n++;
        }

        return $n;
    }

    /** Check Creator Outreach Eligibility 202610 (đọc), lưu kết quả theo ngày */
    public static function eligibility(KolShop $shop, array $creatorIds): array
    {
        try {
            $d = KolApi::call($shop, 'POST', '/affiliate_seller/202610/creator_outreach/eligibility/check', [], ['creator_infos' => array_map(fn ($id) => ['creator_open_id' => $id], array_values($creatorIds))]);
        } catch (KolApiException $e) {
            self::fail($e, false);
        }
        $out = [];
        foreach ($d['creator_eligibility_results'] ?? [] as $r) {
            $id = (string) ($r['creator_open_id'] ?? '');
            $out[$id] = KolRules::eligibility($r);
            KolCreator::where('kol_shop_id', $shop->id)->where('creator_user_id', $id)->update(['eligibility' => $out[$id] === 'ok' ? 'ok' : 'not_eligible', 'eligibility_at' => now()]);
        }

        return $out;
    }

    // ---------------------------------------------------------------- lời mời

    /**
     * Gửi lời mời hợp tác cho 1 KOC: kiểm tra trùng (có lời mời khác → dừng, giữ lời mời cũ) → tạo (1 KOC) → link → tin mở đầu + thẻ lời mời → deal.
     * $d: products [tiktok_product_id => % (vd 15)], name, expires (Y-m-d), free_sample, sample_exempt, message, deal {type, title, videos|sessions, hours, cast}.
     */
    public static function invite(KolCreator $creator, array $d): KolInvitation
    {
        $shop = $creator->shop;
        $contact = array_filter((array) $shop->seller_contact);
        if (! $contact) throw new InvalidArgumentException('Nhập email hoặc số điện thoại liên hệ của shop ở Shop & nhật ký › Cài đặt');
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') throw new InvalidArgumentException('Nhập tên lời mời');
        $end = \Illuminate\Support\Carbon::parse((string) ($d['expires'] ?? ''), config('app.timezone'))->endOfDay();
        if ($end->isPast()) throw new InvalidArgumentException('Hạn lời mời phải ở tương lai');
        $message = mb_substr(trim((string) ($d['message'] ?? '')), 0, 500);
        if ($message !== '' && ($i = KolRules::policyIssue($message))) throw new InvalidArgumentException("Tin mở đầu có {$i[1]} (\"{$i[0]}\"), trái chính sách nhắn tin của TikTok");
        $rates = [];
        foreach ((array) ($d['products'] ?? []) as $pid => $pct) {
            if ($pct === null || $pct === '') continue;
            $p = KolProduct::where('kol_shop_id', $shop->id)->where('tiktok_product_id', (string) $pid)->first();
            if (! $p || ! $p->on_sale) throw new InvalidArgumentException('Sản phẩm '.$pid.' không còn bán, làm mới danh sách SP');
            $rate = (int) round((float) str_replace(',', '.', (string) $pct) * 100);
            if (($p->min_rate !== null && $rate < $p->min_rate) || ($p->max_rate !== null && $rate > $p->max_rate)) throw new InvalidArgumentException('Hoa hồng '.KolProduct::rate($rate).' của "'.$p->name.'" ngoài khung sàn / trần');
            if ($rate < 100 || $rate > 8000) throw new InvalidArgumentException('Hoa hồng phải từ 1% đến 80%');
            $rates[] = ['productId' => $p->tiktok_product_id, 'rate' => $rate];
        }
        if (! $rates) throw new InvalidArgumentException('Chọn ít nhất 1 sản phẩm và mức hoa hồng');
        $ids = array_column($rates, 'productId');
        if (KolInvitation::where('kol_shop_id', $shop->id)->where('creator_user_id', $creator->creator_user_id)->where('status', 'unknown')->exists()) {
            throw new InvalidArgumentException('KOC có lời mời chưa rõ kết quả: bấm "Đối soát" trước khi gửi lại');
        }
        if (KolInvitation::where('kol_shop_id', $shop->id)->where('creator_user_id', $creator->creator_user_id)->where('status', 'sending')->where('updated_at', '>', now()->subMinutes(10))->exists()) {
            throw new InvalidArgumentException('Lời mời cho KOC này đang được gửi, thử lại sau ít phút');
        }
        $free = ! empty($d['free_sample']);
        $deal = array_filter((array) ($d['deal'] ?? []), fn ($v) => $v !== null && $v !== '');
        $inv = KolInvitation::create(['kol_shop_id' => $shop->id, 'creator_user_id' => $creator->creator_user_id, 'kol_creator_id' => $creator->id, 'products' => $rates,
            'free_sample' => $free, 'sample_approval_exempt' => $free && ! empty($d['sample_exempt']), 'status' => 'sending', 'source' => 'system',
            'name' => KolRules::invitationName($name, $creator->username ?: ($creator->nickname ?: $creator->creator_user_id)), 'pending_message' => $message ?: null, 'pending_deals' => $deal ? [$deal] : null]);
        $failed = function (string $why) use ($inv) {
            $inv->update(['status' => 'failed', 'error' => $why]);
            throw new InvalidArgumentException($why);
        };
        try {
            $chk = KolApi::call($shop, 'POST', '/affiliate_seller/202605/target_collaborations/conflicts/check', [], ['creator_open_id_list' => [$creator->creator_user_id], 'product_id_list' => $ids]);
        } catch (KolApiException $e) {
            $failed('Không kiểm tra được lời mời trùng: '.$e->userMessage);
        }
        if (! empty($chk['has_conflict']) || ! empty($chk['conflict_items'])) $failed('KOC đang có lời mời khác cho sản phẩm này (giữ lời mời cũ). Gỡ lời mời cũ trước nếu muốn gửi lại');
        $body = ['name' => $inv->name, 'end_time' => (string) $end->timestamp, 'products' => array_map(fn ($r) => ['id' => $r['productId'], 'target_commission_rate' => $r['rate']], $rates),
            'creator_user_open_ids' => [$creator->creator_user_id], 'seller_contact_info' => $contact,
            'free_sample_rule' => ['has_free_sample' => $free, 'is_sample_approval_exempt' => $inv->sample_approval_exempt]]
            + (! empty($deal['type']) ? ['preferred_content_type' => $deal['type'] === 'live' ? 'LIVE' : 'VIDEO'] : []);
        $warn = [];
        try {
            try {
                $created = KolApi::call($shop, 'POST', '/affiliate_seller/202508/target_collaborations', [], $body + ($message !== '' ? ['message' => $message] : []));
            } catch (KolApiException $e) {
                if ($message === '' || $e->tiktokCode !== KolApiException::INVALID_NAME_OR_MESSAGE) throw $e;
                $created = KolApi::call($shop, 'POST', '/affiliate_seller/202508/target_collaborations', [], $body);
                $warn[] = 'TikTok không nhận lời nhắn kèm lời mời, đã gửi lời mời không kèm lời nhắn';
            }
        } catch (KolApiException $e) {
            if ($e->ambiguous()) {
                $inv->update(['status' => 'unknown', 'error' => 'Không rõ TikTok đã tạo lời mời chưa. Bấm "Đối soát" trước khi gửi lại']);
                Audit::log('Booking KOL: gửi lời mời cho KOC '.$creator->name().' — chưa rõ kết quả', $inv, event: 'status');
                throw new InvalidArgumentException('TikTok không trả lời: không rõ lời mời đã tạo chưa. Bấm "Đối soát" ở lời mời trước khi gửi lại');
            }
            $failed($e->userMessage);
        }
        $tc = (string) ($created['target_collaboration']['id'] ?? '');
        if ($tc === '') {
            $failed(! empty($created['target_collaboration_conflicts']) ? 'Đã có lời mời cho nhà sáng tạo này (trùng lời mời)'
                : (! empty($created['invalid_open_id_list']) ? 'Nhà sáng tạo này không nhận được lời mời (TikTok từ chối)'
                : (! empty($created['invalid_product_id_list']) ? 'Có sản phẩm không mời được, kiểm tra trạng thái sản phẩm' : 'TikTok không trả về lời mời, kiểm tra trên Seller Center')));
        }
        return self::finish($inv, $tc, $warn);
    }

    /** Lời mời đã có trên TikTok: đánh dấu đã gửi, link, tin mở đầu + thẻ, deal từ dữ liệu chờ */
    private static function finish(KolInvitation $inv, string $tc, array $warn = []): KolInvitation
    {
        $shop = $inv->shop;
        $inv->update(['status' => 'sent', 'error' => null, 'target_collaboration_id' => $tc]);
        try {
            $link = KolApi::call($shop, 'POST', '/affiliate_seller/202509/target_collaboration/'.rawurlencode($tc).'/link')['link'] ?? null;
            if ($link) Audit::quietly(fn () => $inv->update(['link' => mb_substr($link, 0, 1000)]));
        } catch (KolApiException) {
            $warn[] = 'Chưa tạo được link lời mời';
        }
        $creator = $inv->creator ?? KolCreator::where('kol_shop_id', $shop->id)->where('creator_user_id', $inv->creator_user_id)->first();
        if ($inv->pending_message && $creator) {
            try {
                $conv = self::open($shop, $creator);
                self::send($conv, 'TEXT', $inv->pending_message);
                try { self::send($conv, 'TARGET_COLLABORATION_CARD', $tc); } catch (InvalidArgumentException) { $warn[] = 'Đã gửi tin mở đầu, chưa gửi được thẻ lời mời'; }
            } catch (InvalidArgumentException $e) {
                $warn[] = 'Chưa gửi được tin mở đầu: '.$e->getMessage();
            }
        }
        foreach ((array) $inv->pending_deals as $deal) {
            $live = ($deal['type'] ?? 'video') === 'live';
            KolDeal::create(['kol_shop_id' => $shop->id, 'creator_user_id' => $inv->creator_user_id, 'kol_creator_id' => $creator?->id, 'kol_invitation_id' => $inv->id, 'type' => $live ? 'live' : 'video',
                'title' => mb_substr(trim((string) ($deal['title'] ?? '')) ?: ($live ? 'Live' : 'Video'), 0, 255), 'cast_amount' => isset($deal['cast']) ? (int) $deal['cast'] : null,
                'commitment' => $live ? ['sessions' => (int) ($deal['sessions'] ?? 0), 'hoursPerSession' => (float) ($deal['hours'] ?? 0)] : ['videos' => (int) ($deal['videos'] ?? 0)],
                'due_date' => ! empty($deal['due']) ? $deal['due'] : null, 'stage' => 'proposed', 'product_ids' => array_column((array) $inv->products, 'productId'), 'payment' => ['status' => 'unpaid']]);
        }
        $inv->update(['pending_deals' => null, 'pending_message' => null, 'error' => $warn ? implode('. ', $warn) : null]);
        Audit::log('Booking KOL: gửi lời mời hợp tác "'.$inv->name.'" cho KOC '.($creator?->name() ?? $inv->creator_user_id), $inv, event: 'status',
            props: ['target_collaboration_id' => $tc, 'products' => $inv->products, 'warnings' => $warn]);

        return $inv;
    }

    /** Đối soát lời mời "chưa rõ": tìm lời mời cùng tên của KOC trên TikTok, tạo sau dòng này → nhận; không có → lỗi (gửi lại an toàn) */
    public static function reconcile(KolInvitation $inv): KolInvitation
    {
        if ($inv->status !== 'unknown' && ! ($inv->status === 'sending' && $inv->updated_at->lt(now()->subMinutes(10)))) throw new InvalidArgumentException('Chỉ đối soát được lời mời chưa rõ kết quả');
        try {
            $found = KolApi::call($inv->shop, 'POST', '/affiliate_seller/202508/target_collaborations/search', ['page_size' => 20],
                ['collaboration_status' => 'VALID', 'creator_user_open_id' => $inv->creator_user_id, 'search_param' => ['keyword_type' => 'TARGET_COLLABORATION_NAME', 'keyword' => (string) $inv->name]])['target_collaborations'] ?? [];
        } catch (KolApiException $e) {
            self::fail($e, false);
        }
        $tc = collect($found)->filter(fn ($c) => ($c['name'] ?? '') === $inv->name && ((int) ($c['create_time'] ?? 0)) >= $inv->created_at->timestamp - 300)
            ->sortByDesc('create_time')->first(fn ($c) => ! KolInvitation::where('kol_shop_id', $inv->kol_shop_id)->where('target_collaboration_id', (string) $c['id'])->exists());
        if ($tc) return self::finish($inv, (string) $tc['id'], ['Đối soát: đã tìm thấy lời mời trên TikTok']);
        $inv->update(['status' => 'failed', 'error' => 'Không thấy lời mời trên TikTok, có thể gửi lại']);
        Audit::log('Booking KOL: đối soát lời mời "'.$inv->name.'" — không có trên TikTok', $inv, event: 'status');

        return $inv;
    }

    /** Gỡ KOC khỏi lời mời (Remove Target Collaboration khi chỉ có 1 KOC, không thì Resolve Conflicts gỡ riêng KOC này) */
    public static function removeInvitation(KolInvitation $inv): void
    {
        if ($inv->status !== 'sent' || ! $inv->target_collaboration_id) throw new InvalidArgumentException('Chỉ gỡ được lời mời đã gửi');
        $shop = $inv->shop;
        try {
            $detail = KolApi::call($shop, 'GET', '/affiliate_seller/202508/target_collaborations/'.rawurlencode($inv->target_collaboration_id))['target_collaboration'] ?? null;
            $others = collect($detail['creators'] ?? [])->filter(fn ($c) => (string) ($c['creator_open_id'] ?? '') !== $inv->creator_user_id && in_array($c['collaboration_status'] ?? 'NORMAL', ['NORMAL', ''], true));
            if ($detail && $others->isEmpty()) {
                KolApi::call($shop, 'DELETE', '/affiliate_seller/202409/target_collaborations/'.rawurlencode($inv->target_collaboration_id));
            } else {
                $r = KolApi::call($shop, 'POST', '/affiliate_seller/202605/target_collaborations/conflicts/resolve', [],
                    ['conflict_items' => [['existing_collaboration_id' => $inv->target_collaboration_id, 'creator_open_id' => $inv->creator_user_id]]]);
                if (! empty($r['failed_items']) || empty($r['success_items'])) throw new InvalidArgumentException('TikTok không gỡ được KOC khỏi lời mời');
            }
        } catch (KolApiException $e) {
            self::fail($e);
        }
        $inv->update(['status' => 'removed']);
        Audit::log('Booking KOL: gỡ lời mời "'.$inv->name.'" trên TikTok', $inv, event: 'status');
    }
}
