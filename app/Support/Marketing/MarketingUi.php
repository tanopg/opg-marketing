<?php

namespace App\Support\Marketing;

/**
 * nhãn tiếng Việt + màu cho trạng thái / kênh của module Marketing (dịch vụ marketing bên ngoài — không hiện tên nhà cung cấp).
 * Học cách hiển thị của dashboard dịch vụ (vòng đời bài: nháp → chờ duyệt → đã duyệt → lên lịch → đã đăng) — chỉ học thiết kế.
 */
final class MarketingUi
{
    /** Kênh: nhãn, chữ viết tắt, màu nền huy hiệu, giới hạn ký tự bài */
    public const PLATFORMS = [
        'facebook_page' => ['Facebook', 'f', '#1877F2', 63206],
        'instagram' => ['Instagram', 'IG', '#D62976', 2200],
        'tiktok' => ['TikTok', 'TT', '#111111', 2200],
        'youtube' => ['YouTube', 'YT', '#FF0000', 5000],
        'zalo_oa' => ['Zalo OA', 'Za', '#0068FF', 2000],
        'threads' => ['Threads', '@', '#333333', 500],
        'google_play' => ['Google Play', 'GP', '#01875F', 0],
        'app_store' => ['App Store', 'AS', '#0D96F6', 0],
    ];

    /** Kênh đăng bài được (chọn khi soạn) */
    public const POST_PLATFORMS = ['facebook_page', 'instagram', 'tiktok', 'youtube', 'zalo_oa', 'threads'];

    /** Vòng đời bài (lifecycle.state) → [nhãn, class tag] */
    public const LIFECYCLE = [
        'writing' => ['AI đang viết', 'p-tag-purple'], 'draft' => ['Nháp', 'p-tag-gray'], 'pending' => ['Chờ duyệt', 'p-tag-orange'],
        'rejected' => ['Bị trả lại', 'p-tag-red'], 'approved' => ['Đã duyệt', 'p-tag-blue'], 'scheduled' => ['Đã lên lịch', 'p-tag-purple'],
        'publishing' => ['Đang đăng', 'p-tag-blue'], 'sent' => ['Đã đăng', 'p-tag-green'], 'posted_manually' => ['Đã đăng tay', 'p-tag-green'],
        'failed' => ['Đăng lỗi', 'p-tag-red'], 'unknown' => ['Chưa rõ kết quả', 'p-tag-orange'], 'cancelled' => ['Đã huỷ', 'p-tag-gray'], 'archived' => ['Lưu trữ', 'p-tag-gray'],
    ];

    /** Cột công việc (status) */
    public const STATUS = ['todo' => ['Cần làm', 'p-tag-gray'], 'doing' => ['Đang làm', 'p-tag-blue'], 'review' => ['Chờ duyệt', 'p-tag-orange'],
        'done' => ['Xong', 'p-tag-green'], 'cancelled' => ['Đã huỷ', 'p-tag-gray']];

    public const TYPES = ['post' => 'Bài đăng', 'task' => 'Việc', 'outreach' => 'Mời creator', 'reply_batch' => 'Trả lời hàng loạt'];

    public const CAMPAIGN = ['writing' => ['AI đang viết', 'p-tag-purple'], 'failed' => ['Lỗi viết', 'p-tag-red'], 'needs_attention' => ['Cần xử lý', 'p-tag-red'],
        'needs_review' => ['Chờ duyệt', 'p-tag-orange'], 'running' => ['Đang chạy', 'p-tag-blue'], 'done' => ['Xong', 'p-tag-green'], 'draft' => ['Nháp', 'p-tag-gray'], 'archived' => ['Lưu trữ', 'p-tag-gray']];

    public const PUBLICATION = ['scheduled' => ['Đã lên lịch', 'p-tag-purple'], 'sending' => ['Đang gửi', 'p-tag-blue'], 'processing' => ['Nền tảng đang xử lý', 'p-tag-blue'],
        'sent' => ['Đã đăng', 'p-tag-green'], 'failed' => ['Lỗi', 'p-tag-red'], 'unknown' => ['Chưa rõ', 'p-tag-orange'], 'cancelled' => ['Đã huỷ', 'p-tag-gray']];

