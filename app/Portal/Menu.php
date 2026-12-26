<?php

namespace App\Portal;

use App\Auth\Permissions;
use App\Models\Kol\KolSample;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Menu sidebar — item: [nhãn, icon, url, badge?] hoặc [nhãn, icon, children[]]; tự ẩn mục tài khoản không có quyền */
class Menu
{
    /** Menu đã lọc quyền + số trên menu, nhớ 60 giây theo người dùng (khoá đổi khi sửa file này hoặc hồ sơ người dùng thay đổi) */
    public static function for(string $portal): array
    {
        $u = auth()->user();
        if (! $u) return [];
        $key = 'menu:'.md5(url('/')).':'.implode(':', [$portal, $u->id, optional($u->updated_at)->timestamp, filemtime(__FILE__)]);

        return Cache::remember($key, 60, fn () => self::build($portal));
    }

    public static function build(string $portal): array
    {
        $m = fn (string $k) => route('portal.crud.index', [$portal, $k]);
        $wait = auth()->user()?->can('kol.manage') ? (KolSample::where('status', 'PENDING')->count() ?: null) : null; // mẫu TikTok chờ duyệt

        return self::filterAdmin([
            ['Trang chủ', 'home', route('admin.dashboard')],
            ['Marketing', 'chart', [
                ['Content Hub', route('admin.hub')], ['Marketing', route('admin.mkt')], ['Media', route('admin.media')],
            ]],
            ['Booking KOL', 'users', [
                ['Tổng Quan', route('admin.kolb')], ['KOC', route('admin.kolb.creators')], ['Tìm KOC', route('admin.kolb.find')], ['Deal', route('admin.kolb.deals')],
                ['Lời Mời', route('admin.kolb.invitations')], ['Mẫu Gửi', route('admin.kolb.samples'), $wait], ['Hội Thoại', route('admin.kolb.inbox')], ['Hiệu Quả & Ads', route('admin.kolb.performance')],
                ['SP Affiliate', route('admin.kolb.products')], ['Đối Tác & Nhóm', route('admin.kolb.partners')], ['Gói Deal', route('admin.kolb.packages')], ['Shop TikTok', route('admin.kolb.shops')],
                ['Khai Báo Shop', $m('kol-shops')], ['Danh Bạ KOL', $m('kol-directory')],
            ]],
            ['Dữ liệu chung', 'tag', [['Sản Phẩm', $m('products')], ['Thương Hiệu', $m('brands')], ['Gian Hàng', $m('stores')], ['Công Ty', $m('companies')]]],
            ['Hệ thống', 'settings', [
                ['Kết Nối', route('admin.connectors.index')], ['Người Dùng', $m('users')], ['Vai Trò & Phân Quyền', $m('roles')], ['Thống Kê Dùng AI', $m('ai-usage')], ['Nhật Ký Hoạt Động', $m('activity-log')],
            ]],
        ]);
    }

    /** Khung layout hỗ trợ mục gom nhiều tab ('tabs' => […]); hiện chưa mục nào dùng */
    public static function activeTab(array $child): ?int
    {
        $best = null; $len = -1;
        $cur = rtrim('/'.ltrim(request()->path(), '/'), '/');
        foreach ($child['tabs'] ?? [] as $i => $t) {
            $path = rtrim(route_path($t[1]), '/');
            if ($path !== '' && ($cur === $path || str_starts_with($cur, $path.'/')) && strlen($path) > $len) { $best = $i; $len = strlen($path); }
        }

        return $best;
    }

    /** Ẩn mục mà tài khoản không có quyền; nhóm rỗng thì bỏ cả nhóm */
    public static function filterAdmin(array $menu): array
    {
        $out = [];
        foreach ($menu as $item) {
            if (is_array($item[2])) {
                $item[2] = array_values(array_filter($item[2], fn ($c) => self::allowedUrl($c[1])));
                if ($item[2]) $out[] = $item;
            } elseif (self::allowedUrl($item[2])) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /** Icon cho mục con theo từ khoá trong tên (không dấu) — ưu tiên từ trên xuống, không khớp → grid */
    private const SUB_ICONS = [
        'clock-back' => ['nhat ky'], 'shield' => ['vai tro', 'phan quyen'], 'chat' => ['hoi thoai'], 'gift' => ['goi deal'], 'money' => ['deal'],
        'image' => ['media', 'content hub'], 'link' => ['ket noi', 'marketing'], 'box' => ['mau gui'],
        'store' => ['gian hang', 'shop', 'thuong hieu', 'cong ty'], 'chart' => ['tong quan', 'thong ke', 'hieu qua'],
        'users' => ['nguoi dung', 'koc', 'kol', 'doi tac', 'loi moi'], 'tag' => ['san pham', 'sp'],
    ];

    public static function subIcon(string $label): string
    {
        $k = ' '.trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]+/', ' ', Str::lower(Str::ascii($label))))).' ';
        foreach (self::SUB_ICONS as $icon => $words) {
            foreach ($words as $w) if (str_contains($k, ' '.$w.' ')) return $icon; // khớp nguyên từ / cụm từ
        }

        return 'grid';
    }

    public static function allowedUrl(string $url): bool
    {
        $u = auth()->user();
        $path = route_path($url);
        if (preg_match('#^/admin/m/([a-z0-9-]+)#', $path, $m)) return (bool) $u?->can(Permissions::forResource($m[1]));
        try {
            $name = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($path))->getName();
        } catch (\Throwable) {
            return true;
        }

        return $name === 'admin.dashboard' || (bool) $u?->can(Permissions::forRoute($name));
    }

    /** Màu nhận diện từng khu vực: ô icon sidebar, dải tiêu đề trang, đầu bảng (--mod) */
    public const MODULE_COLORS = [
        'home' => '#1070B6', 'orders' => '#2563eb', 'products' => '#7c3aed', 'stock' => '#0d9488', 'partners' => '#db2777',
        'live' => '#ea580c', 'finance' => '#16a34a', 'promo' => '#ca8a04', 'content' => '#0891b2', 'care' => '#e11d48', 'system' => '#475569',
    ];

    /** Khu vực của một nhóm menu cấp 1 theo nhãn */
    public static function module(string $label): string
    {
        $l = mb_strtolower($label);
        foreach (['home' => 'trang chủ', 'promo' => 'marketing', 'partners' => 'kol', 'products' => 'dữ liệu'] as $mod => $k) if (str_contains($l, $k)) return $mod;

        return 'system';
    }

    public static function color(string $label, ?string $portal = null): string { return self::MODULE_COLORS[self::module($label)]; }

    public static function roleLabel(string $portal): string { return 'Quản trị'; }
}
