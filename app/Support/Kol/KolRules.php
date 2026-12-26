<?php

namespace App\Support\Kol;

use Illuminate\Support\Carbon;

/**
 * Luật thuần (không I/O) của Booking KOL, viết lại theo bản trước : đọc chỉ số creator marketplace,
 * chấm điểm, ánh xạ tin IM, chính sách nhắn tin TikTok + từ nhạy cảm, trạng thái mẫu ↔ giai đoạn deal, chương trình của đơn affiliate.
 */
final class KolRules
{
    public const GUARDRAILS = ['aiPerCreatorPerDay' => 3, 'minGapSeconds' => 120, 'aiPerTurn' => 2, 'shopImStop' => 9000, 'lockHours' => 24, 'lateDays' => 14];
    public const SCORING = ['gmv' => 40, 'postRate' => 25, 'engagement' => 20, 'audienceMatch' => 15];

    public const DEAL_STAGES = ['proposed', 'negotiating', 'agreed', 'sample_shipping', 'sample_received', 'delivering', 'done', 'cancelled'];
    public const SAMPLE_ACTIVE = ['PENDING', 'AWAITING_SHIPMENT', 'SHIPPED', 'CONTENT_PENDING'];
    public const SAMPLE_TERMINAL = ['COMPLETED', 'OPS_COMPLETED', 'REJECT_CANCELLED', 'OVERDUE_CANCELLED', 'UNFULFILL_CANCELLED', 'DEL_OPEN_COLLAB', 'SELLER_NOT_SHIP_CANCELLED',
        'WITHDRAW_CANCELLED', 'UNFULFILLABLE_CANCELLED', 'OPS_CANCELLED', 'OPS_FAILED'];
    public const SAMPLE_REJECT_REASONS = ['NOT_MATCH' => 'Không phù hợp', 'OFFLINE' => 'SP ngừng bán', 'OUT_OF_STOCK' => 'Hết hàng', 'OTHER' => 'Lý do khác'];

    public static function guardrails(?array $saved): array
    {
        return array_merge(self::GUARDRAILS, array_filter((array) $saved, fn ($v) => is_numeric($v)));
    }

    // ---------------------------------------------------------------- chỉ số creator

    private const MONEY = ['gmv30d', 'videoGmv', 'liveGmv', 'gpm', 'videoGpm', 'liveGpm', 'avgGmvPerBuyer'];
    private const APPROX_FIELDS = ['gmv_range', 'units_sold_range', 'avg_ec_live_uv', 'gpm_range', 'video_gpm_range', 'live_gpm_range', 'avg_gmv_per_buyer_range', 'avg_commission_rate_range'];
    private const FIELDS = [
        'followers' => ['follower_count'], 'gmv30d' => ['gmv', 'gmv_range'], 'videoGmv' => ['video_gmv'], 'liveGmv' => ['live_gmv'], 'gpm' => ['gpm', 'gpm_range'],
        'videoGpm' => ['video_gpm', 'video_gpm_range'], 'liveGpm' => ['live_gpm', 'live_gpm_range'], 'avgGmvPerBuyer' => ['avg_gmv_per_buyer', 'avg_gmv_per_buyer_range'],
        'unitsSold' => ['units_sold', 'units_sold_range'], 'avgVideoViews' => ['avg_ec_video_view_count', 'avg_ec_video_play_count'], 'avgLiveViews' => ['avg_ec_live_view_count', 'avg_ec_live_uv'],
        'engagementRate' => ['ec_video_engagement_rate'], 'liveEngagementRate' => ['ec_live_engagement_rate'], 'postRate' => ['post_rate'],
        'avgCommissionRate' => ['avg_commission_rate', 'avg_commission_rate_range'], 'ecVideos' => ['ec_video_count'], 'ecLives' => ['ec_live_count'],
        'promotedProducts' => ['promoted_product_num'], 'brandCollabs' => ['brand_collaboration_count'], 'avgVideoLikes' => ['avg_ec_video_like_count'],
        'avgVideoComments' => ['avg_ec_video_comment_count'], 'avgVideoShares' => ['avg_ec_video_share_count'], 'avgLiveLikes' => ['avg_ec_live_like_count'],
        'avgLiveComments' => ['avg_ec_live_comment_count'], 'avgLiveShares' => ['avg_ec_live_share_count'], 'pps' => ['pps', 'creator_profile.pps_score'], 'sampleScore' => ['creator_profile.sample_score'],
    ];

