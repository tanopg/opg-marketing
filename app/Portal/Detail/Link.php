<?php

namespace App\Portal\Detail;

/**
 * Liên kết trong trang chi tiết (thẻ trường / ô bảng của portal.crud.show-section): chỉ mang dữ liệu, thẻ <a> vẽ ở Blade
 * (portal.detail.link) với {{ }} — không ghép HTML ở PHP. href chỉ nhận http(s) hoặc đường dẫn tương đối, còn lại bỏ link, giữ nhãn.
 */
final class Link
{
    public readonly ?string $href;

    public function __construct(?string $href, public readonly string $label, public readonly bool $external = false)
    {
        $this->href = $href !== null && preg_match('#^(https?://|/(?!/))#i', $href) ? $href : null;
    }

    public static function to(?string $href, ?string $label, bool $external = false): ?self
    {
        return $label === null || $label === '' ? null : new self($href, $label, $external);
    }
}