    public const INBOX_STATUS = ['open' => ['Mới', 'p-tag-orange'], 'replied' => ['Đã trả lời', 'p-tag-blue'], 'done' => ['Xong', 'p-tag-green'], 'ignored' => ['Bỏ qua', 'p-tag-gray']];

    public const INBOX_KIND = ['comment' => 'Bình luận', 'message' => 'Tin nhắn', 'review' => 'Đánh giá'];

    public const INBOX_CATEGORY = ['praise' => 'Khen', 'thanks_positive_review' => 'Cảm ơn đánh giá tốt', 'faq_brand_fact' => 'Hỏi thông tin thương hiệu',
        'question_other' => 'Câu hỏi khác', 'complaint' => 'Phàn nàn', 'negative_review' => 'Đánh giá xấu', 'price_promo' => 'Hỏi giá / khuyến mãi',
        'health_legal_money' => 'Sức khoẻ / pháp lý / tiền', 'personal_data' => 'Dữ liệu cá nhân', 'spam' => 'Spam', 'other' => 'Khác'];

    public const SENTIMENT = ['positive' => ['Tích cực', 'p-tag-green'], 'neutral' => ['Trung tính', 'p-tag-gray'], 'negative' => ['Tiêu cực', 'p-tag-red'], 'mixed' => ['Lẫn lộn', 'p-tag-orange']];

    public const REPLY = ['draft' => 'Nháp', 'pending_approval' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'sending' => 'Đang gửi', 'sent' => 'Đã gửi',
        'failed' => 'Lỗi', 'unknown' => 'Chưa rõ', 'cancelled' => 'Đã huỷ', 'rejected' => 'Bị từ chối', 'removed' => 'Đã gỡ'];

    public const ACCOUNT_STATUS = ['active' => ['Đang chạy', 'p-tag-green'], 'expired' => ['Hết hạn — cần nối lại', 'p-tag-red'], 'error' => ['Lỗi', 'p-tag-red'],
        'revoked' => ['Bị thu hồi', 'p-tag-red'], 'paused' => ['Tạm dừng', 'p-tag-gray']];

    public const TEAMMATES = ['strategy' => 'Chiến lược', 'content' => 'Nội dung', 'design' => 'Thiết kế', 'analyst' => 'Phân tích', 'community' => 'Cộng đồng'];

    public const PRIORITY = ['high' => 'Cao', 'normal' => 'Thường', 'low' => 'Thấp'];

    public static function platform(?string $k): array
    {
        $p = self::PLATFORMS[(string) $k] ?? [$k ? ucfirst(str_replace('_', ' ', $k)) : 'Chưa chọn kênh', '?', '#94A3B8', 0];

        return ['key' => $k, 'label' => $p[0], 'short' => $p[1], 'color' => $p[2], 'limit' => $p[3], 'icon' => \App\Support\BrandIcon::url($k)]; // icon: logo thật
    }

    /** [nhãn, class] từ bảng; khoá lạ → hiện nguyên khoá, màu xám */
    public static function tag(array $map, ?string $k): array
    {
        $v = $map[(string) $k] ?? null;

        return is_array($v) ? $v : [$v ?? ($k ?: '—'), 'p-tag-gray'];
    }

    /** Toàn bộ bảng nhãn cho JS (Alpine) */
    public static function forJs(): array
    {
        return ['platforms' => collect(self::PLATFORMS)->map(fn ($p, $k) => self::platform($k))->all(), 'postPlatforms' => self::POST_PLATFORMS,
            'lifecycle' => self::LIFECYCLE, 'status' => self::STATUS, 'publication' => self::PUBLICATION, 'campaign' => self::CAMPAIGN, 'reply' => self::REPLY,
            'inboxStatus' => self::INBOX_STATUS, 'inboxKind' => self::INBOX_KIND, 'inboxCategory' => self::INBOX_CATEGORY, 'sentiment' => self::SENTIMENT, 'priority' => self::PRIORITY];
    }
}