    private static function num(mixed $v): ?float
    {
        return $v === null || $v === '' || ! is_numeric($v) ? null : (float) $v;
    }

    private static function rangeValue(array $v): ?float
    {
        if (($a = self::num($v['amount'] ?? null)) !== null) return $a;
        $min = self::num($v['minimum_amount'] ?? null);
        $max = self::num($v['maximum_amount'] ?? null);

        return $min !== null && $max !== null ? ($min + $max) / 2 : null;
    }

    /**
     * Creator marketplace (dòng tìm kiếm / hồ sơ) → [metrics (tiền VND, tỉ lệ 1/100 %), các khoá là ước lượng (giữa khoảng)].
     *
     * @return array{0: array<string, float|int>, 1: list<string>}
     */
    public static function metrics(array $raw, int $usdVnd): array
    {
        $fx = ['VND' => 1, 'USD' => $usdVnd ?: 26000];
        $out = [];
        $approx = [];
        foreach (self::FIELDS as $key => $fields) {
            foreach ($fields as $f) {
                $v = data_get($raw, $f);
                if (is_array($v)) {
                    $n = self::rangeValue($v);
                    if ($n !== null && in_array($key, self::MONEY, true)) {
                        $rate = $fx[strtoupper((string) ($v['currency'] ?? 'VND'))] ?? null;
                        $n = $rate === null ? null : round($n * $rate);
                    }
                } else {
                    $n = self::num($v);
                }
                if ($n === null) continue;
                $out[$key] = $n == (int) $n ? (int) $n : $n;
                if (in_array($f, self::APPROX_FIELDS, true) || (is_array($v) && self::num($v['amount'] ?? null) === null)) $approx[] = $key;
                break;
            }
        }

        return [$out, $approx];
    }

    /** Giá trị mới đè giá trị đã lưu; ước lượng chỉ lấp chỗ trống / ước lượng cũ */
    public static function mergeMetrics(array $stored, array $incoming, array $incomingApprox): array
    {
        $approx = array_flip((array) ($stored['__approx'] ?? []));
        unset($stored['__approx']);
        foreach ($incoming as $k => $v) {
            if (in_array($k, $incomingApprox, true)) {
                if (array_key_exists($k, $stored) && ! isset($approx[$k])) continue;
                $approx[$k] = true;
            } else {
                unset($approx[$k]);
            }
            $stored[$k] = $v;
        }
        if ($approx) $stored['__approx'] = array_keys($approx);

        return $stored;
    }

    /** 0–100: GMV so với P90 trang kết quả, tỉ lệ đăng, tương tác, khớp khán giả — theo trọng số, chuẩn hoá trên phần có số */
    public static function score(array $m, ?float $audience, array $w, float $gmvP90): int
    {
        $w = array_merge(self::SCORING, $w);
        $c = fn ($x) => max(0, min(1, $x));
        $parts = [];
        if (isset($m['gmv30d'])) $parts[] = [$w['gmv'], $gmvP90 > 0 ? $c($m['gmv30d'] / $gmvP90) : 0];
        if (isset($m['postRate'])) $parts[] = [$w['postRate'], $c($m['postRate'] / 10000)];
        if (isset($m['engagementRate'])) $parts[] = [$w['engagement'], $c($m['engagementRate'] / 1000)];
        if ($audience !== null) $parts[] = [$w['audienceMatch'], $c($audience)];
        $total = array_sum(array_column($parts, 0));

        return $total > 0 ? (int) round(100 * array_sum(array_map(fn ($p) => $p[0] * $p[1], $parts)) / $total) : 0;
    }

    public static function p90(array $values): float
    {
        $v = array_values(array_filter($values, 'is_numeric'));
        sort($v);

        return $v ? (float) $v[(int) ceil(count($v) * 0.9) - 1] : 0.0;
    }

    /** Kết quả Check Creator Outreach Eligibility → ok / blocked */
    public static function eligibility(array $r): string
    {
        return ($r['is_blocked'] ?? null) === false && ($r['is_connected'] ?? null) === false && ($r['is_creator_follower_count_threshold_met'] ?? null) === true
            && ($r['is_creator_level_quota_available'] ?? null) === true ? 'ok' : 'blocked';
    }

    // ---------------------------------------------------------------- tin IM

    public static function parseContent(mixed $raw): array
    {
        if (is_array($raw)) return $raw;
        if (! is_string($raw)) return [];
        $v = json_decode($raw, true);

        return is_array($v) ? $v : ['content' => $v === null ? $raw : (string) $v];
    }

