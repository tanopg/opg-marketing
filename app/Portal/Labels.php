<?php

namespace App\Portal;

/** Nhãn tiếng Việt cho tên cột (trang chi tiết tự sinh, xuất CSV). Thiếu thì đoán từ tên cột. */
class Labels
{
    public const MAP = [
        'return_kind' => 'Hoàn / trả', 'picking_type_code' => 'Mã loại phiếu', 'location_src' => 'Từ vị trí', 'location_dest' => 'Đến vị trí', 'return_of' => 'Hoàn của phiếu', 'return_of_erp_id' => 'ID phiếu gốc', 'return_reason' => 'Lý do trả', 'amilo_ir' => 'IR Amilo', 'amilo_ir_type' => 'Loại IR Amilo', 'qty_done' => 'SL thực', 'warehouse' => 'Kho', 'scheduled_date' => 'Ngày dự kiến', 'date_done' => 'Ngày hoàn tất', 
        'id' => 'ID', 'uuid' => 'UUID', 'code' => 'Mã', 'name' => 'Tên', 'title' => 'Tiêu đề', 'slug' => 'Đường dẫn', 'sku' => 'SKU',
        'email' => 'Email', 'phone' => 'SĐT', 'address' => 'Địa chỉ', 'province' => 'Tỉnh / thành', 'district' => 'Quận / huyện', 'ward' => 'Phường / xã',
        'description' => 'Mô tả', 'short_description' => 'Mô tả ngắn', 'content' => 'Nội dung', 'note' => 'Ghi chú', 'notes' => 'Ghi chú', 'reason' => 'Lý do',
        'status' => 'Trạng thái', 'type' => 'Loại', 'kind' => 'Loại', 'role' => 'Vai trò', 'level' => 'Mức', 'priority' => 'Ưu tiên', 'sort' => 'Thứ tự', 'sort_order' => 'Thứ tự', 'position' => 'Vị trí',
        'is_active' => 'Đang hoạt động', 'is_featured' => 'Nổi bật', 'is_default' => 'Mặc định', 'active' => 'Đang hoạt động', 'enabled' => 'Bật',
        'price' => 'Giá', 'sale_price' => 'Giá khuyến mãi', 'cost' => 'Giá vốn', 'cost_price' => 'Giá vốn', 'amount' => 'Số tiền', 'total' => 'Tổng tiền', 'subtotal' => 'Tạm tính',
        'discount' => 'Giảm giá', 'shipping_fee' => 'Phí vận chuyển', 'shipping_discount' => 'Giảm phí vận chuyển', 'fee' => 'Phí', 'fee_percent' => '% phí', 'vat_rate' => 'Thuế VAT (%)',
        'quantity' => 'Số lượng', 'qty' => 'Số lượng', 'stock' => 'Tồn', 'on_hand' => 'Thực có', 'reserved' => 'Đang giữ', 'unit' => 'Đơn vị tính',
        'weight_gram' => 'Khối lượng (g)', 'length_cm' => 'Dài (cm)', 'width_cm' => 'Rộng (cm)', 'height_cm' => 'Cao (cm)', 'barcode' => 'Mã vạch',
        'image' => 'Ảnh', 'thumbnail' => 'Ảnh đại diện', 'avatar' => 'Ảnh đại diện', 'logo' => 'Logo', 'logo_url' => 'Logo', 'cover_url' => 'Ảnh bìa', 'banner' => 'Ảnh bìa', 'images' => 'Ảnh', 'video_url' => 'Video', 'url' => 'Đường dẫn', 'website' => 'Website',
        'user_id' => 'Người dùng', 'customer_id' => 'Khách hàng', 'store_id' => 'Gian hàng', 'brand_id' => 'Thương hiệu', 'category_id' => 'Danh mục', 'product_id' => 'Sản phẩm',
        'product_variant_id' => 'Biến thể', 'variant_id' => 'Biến thể', 'order_id' => 'Đơn hàng', 'order_item_id' => 'Dòng đơn', 'warehouse_id' => 'Kho', 'parent_id' => 'Cấp cha',
        'connector_id' => 'Kết nối', 'manufacturer_id' => 'Hãng sản xuất', 'coupon_id' => 'Phiếu giảm giá', 'payout_id' => 'Hoá đơn đối soát', 'created_by' => 'Người tạo', 'updated_by' => 'Người sửa',
        'approved_by' => 'Người duyệt', 'approved_at' => 'Duyệt lúc', 'approval_status' => 'Trạng thái duyệt', 'rejected_reason' => 'Lý do từ chối', 'reject_reason' => 'Lý do từ chối',
        'created_at' => 'Tạo lúc', 'updated_at' => 'Cập nhật lúc', 'deleted_at' => 'Xoá lúc', 'starts_at' => 'Bắt đầu', 'ends_at' => 'Kết thúc', 'start_at' => 'Bắt đầu', 'end_at' => 'Kết thúc',
        'expires_at' => 'Hết hạn', 'paid_at' => 'Thanh toán lúc', 'completed_at' => 'Hoàn tất lúc', 'cancelled_at' => 'Huỷ lúc', 'delivered_at' => 'Giao lúc', 'shipped_at' => 'Gửi hàng lúc',
        'last_login_at' => 'Đăng nhập gần nhất', 'email_verified_at' => 'Xác minh email lúc', 'phone_verified_at' => 'Xác minh SĐT lúc', 'locked_at' => 'Khoá lúc', 'lock_reason' => 'Lý do khoá',
        'must_change_password' => 'Bắt đổi mật khẩu', 'birthday' => 'Ngày sinh', 'gender' => 'Giới tính', 'points' => 'Điểm', 'rank_points' => 'Điểm hạng', 'tier' => 'Hạng', 'tier_id' => 'Hạng',
        'partner_type' => 'Nhóm đối tác', 'referral_code' => 'Mã giới thiệu', 'referred_by' => 'Người giới thiệu', 'ref_code' => 'Mã giới thiệu',
        'bank_name' => 'Ngân hàng', 'bank_account' => 'Số tài khoản', 'bank_account_name' => 'Chủ tài khoản', 'bank_branch' => 'Chi nhánh', 'tax_code' => 'Mã số thuế', 'id_number' => 'CCCD',
        'company_name' => 'Tên công ty', 'contact_name' => 'Người liên hệ', 'commission_rate' => '% hoa hồng', 'commission_percent' => '% hoa hồng', 
        'payment_method' => 'Thanh toán', 'payment_status' => 'Trạng thái thanh toán', 'external_status' => 'Trạng thái gốc', 'recipient_name' => 'Người nhận', 'recipient_phone' => 'SĐT người nhận', 'recipient_address' => 'Địa chỉ nhận', 'recipient_province' => 'Tỉnh / thành nhận', 'status_times' => 'Mốc trạng thái', 'external_number' => 'Mã bên ngoài', 'external_id' => 'ID bên ngoài', 'record_owner' => 'Chủ dữ liệu', 'ordered_at' => 'Ngày đặt', 'return_kind' => 'Hàng hoàn', 'origin' => 'Chứng từ gốc', 'location_src' => 'Vị trí nguồn', 'location_dest' => 'Vị trí đích', 'payload_hash' => 'Mã kiểm tra thay đổi', 'return_of_id' => 'Trả của phiếu', 'kind' => 'Loại', 'carrier' => 'Đơn vị vận chuyển', 'channel' => 'Kênh',
        'coupon_code' => 'Mã giảm giá', 'utm_source' => 'Nguồn (utm)', 'utm_campaign' => 'Chiến dịch (utm)', 'ip' => 'IP', 'user_agent' => 'Trình duyệt',
        'rating' => 'Số sao', 'comment' => 'Bình luận', 'reply' => 'Phản hồi', 'question' => 'Câu hỏi', 'answer' => 'Trả lời', 'is_visible' => 'Hiển thị', 'is_hidden' => 'Ẩn',
        'settings' => 'Cài đặt', 'meta' => 'Dữ liệu thêm', 'data' => 'Dữ liệu kèm theo', 'payload' => 'Dữ liệu gốc', 'raw' => 'Dữ liệu gốc', 'context' => 'Ngữ cảnh', 'tags' => 'Nhãn', 'options' => 'Tuỳ chọn',
        'seo_title' => 'Tiêu đề SEO', 'seo_description' => 'Mô tả SEO', 'seo_keywords' => 'Từ khoá SEO', 'external_id' => 'ID ngoài', 'external_sku' => 'SKU ngoài', 'provider' => 'Nhà cung cấp',
        'product_type' => 'Loại sản phẩm', 'sale_ok' => 'Có thể bán', 'purchase_ok' => 'Có thể mua', 'is_storable' => 'Quản lý tồn', 'source' => 'Nguồn',
        'avatar_url' => 'Ảnh đại diện', 'bank_holder' => 'Chủ tài khoản', 'bank_account_holder' => 'Chủ tài khoản', 'google_id' => 'Google', 'tier_code' => 'Mã hạng', 'tier_locked_until' => 'Giữ hạng đến',
        'password_changed_at' => 'Đổi mật khẩu lúc', 'mcn_share_percent' => '% chia MCN', 'store_role' => 'Vai trò trong shop', 'organization_name' => 'Tên tổ chức', 'payee_type' => 'Loại người nhận',
        'id_card' => 'CCCD', 'cccd' => 'CCCD', 'id_issued_at' => 'Ngày cấp CCCD', 'id_issued_place' => 'Nơi cấp CCCD', 'last_seen_at' => 'Hoạt động gần nhất', 'referrer_id' => 'Người giới thiệu',
        // ERP mirror, kho, đơn
        'display_name' => 'Tên hiển thị', 'uom' => 'Đơn vị tính', 'volume' => 'Thể tích (m³)',
        'invoice_name' => 'Tên trên hoá đơn', 'image_url' => 'Ảnh (URL)', 'synced_at' => 'Đồng bộ lúc', 'company_id' => 'Công ty',
        'complete_name' => 'Đường dẫn danh mục',
        'applied_on' => 'Áp cho', 'compute_price' => 'Cách tính giá', 'fixed_price' => 'Giá cố định', 'percent_price' => '% giảm', 'min_quantity' => 'SL tối thiểu', 'date_start' => 'Từ ngày', 'date_end' => 'Đến ngày', 'tax_included' => 'Gồm VAT', 'tax_mode' => 'Cách tính thuế',
        'lot_id' => 'Lô', 'to_warehouse_id' => 'Kho nhận', 'stock_voucher_id' => 'Phiếu kho', 'qty_delta' => 'Nhập / xuất', 'on_hand_after' => 'Tồn sau', 'unit_cost' => 'Giá vốn đơn vị', 'avg_cost' => 'Giá vốn bình quân',
        'document_date' => 'Ngày chứng từ', 'goods_type' => 'Loại hàng', 'sold_count' => 'Đã bán', 'offer_group' => 'Mã nhóm so sánh', 'related_mode' => 'Kiểu SP liên quan', 'warranty_months' => 'Bảo hành (tháng)',
        'is_imported' => 'Hàng nhập khẩu', 'shipping_status' => 'Trạng thái giao', 'idempotency_key' => 'Khoá chống trùng', 'utm' => 'UTM', 'paid' => 'Đã thanh toán', 'customer_name' => 'Tên khách',
        'customer_email' => 'Email khách', 'customer_phone' => 'SĐT khách', 'cancel_reason' => 'Lý do huỷ', 'returned_qty' => 'SL đã trả', 'refunded_amount' => 'Đã hoàn tiền', 'is_gift' => 'Quà tặng',
        'parent_item_id' => 'Dòng chính', 'addon_option_id' => 'Lựa chọn đi kèm', 'addon_text' => 'Nội dung đi kèm', 'discount_amount' => 'Giảm giá', 'external_item_id' => 'ID mẫu ngoài', 'pushed_qty' => 'Tồn đẩy lần cuối',
        'kyc_verified_at' => 'Xác minh KYC lúc', 'owner_id' => 'Chủ sở hữu', 'room_id' => 'Phòng', 'live_room_id' => 'Phòng live', 'booking_id' => 'Booking',
        'admin_roles' => 'Vai trò quản trị', 'permissions' => 'Quyền',
        // Danh Bạ KOL
        'bio' => 'Giới thiệu', 'city' => 'Tỉnh / thành', 'niches' => 'Ngách', 'followers_total' => 'Tổng follower', 'audience_notes' => 'Khán giả', 'zalo' => 'Zalo', 'source_ref' => 'Tham chiếu nguồn',
        'consent_at' => 'Ngày KOL đồng ý', 'consent_text' => 'Nội dung đồng ý', 'consent_by' => 'Hình thức / người ghi nhận đồng ý', 'consent_ip' => 'IP khi đồng ý', 'last_contacted_at' => 'Liên hệ gần nhất', 'is_demo' => 'Dữ liệu demo',
        'rate_video_min' => 'Giá video từ', 'rate_video_max' => 'Giá video đến', 'rate_live_min' => 'Giá live / giờ từ', 'rate_live_max' => 'Giá live / giờ đến', 'rate_post_min' => 'Giá bài đăng từ',
        'rate_post_max' => 'Giá bài đăng đến', 'rate_story_min' => 'Giá story từ', 'rate_story_max' => 'Giá story đến', 'price_min' => 'Giá thấp nhất', 'price_max' => 'Giá cao nhất',
        'kol_directory_id' => 'KOL', 'affiliate_plan_id' => 'Kế hoạch', 'affiliate_plan_member_id' => 'Thành viên kế hoạch', 'invited_by' => 'Người mời', 'rate_override' => '% riêng', 'message' => 'Lời nhắn', 'sent_at' => 'Gửi lúc',
        // Quét cột mọi màn: nhãn tiếng Việt cho cột còn tên tiếng Anh
        'gateway' => 'Cổng thanh toán', 'gateway_txn_id' => 'Mã giao dịch cổng', 'txn_ref' => 'Mã tham chiếu', 'ref' => 'Mã tham chiếu', 'reference' => 'Số tham chiếu', 'external_ref' => 'Mã tham chiếu ngoài',
        'accepted_at' => 'Tiếp nhận lúc', 'account_type' => 'Loại tài khoản', 'action' => 'Hành động', 'actions' => 'Hành động', 'active_key' => 'Khoá đang mở', 'active_rate' => '% đang áp dụng', 'actor_id' => 'Người thực hiện',
        'ad_authorized' => 'Cho chạy quảng cáo', 'ad_code' => 'Mã quảng cáo', 'ad_expires_at' => 'Quyền quảng cáo hết hạn', 'ad_requested_at' => 'Xin quyền quảng cáo lúc', 'adjustment_id' => 'Bút toán điều chỉnh', 'adjustments' => 'Điều chỉnh',
        'admin_id' => 'Quản trị viên', 'agreed_at' => 'Đồng ý điều khoản lúc', 'allow_addons' => 'Cho bán hàng đi kèm', 'amount_total' => 'Tổng tiền', 'amount_untaxed' => 'Tiền trước thuế', 'answered_at' => 'Trả lời lúc', 'answered_by' => 'Người trả lời',
        'applicant_note' => 'Ghi chú người đăng ký', 'applied_amount' => 'Số tiền đã trừ', 'applies_to' => 'Áp dụng cho', 'applies_to_discounted' => 'Áp cho hàng đang giảm', 'apply_base' => 'Tính trên', 'area_m2' => 'Diện tích (m²)', 'attempts' => 'Số lần thử',
        'attribute_changes' => 'Thay đổi', 'attribute_group_id' => 'Nhóm thuộc tính', 'attributes' => 'Thuộc tính', 'attribution' => 'Ghi nhận nguồn', 'author' => 'Tác giả',
        'auto_approved' => 'Tự động duyệt', 'auto_confirm' => 'Tự xác nhận', 'available_at' => 'Khả dụng từ', 'avg_gmv' => 'GMV bình quân', 'bank_account_snapshot' => 'Số tài khoản (lúc lập)', 'bank_name_snapshot' => 'Ngân hàng (lúc lập)',
        'bank_snapshot' => 'Tài khoản nhận (lúc lập)', 'banner_image' => 'Ảnh banner', 'banner_image_mobile' => 'Ảnh banner (mobile)', 'batch' => 'Đợt', 'bonus_amount' => 'Thưởng', 'bonus_gmv_threshold' => 'Ngưỡng GMV nhận thưởng',
        'budget' => 'Ngân sách', 'budget_used' => 'Ngân sách đã dùng', 'bundle_discount_percent' => '% giảm khi mua combo', 'buyer_avatar' => 'Ảnh người mua', 'buyer_name' => 'Người mua',
        'by_kind' => 'Theo loại', 'campaign' => 'Chiến dịch', 'cancelled_by' => 'Người huỷ', 'cancelled_by_role' => 'Bên huỷ', 'capacity' => 'Sức chứa', 'category' => 'Danh mục', 'category_ids' => 'Danh mục',
        'causer_id' => 'Người thực hiện', 'causer_type' => 'Loại người thực hiện', 'channel_label' => 'Kênh bán', 'channels' => 'Kênh', 'chat_quick_replies' => 'Trả lời nhanh', 'closed_by' => 'Người chốt',
        'color_code' => 'Mã màu', 'color_hex' => 'Màu', 'color_name' => 'Tên màu', 'combo_lines' => 'Thành phần combo', 'commission_id' => 'Hoa hồng', 'company' => 'Công ty', 'condition' => 'Điều kiện', 'conditions' => 'Điều kiện',
        'confirmed_at' => 'Xác nhận lúc', 'content_display' => 'Nội dung hiển thị', 'content_due_at' => 'Hạn nộp nội dung', 'content_submitted_at' => 'Nộp nội dung lúc', 'content_type' => 'Loại nội dung',
        'content_urls' => 'Link nội dung', 'country' => 'Quốc gia', 'coupon_code_id' => 'Mã giảm giá', 'creator_id' => 'Creator', 'customer_group' => 'Nhóm khách', 'customer_ids' => 'Khách áp dụng', 'date_order' => 'Ngày đặt',
        'decided_at' => 'Quyết định lúc', 'decided_by' => 'Người quyết định', 'decision' => 'Quyết định', 'decision_reason' => 'Lý do quyết định', 'deduct_returns' => 'Trừ hàng trả', 'delivery_label' => 'Giao hàng', 'delivery_status' => 'Trạng thái giao',
        'deposit_amount' => 'Tiền cọc', 'deposit_claimed_at' => 'Báo chuyển cọc lúc', 'deposit_due_at' => 'Hạn chuyển cọc', 'deposit_paid_at' => 'Nhận cọc lúc', 'deposit_ref' => 'Mã chuyển cọc', 'deposit_status' => 'Trạng thái cọc',
        'display_type' => 'Kiểu hiển thị', 'donts' => 'Điều không nên', 'eligible_at' => 'Hết hạn đổi trả', 'end_kind' => 'Cách kết thúc', 'end_reason' => 'Lý do kết thúc', 'ended_at' => 'Kết thúc lúc', 'ended_by' => 'Người kết thúc',
        'equipment' => 'Thiết bị', 'error_rows' => 'Dòng lỗi', 'establishment_file' => 'Quyết định thành lập', 'evaluated_at' => 'Đánh giá lúc',
        'event' => 'Sự kiện', 'event_id' => 'Mã sự kiện', 'evidence' => 'Bằng chứng', 'excerpt' => 'Tóm tắt', 'fee_amount' => 'Phí', 'fees' => 'Phí', 'fields' => 'Thông tin khai', 'file_name' => 'Tên tệp', 'flash_price' => 'Giá flash sale',
        'flat_fee_per_order' => 'Phí cố định / đơn', 'followers_count' => 'Người theo dõi', 'followers_verified' => 'Đã xác minh follower', 'from_code' => 'Hạng cũ', 'full_name' => 'Họ tên', 'fund_amount' => 'Quỹ chi trả', 'funded_by' => 'Bên chịu chi phí',
        'gift_only' => 'Chỉ làm quà tặng', 'gift_product_ids' => 'SP quà tặng', 'gift_program_id' => 'Chương trình quà tặng', 'gross_amount' => 'Tổng trước thuế', 'guard_name' => 'Phạm vi đăng nhập', 'handled_by' => 'Người xử lý', 'handler_id' => 'Người xử lý',
        'handles' => 'Tài khoản MXH', 'has_bad_words' => 'Có từ cấm', 'hide_gifts' => 'Ẩn quà', 'holder_snapshot' => 'Chủ tài khoản (lúc lập)', 'id_back' => 'CCCD mặt sau', 'id_front' => 'CCCD mặt trước', 'identity_number' => 'Số CCCD',
        'import_id' => 'Lần nhập', 'imported_at' => 'Nhập lúc', 'in_voucher_id' => 'Phiếu nhập', 'info_request' => 'Yêu cầu bổ sung', 'internal_note' => 'Ghi chú nội bộ', 'invite_id' => 'Lời mời', 'is_company' => 'Là công ty',
        'is_filterable' => 'Dùng để lọc', 'is_new' => 'Hàng mới', 'is_public' => 'Công khai', 'is_required' => 'Bắt buộc', 'is_system' => 'Của hệ thống', 'items' => 'Dòng hàng', 'joined_at' => 'Tham gia lúc', 'key_messages' => 'Thông điệp chính',
        'keyword' => 'Từ khoá', 'kol_sample_orders' => 'Đơn mẫu KOL', 'kyc_method' => 'Cách xác minh', 'kyc_verified_by' => 'Người xác minh', 'label' => 'Tên hiển thị', 'last_error' => 'Lỗi gần nhất', 'last_message_at' => 'Tin nhắn gần nhất',
        'last_message_preview' => 'Tin nhắn cuối', 'last_order_at' => 'Đơn gần nhất', 'late_cancel' => 'Huỷ muộn', 'license_file' => 'Tệp giấy phép', 'license_issued_at' => 'Ngày cấp giấy phép', 'license_issued_by' => 'Nơi cấp giấy phép',
        'license_no' => 'Số giấy phép', 'likes' => 'Lượt thích', 'lines' => 'Dòng hàng', 'lines_count' => 'Số dòng', 'link' => 'Liên kết', 'list_value' => 'Giá trị niêm yết', 'live_script' => 'Kịch bản live', 'live_transfer_orders' => 'Đơn mượn phòng live',
        'log_name' => 'Nhóm nhật ký', 'manufactured_at' => 'Ngày sản xuất', 'margin_snapshot' => 'Biên lợi nhuận (lúc đề xuất)', 'match' => 'Cách khớp', 'match_id' => 'Ghép SKU', 'matched' => 'Từ khớp', 'max_discount' => 'Giảm tối đa',
        'max_order' => 'Số đơn tối đa', 'max_select' => 'Chọn tối đa', 'mcn_id' => 'MCN', 'mcn_membership_id' => 'Thành viên MCN', 'meta_description' => 'Mô tả SEO', 'meta_keywords' => 'Từ khoá SEO', 'meta_robots' => 'Chỉ mục Google',
        'meta_title' => 'Tiêu đề SEO', 'method' => 'Cách thức', 'min_gmv' => 'GMV tối thiểu', 'min_hours' => 'Số giờ tối thiểu', 'min_minutes' => 'Số phút tối thiểu', 'min_order' => 'Đơn tối thiểu', 'min_select' => 'Chọn tối thiểu',
        'minutes' => 'Số phút', 'mode' => 'Kiểu', 'must_return' => 'Phải gửi trả', 'nationality' => 'Quốc tịch', 'next_attempt_at' => 'Thử lại lúc', 'niches_text' => 'Ngách (chữ)', 'nth_order' => 'Đơn thứ', 'old_amount' => 'Số tiền cũ',
        'old_status' => 'Trạng thái cũ', 'opened_by' => 'Người mở', 'opened_by_role' => 'Bên mở', 'opening_hours' => 'Giờ mở cửa', 'order_kind' => 'Loại đơn', 'order_kind_label' => 'Loại đơn', 'order_name' => 'Số đơn',
        'order_no' => 'Số đơn', 'order_value' => 'Giá trị đơn', 'ordered_at' => 'Đặt lúc', 'orders' => 'Đơn', 'orders_count' => 'Số đơn', 'origin' => 'Chứng từ gốc', 'out_voucher_id' => 'Phiếu xuất', 'outcome' => 'Kết quả',
        'paid_by' => 'Người chi', 'partner_city' => 'Tỉnh / thành đối tác', 'partner_email' => 'Email đối tác', 'partner_name' => 'Đối tác', 'partner_phone' => 'SĐT đối tác', 'partner_ref' => 'Mã đối tác',
        'payout_hold' => 'Tạm giữ chi trả', 'payout_hold_reason' => 'Lý do tạm giữ', 'penalty_amount' => 'Tiền phạt', 'period' => 'Kỳ', 'photos' => 'Ảnh', 'pit_amount' => 'Thuế TNCN', 'pit_rate' => '% thuế TNCN', 'pitch' => 'Lời giới thiệu',
        'platform' => 'Nền tảng', 'platforms' => 'Nền tảng',
        'posted_at' => 'Đăng lúc', 'preferred_date' => 'Ngày mong muốn', 'preferred_time' => 'Giờ mong muốn', 'price_per_hour' => 'Giá / giờ', 'produced_qty' => 'SL sản xuất', 'product_ids' => 'Sản phẩm', 'product_name' => 'Tên sản phẩm',
        'progressive' => 'Luỹ tiến', 'properties' => 'Chi tiết kỹ thuật', 'proposed_rate' => '% đề xuất', 'provinces' => 'Tỉnh / thành', 'published_at' => 'Đăng lúc', 'purpose' => 'Mục đích', 'qty_per_unit' => 'SL mỗi đơn vị',
        'qty_total' => 'Tổng SL', 'question_display' => 'Câu hỏi hiển thị', 'rate' => '% hoa hồng', 'rate_source' => 'Nguồn % hoa hồng', 'rate_source_id' => 'Mã nguồn %', 'rating_avg' => 'Điểm đánh giá', 'rating_count' => 'Lượt đánh giá',
        'received_at' => 'Nhận lúc', 'refund_amount' => 'Số tiền hoàn', 'refunded_at' => 'Hoàn tiền lúc', 'related_ids' => 'SP liên quan', 'reminded_at' => 'Nhắc lúc', 'removed_reason' => 'Lý do gỡ',
        'replacement' => 'Thay bằng', 'requested_amount' => 'Số tiền đề nghị', 'require_login' => 'Phải đăng nhập', 'required' => 'Bắt buộc', 'requirements' => 'Yêu cầu', 'resolution_amount' => 'Số tiền giải quyết', 'resolution_note' => 'Ghi chú giải quyết',
        'resolution_status' => 'Kết quả giải quyết', 'resolved_at' => 'Giải quyết lúc', 'resolved_by' => 'Người giải quyết', 'responded_at' => 'Phản hồi lúc', 'response' => 'Phản hồi', 'result' => 'Kết quả', 'result_at' => 'Có kết quả lúc',
        'retention_pct' => '% giữ lại', 'return_condition' => 'Tình trạng hàng trả', 'return_request_id' => 'Yêu cầu trả hàng', 'return_status' => 'Trạng thái gửi trả', 'returned_at' => 'Gửi trả lúc',
        'review' => 'Đánh giá', 'review_due_at' => 'Hạn duyệt', 'reviewed_at' => 'Duyệt lúc', 'reviewed_by' => 'Người duyệt', 'ruled_at' => 'Phán quyết lúc', 'ruling_note' => 'Nội dung phán quyết', 'sale_orders' => 'Đơn bán',
        'sale_provinces' => 'Tỉnh / thành được bán', 'sales' => 'Doanh số', 'salesperson' => 'Nhân viên bán', 'scope' => 'Phạm vi', 'sell_through' => 'Tỷ lệ bán hết', 'service_prices' => 'Bảng giá dịch vụ', 'session' => 'Ca', 'settle_ref' => 'Mã quyết toán',
        'settled_at' => 'Quyết toán lúc', 'settlement_id' => 'Kỳ đối soát', 'share_percent' => '% chia', 'ship_to' => 'Giao tới', 'shipping_name' => 'Người nhận', 'shop_name' => 'Tên shop', 'size' => 'Kích cỡ',
        'sku_prefix' => 'Tiền tố SKU', 'sold' => 'Đã bán', 'sold_qty' => 'SL đã bán', 'source_id' => 'Mã nguồn', 'spec_attribute_id' => 'Thông số', 'stackable' => 'Dùng chung KM khác', 'started_at' => 'Bắt đầu lúc', 'state' => 'Trạng thái',
        'state_label' => 'Trạng thái', 'step' => 'Bước', 'store_name' => 'Tên gian hàng', 'street' => 'Địa chỉ', 'studio_name' => 'Tên studio', 'studio_user_id' => 'Studio', 'sub_id' => 'Mã phụ (sub ID)', 'subject_id' => 'Mã đối tượng',
        'subject_type' => 'Loại đối tượng', 'submitted_at' => 'Gửi lúc', 'suggestion' => 'Đề xuất', 'summary' => 'Tóm tắt', 'tax_id_snapshot' => 'MST (lúc lập)', 'taxes' => 'Thuế', 'team' => 'Nhóm bán', 'threshold' => 'Ngưỡng',
        'thumbnail_url' => 'Ảnh đại diện', 'to_code' => 'Hạng mới', 'topic' => 'Chủ đề', 'total_followers' => 'Tổng follower', 'total_rows' => 'Tổng dòng', 'track_days' => 'Số ngày theo dõi', 
        'usage_guide' => 'Hướng dẫn sử dụng', 'usage_limit' => 'Giới hạn lượt dùng', 'usage_per_customer' => 'Lượt / khách', 'used' => 'Đã dùng', 'username' => 'Tên tài khoản', 'valid_from' => 'Hiệu lực từ', 'valid_rows' => 'Dòng hợp lệ',
        'valid_to' => 'Hiệu lực đến', 'value' => 'Giá trị', 'variant_key' => 'Mã biến thể', 'verdict' => 'Phán quyết', 'version' => 'Phiên bản', 'videos' => 'Video', 'views' => 'Lượt xem', 'visible_groups' => 'Nhóm được xem',
        'warehouse_transfer_orders' => 'Đơn chuyển kho', 'warranty_file' => 'Phiếu bảo hành', 'written_rows' => 'Dòng đã ghi', 'input_type' => 'Kiểu nhập', 'batch_uuid' => 'Mã lô thao tác', 'description_html' => 'Mô tả',
    ];

    /** Cột không bao giờ hiện / xuất */
    public const SECRET = ['password', 'remember_token', 'credentials', 'two_factor_secret', 'two_factor_recovery_codes', 'api_token', 'access_token', 'refresh_token', 'secret', 'shared_secret', 'otp', 'code_hash', 'token'];

    public static function for(string $key): string
    {
        return self::MAP[$key] ?? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $key)));
    }

    public static function isSecret(string $key): bool
    {
        return in_array($key, self::SECRET, true) || str_ends_with($key, '_token') || str_ends_with($key, '_secret') || str_ends_with($key, '_hash');
    }
}
