<?php

namespace App\Support\Kol;

use RuntimeException;

/**
 * Lỗi gọi TikTok của Booking KOL: mã TikTok (-1 mạng, -2 chưa kết nối, 429 giới hạn) + câu tiếng Việt cho người dùng.
 * Thông điệp không bao giờ chứa URL / token / khoá (client tự làm sạch).
 */
class KolApiException extends RuntimeException
{
    /** Câu tiếng Việt theo mã TikTok mà module xử lý */
    public const TEXT = [
        429 => 'TikTok đang giới hạn số lần gọi, đợi khoảng 1 phút rồi thử lại',
        36009002 => 'TikTok đang chặn vì cả nhóm app dùng chung đã vượt giới hạn số lần gọi (mã 36009002). Lỗi phía TikTok, có thể kéo dài nhiều giờ; thử lại sau',
        16024019 => 'Nhà sáng tạo này không nhận lời mời (đã tắt hoặc không đủ điều kiện)',
        16024021 => 'Nhà sáng tạo đã đạt giới hạn lời mời hoặc số người theo dõi không phù hợp',
        16024022 => 'Đã gửi lời mời cho nhà sáng tạo này rồi (trùng lời mời)',
        50001703 => 'Tin nhắn bị TikTok chặn (nội dung không hợp lệ), chưa gửi',
        16030100 => 'Đã vượt giới hạn tin nhắn của shop, tạm khoá gửi tin',
        16030101 => 'Cuộc trò chuyện chưa thể trả lời (nhà sáng tạo chưa nhắn trước)',
        45101004 => 'TikTok báo shop đã hết hạn mức request trong ngày, thử lại vào ngày mai',
        36009003 => 'TikTok đang bận, vui lòng thử lại sau',
        98001004 => 'TikTok không nhận tên lời mời hoặc lời nhắn đi kèm (nội dung không hợp lệ)',
    ];

    public const NETWORK = -1;
    public const NOT_CONNECTED = -2;
    public const QUOTA = 45101004;
    public const INVALID_NAME_OR_MESSAGE = 98001004;

    public function __construct(public int $tiktokCode, string $message, public ?string $requestId = null, public ?string $userMessage = null)
    {
        parent::__construct('TikTok '.$tiktokCode.': '.$message);
        $this->userMessage = $userMessage ?: (self::TEXT[$tiktokCode] ?? ($message ?: 'Lỗi TikTok không xác định'));
    }

    /** Ghi có thể đã được TikTok áp dụng dù không đọc được trả lời (mạng / 5xx / 2xx không phải JSON) */
    public function ambiguous(): bool
    {
        return $this->tiktokCode === self::NETWORK || ($this->tiktokCode >= 500 && $this->tiktokCode < 600) || ($this->tiktokCode >= 200 && $this->tiktokCode < 300);
    }
}