    /** 1 tin Get Creator Conversation Messages 202412 → dòng kol_messages (null = bỏ) */
    public static function message(array $raw, ?string $creatorImId): ?array
    {
        $b = $raw['message_body'] ?? [];
        $id = (string) ($b['id'] ?? '');
        $conv = (string) ($b['conversation_id'] ?? '');
        if ($id === '' || $conv === '') return null;
        $fromCreator = $creatorImId && (string) ($b['sender_id'] ?? '') === $creatorImId;
        $ts = (int) ($b['create_time'] ?? 0);

        return ['message_id' => $id, 'conversation_id' => $conv, 'msg_type' => mb_substr((string) ($b['type'] ?? 'TEXT'), 0, 40), 'content' => self::parseContent($b['content'] ?? null),
            'direction' => $fromCreator ? 'in' : 'out', 'sent_by' => $fromCreator ? 'creator' : 'human',
            'sent_at' => $ts > 0 ? Carbon::createFromTimestamp($ts, config('app.timezone')) : now(), 'index' => (string) ($raw['conversation_index'] ?? '')];
    }

    private const PREVIEW = ['PRODUCT_CARD' => '[Thẻ sản phẩm]', 'TARGET_COLLABORATION_CARD' => '[Thẻ lời mời]', 'FREE_SAMPLE_CARD' => '[Thẻ mẫu miễn phí]', 'IMAGE' => '[Ảnh]', 'EMOTICONS' => '[Biểu tượng cảm xúc]'];

