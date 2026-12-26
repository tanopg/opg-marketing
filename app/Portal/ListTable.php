<?php

namespace App\Portal;

use Illuminate\Database\Eloquent\Builder;

/**
 * Sort + lọc theo cột (ColumnTools) cho các màn danh sách viết riêng (không qua Resource): các bảng Booking KOL.
 * Mỗi bảng khai: model, cột [khoá, nhãn, kiểu, map/filter/sort…], query gốc theo đúng phạm vi dữ liệu của người dùng.
 * Popover lấy giá trị qua /{cổng}/t/{bảng}/facet.
 */
class ListTable
{
    use ColumnTools;

    public string $defaultSort = 'id';

    /** Tuỳ chọn thanh tìm kiếm (SearchTools::searchOptions): filters / params / all / placeholder */
    public array $search = [];

    public function __construct(public string $portal, public string $key, public string $model, private array $cols, private \Closure $base) {}

    public function columns(): array { return $this->cols; }

    public function query(): Builder { return ($this->base)(); }

    public function facetUrl(): string { return route($this->portal.'.table.facet', ['table' => $this->key]); }

    public static function make(string $portal, string $key): self
    {
        $t = match ("$portal/$key") {
            // Booking KOL (TikTok)
            'admin/kol-creators' => new self($portal, $key, \App\Models\Kol\KolCreator::class, [
                ['nickname', 'KOC'], ['kol_shop_id', 'Shop', 'text', 'map' => \App\Models\Kol\KolShop::options()], ['followers', 'Follower', 'number', 'filterable' => false],
                ['gmv30d', 'GMV 30 ngày', 'money', 'filterable' => false], ['score', 'Điểm', 'number'], ['eligibility', 'Hợp lệ', 'badge', 'map' => \App\Models\Kol\KolCreator::ELIGIBILITY],
                ['mcn_name', 'MCN'], ['deals_count', 'Deal', 'number', 'sort' => '(select count(*) from kol_deals d where d.kol_creator_id = kol_creators.id)', 'filterable' => false],
                ['samples_count', 'Mẫu', 'number', 'sort' => '(select count(*) from kol_samples s where s.kol_creator_id = kol_creators.id)', 'filterable' => false],
                ['linked', 'Liên kết', 'text', 'filter' => "(case when kol_creators.kol_directory_id is not null then 'directory' else 'none' end)",
                    'map' => ['directory' => 'Danh bạ KOL', 'none' => 'Chưa liên kết'], 'sortable' => false],
                ['saved_at', 'Lưu lúc', 'datetime'], ['updated_at', 'Cập nhật', 'datetime'],
            ], fn () => \App\Models\Kol\KolCreator::query()),
            'admin/kol-deals' => new self($portal, $key, \App\Models\Kol\KolDeal::class, [
                ['title', 'Deal'], ['creator.nickname', 'KOC'], ['kol_shop_id', 'Shop', 'text', 'map' => \App\Models\Kol\KolShop::options()], ['type', 'Loại', 'badge', 'map' => \App\Models\Kol\KolDeal::TYPES],
                ['stage', 'Giai đoạn', 'badge', 'map' => \App\Models\Kol\KolDeal::STAGES], ['cast_amount', 'Cát-xê', 'money'], ['delivered', 'Đã giao', 'number', 'filterable' => false],
                ['start_date', 'Bắt đầu', 'date'], ['due_date', 'Hạn', 'date'], ['created_at', 'Tạo lúc', 'datetime'],
            ], fn () => \App\Models\Kol\KolDeal::query()),
            'admin/kol-invitations' => new self($portal, $key, \App\Models\Kol\KolInvitation::class, [
                ['name', 'Lời mời'], ['creator.nickname', 'KOC'], ['kol_shop_id', 'Shop', 'text', 'map' => \App\Models\Kol\KolShop::options()],
                ['status', 'Trạng thái', 'badge', 'map' => \App\Models\Kol\KolInvitation::STATUSES], ['source', 'Nguồn', 'badge', 'map' => \App\Models\Kol\KolInvitation::SOURCES],
                ['free_sample', 'Mẫu miễn phí', 'bool'], ['showcase_count', 'SP lên showcase', 'number', 'filterable' => false], ['created_at', 'Gửi lúc', 'datetime'],
            ], fn () => \App\Models\Kol\KolInvitation::query()),
            'admin/kol-samples' => new self($portal, $key, \App\Models\Kol\KolSample::class, [
                ['application_id', 'Mã đơn mẫu'], ['creator_name', 'KOC', 'text', 'sort' => "coalesce(kol_samples.tracking->'creator'->>'nickname', '')", 'filterable' => false],
                ['product.name', 'Sản phẩm'], ['kol_shop_id', 'Shop', 'text', 'map' => \App\Models\Kol\KolShop::options()],
                ['status', 'Trạng thái', 'badge', 'map' => \App\Models\Kol\KolSample::STATUSES], ['received_at', 'Nhận hàng', 'datetime'], ['created_at', 'Xin mẫu lúc', 'datetime'], ['updated_at', 'Cập nhật', 'datetime'],
            ], fn () => \App\Models\Kol\KolSample::query()),
            'admin/kol-products' => new self($portal, $key, \App\Models\Kol\KolProduct::class, [
                ['name', 'Sản phẩm TikTok'], ['kol_shop_id', 'Shop', 'text', 'map' => \App\Models\Kol\KolShop::options()], ['price', 'Giá', 'money'],
                ['default_rate', 'Hoa hồng mặc định', 'number'], ['sample_cost', 'Giá vốn mẫu', 'money'], ['on_sale', 'Đang bán', 'bool'],
                ['linked', 'SP hệ thống', 'text', 'filter' => "(case when kol_products.product_id is null then 'none' else 'linked' end)", 'map' => ['linked' => 'Đã ghép', 'none' => 'Chưa ghép'], 'sortable' => false],
                ['samples_count', 'Đơn mẫu', 'number', 'sort' => '(select count(*) from kol_samples s where s.kol_product_id = kol_products.id)', 'filterable' => false],
                ['updated_at', 'Cập nhật', 'datetime'],
            ], fn () => \App\Models\Kol\KolProduct::query()),
            default => abort(404),
        };
        $t->search = self::searchDefaults("$portal/$key");

        return $t;
    }

    /** tham số cũ của từng màn (hiện thành chip / bộ lọc trên thanh tìm kiếm) + bộ lọc khai sẵn */
    private static function searchDefaults(string $k): array
    {
        return [];
    }

    /** Áp lọc cột + sort cho controller; trả về query đã sắp xếp (mặc định giữ thứ tự cũ của màn) */
    public function apply(Builder $q, \Illuminate\Http\Request $r, ?\Closure $defaultOrder = null): Builder
    {
        $this->applyColumnFilters($q, $r, $r->attributes->get('cf_except'));
        $this->applySearch($q, $r); // thanh tìm kiếm kiểu Odoo
        $this->filteredQuery = clone $q;
        if ($r->filled('sort')) return $this->applySort($q, $r->query('sort'), $r->query('dir') === 'asc' ? 'asc' : 'desc');
        if ($defaultOrder) $defaultOrder($q);

        return $q;
    }

    /** Chip bỏ lọc cho view */
    public function chips(): array { return $this->columnFilterChips(request()); }

    public function col(string $key): array
    {
        foreach ($this->cols as $c) if ($c[0] === $key) return $c;

        return [$key, $key];
    }
}