    public static function preview(string $type, array $content): string
    {
        $text = is_string($content['content'] ?? null) ? $content['content'] : (is_string($content['title'] ?? null) ? $content['title'] : '');
        $s = $text !== '' ? $text : (self::PREVIEW[$type] ?? '['.$type.']');

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $s)), 0, 120);
    }

    // ---------------------------------------------------------------- chính sách nhắn tin

    private static function plain(string $t): string
    {
        return mb_strtolower(str_replace(['đ', 'Đ'], ['d', 'D'], (string) preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($t, \Normalizer::FORM_D))));
    }

    private const POLICY = [
        ['/\b(zalo|telegram|tele|whatsapp|viber|messenger|wechat|line app)\b/', 'mời qua kênh nhắn tin ngoài TikTok'],
        ['/\b(facebook|fb|instagram|insta|youtube|shopee|lazada|tiki)\b/', 'nhắc tới nền tảng khác'],
        ['/\b(so dien thoai|sdt|hotline|goi dien|lien he rieng|inbox rieng|ib rieng|nhan rieng)\b/', 'xin hoặc đưa liên hệ riêng'],
        ['/\b(so tai khoan|stk|chuyen khoan|ck truoc|ngan hang|momo|zalopay|vnpay|banking|tien mat)\b/', 'thanh toán ngoài TikTok'],
        ['/\b(ngoai san|ngoai tiktok|ngoai app|giao dich rieng|ban ngoai)\b/', 'giao dịch ngoài TikTok'],
    ];

    /** Điều tin vi phạm chính sách nhắn tin TikTok (SĐT, email, link ngoài, kênh / thanh toán ngoài) — [khớp, lý do] đầu tiên hoặc null */
    public static function policyIssue(string $text): ?array
    {
        $raw = preg_replace('/(^|[^\w.])@[\w.]+/u', '$1@', $text);
        if (preg_match('/(?:\+?84|\b0)[\s.-]?[35789](?:[\s.-]?\d){8}\b/', $raw, $m)) return [trim($m[0]), 'số điện thoại'];
        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.-]+/u', $raw, $m)) return [$m[0], 'email'];
        if (preg_match_all('/\b(?:https?:\/\/|www\.)\S+|\b[\w-]+\.(?:com|vn|net|org|me|io|ly|link|co|xyz|shop)(?:\/\S*)?\b/i', $raw, $ms)) {
            foreach ($ms[0] as $u) {
                $host = preg_split('#[/?\#]#', preg_replace('#^(https?://)?(www\.)?#i', '', $u))[0];
                if (! preg_match('/(^|\.)(tiktok\.com|tiktokshop\.com|tiktokglobalshop\.com)$/i', $host)) return [$u, 'link ngoài TikTok'];
            }
        }
        $flat = self::plain($raw);
        foreach (self::POLICY as [$re, $why]) if (preg_match($re, $flat, $m)) return [$m[0], $why];

        return null;
    }

    /** Lý do chặn gửi (hạn mức TikTok, ngưỡng IM của shop, từ nhạy cảm, chính sách) hoặc null */
    public static function sendBlock(string $text, int $imToday, int $shopImStop, array $words, bool $quota): ?string
    {
        if ($quota) return 'TikTok báo shop đã hết hạn mức request trong ngày (45101004), tạm dừng gửi tới 0h (giờ VN)';
        if ($imToday >= $shopImStop) return "Shop đã dùng $imToday/$shopImStop request tin nhắn hôm nay, tạm dừng gửi tới 0h (giờ VN)";
        $lower = mb_strtolower($text);
        foreach ($words as $w) if (trim($w) !== '' && str_contains($lower, mb_strtolower(trim($w)))) return 'Tin có từ nhạy cảm "'.trim($w).'", chưa gửi';
        if ($i = self::policyIssue($text)) return "Tin có {$i[1]} (\"{$i[0]}\"), trái chính sách nhắn tin của TikTok. Viết lại, giữ trao đổi trên TikTok";

        return null;
    }

    /** Mọi % trong câu (đơn vị 1/100 %): "20,5 %" → [2050] */
    public static function percentages(string $text): array
    {
        preg_match_all('/(\d+(?:[.,]\d+)?)(?:\s*[-–—]\s*(\d+(?:[.,]\d+)?))?\s*(?:%|％|phần\s+trăm)/iu', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) foreach ([1, 2] as $i) if (! empty($x[$i])) $out[] = (int) round((float) str_replace(',', '.', $x[$i]) * 100);

        return $out;
    }

    // ---------------------------------------------------------------- mẫu ↔ deal

    public static function sampleStage(string $status): ?string
    {
        return match (true) {
            in_array($status, ['AWAITING_SHIPMENT', 'SHIPPED'], true) => 'sample_shipping',
            in_array($status, ['CONTENT_PENDING', 'COMPLETED', 'OPS_COMPLETED'], true) => 'sample_received',
            default => null,
        };
    }

    /** Giai đoạn mới khi mẫu đẩy deal tiến lên (null = không lùi, không vượt quá giai đoạn mẫu) */
    public static function advance(string $current, string $target): ?string
    {
        $from = array_search($current, self::DEAL_STAGES, true);
        $to = array_search($target, self::DEAL_STAGES, true);
        $recv = array_search('sample_received', self::DEAL_STAGES, true);

        return $from === false || $from > $recv || $from >= $to ? null : $target;
    }

    public static function stagesBefore(string $stage): array
    {
        $i = array_search($stage, self::DEAL_STAGES, true);

        return $i === false ? [] : array_slice(self::DEAL_STAGES, 0, $i);
    }

    /** Chia số video / LIVE đã giao cho các deal (cũ trước), deal cuối nhận phần dư */
    public static function allocate(int $total, $deals): array
    {
        $open = collect($deals)->where('stage', '!=', 'cancelled')->sortBy('created_at')->values();
        $out = [];
        $left = max(0, $total);
        foreach ($open as $i => $d) {
            $share = $i === $open->count() - 1 ? $left : min($left, $d->target());
            $out[$d->id] = $share;
            $left -= $share;
        }

        return $out;
    }

    /** Chương trình của 1 SKU đơn affiliate: TAP campaign > target > open */
    public static function program(array $sku): array
    {
        $id = fn ($v) => (is_string($v) || is_int($v)) && (string) $v !== '' && (string) $v !== '0' ? (string) $v : '';
        foreach (['campaign' => 'campaign_id', 'target' => 'target_collaboration_id', 'open' => 'open_collaboration_id'] as $t => $k) {
            if ($id($sku[$k] ?? null) !== '') return [$t, $id($sku[$k])];
        }

        return ['none', ''];
    }

    /** Tên lời mời "<tên> · @username" ≤ 30 ký tự (TikTok từ chối tên dài hơn) */
    public static function invitationName(string $name, string $handle): string
    {
        $tag = mb_substr('@'.$handle, 0, 30);
        $room = 30 - mb_strlen(' · '.$tag);
        $head = $room > 0 ? trim(mb_substr(trim($name), 0, $room)) : '';
        if ($head !== '' && mb_strlen($head) < mb_strlen(trim($name)) && mb_substr(trim($name), mb_strlen($head), 1) !== ' ' && str_contains($head, ' ')) {
            $head = trim(mb_substr($head, 0, mb_strrpos($head, ' ')));
        }

        return $head !== '' ? $head.' · '.$tag : $tag;
    }
}
