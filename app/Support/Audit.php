<?php

namespace App\Support;

use App\Models\User;
use App\Portal\Labels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\ActivityLogStatus;

/**
 * Nhật ký hoạt động (spatie/laravel-activitylog v5): ngữ cảnh mỗi dòng (cổng, IP, trình duyệt, route, lô, nguồn hệ thống),
 * nhãn tiếng Việt cho model / sự kiện, ghi tay cho thay đổi không qua model event (cấu hình, vai trò, đổi trạng thái đơn…).
 * Học Odoo mail.tracking (cũ → mới theo trường) + Spatie activitylog (causer / subject / properties).
 */
final class Audit
{
    /** Model => nhãn tiếng Việt (đối tượng trong nhật ký) */
    public const MODELS = [
        'User' => 'Tài khoản', 'Role' => 'Vai trò', 'Company' => 'Công ty', 'CompanyApiKey' => 'API key của công ty', 'Store' => 'Gian hàng', 'Brand' => 'Thương hiệu', 'Product' => 'Sản phẩm',
        'Connector' => 'Kết nối', 'PortalSavedSearch' => 'Tìm kiếm đã lưu', 'KolDirectory' => 'KOL trong danh bạ', 'KolDirectoryContact' => 'Lần liên hệ KOL',
        'KolShop' => 'Shop Booking KOL', 'KolCreator' => 'KOC', 'KolDeal' => 'Deal KOL', 'KolInvitation' => 'Lời mời KOC', 'KolSample' => 'Đơn mẫu TikTok', 'KolProduct' => 'SP affiliate TikTok',
        'KolPartner' => 'Đối tác Booking KOL', 'KolGroup' => 'Nhóm KOC', 'KolPackage' => 'Gói deal mẫu', 'KolProposal' => 'Đề xuất deal', 'KolDealFile' => 'File của deal',
        'HubBrand' => 'Brand Content Hub', 'HubPost' => 'Bài Content Hub',
    ];

    public const EVENTS = ['created' => 'Tạo', 'updated' => 'Sửa', 'deleted' => 'Xoá', 'restored' => 'Khôi phục', 'status' => 'Đổi trạng thái', 'login' => 'Đăng nhập',
        'logout' => 'Đăng xuất', 'failed' => 'Đăng nhập sai', 'settings' => 'Đổi cấu hình', 'roles' => 'Phân quyền', 'bulk' => 'Hàng loạt', 'system' => 'Hệ thống', 'custom' => 'Khác'];

    public const PORTALS = ['admin' => 'Quản trị', 'web' => 'Website', 'console' => 'Lệnh hệ thống', 'queue' => 'Hàng đợi'];

    /** Lô (batch) + nguồn của lệnh / job đang chạy; request web dùng lô riêng theo request */
    private static ?string $batch = null;
    private static ?string $source = null;
    private static array $storeCache = [];
    private static array $columns = [];
    /** Đang đồng bộ kết nối: chỉ ghi model nghiệp vụ trong activitylog.sync_models, log 'sync'; null = không đồng bộ */
    private static ?array $syncModels = null;
    private static bool $forcing = false;

    public static function modelLabel(?string $class): string
    {
        $base = class_basename((string) $class);

        return self::MODELS[$base] ?? Str::headline($base);
    }

    public static function eventLabel(?string $event): string
    {
        return self::EVENTS[$event] ?? (string) $event;
    }

    public static function enabled(): bool
    {
        return config('activitylog.enabled', true) && ! app(ActivityLogStatus::class)->disabled();
    }

    /** Ngữ cảnh gắn vào properties của mọi dòng nhật ký */
    public static function context(): array
    {
        if (! self::inRequest()) {
            return array_filter(['portal' => self::$source && str_starts_with(self::$source, 'Hàng đợi') ? 'queue' : 'console', 'source' => self::$source ?? 'Hệ thống', 'batch' => self::batch()]);
        }
        $r = request();
        $portal = $r->is('admin', 'admin/*', 'connectors/tiktok-social/callback') ? 'admin' : 'web';

        return array_filter(['portal' => $portal, 'ip' => $r->ip(), 'ua' => Str::limit((string) $r->userAgent(), 250, ''), 'route' => $r->route()?->getName(),
            'method' => $r->method(), 'url' => Str::limit($r->path(), 200, ''), 'batch' => self::batch(), 'source' => self::$source]);
    }

    /** Mã lô: mọi thay đổi trong 1 request / 1 lệnh / 1 job chung 1 mã */
    public static function batch(): string
    {
        if (self::inRequest()) {
            $r = request();
            if (! $r->attributes->has('audit_batch')) $r->attributes->set('audit_batch', (string) Str::uuid());

            return $r->attributes->get('audit_batch');
        }

        return self::$batch ??= (string) Str::uuid();
    }

    /** Đang xử lý 1 request HTTP (console / job thì request mặc định không có route) */
    public static function inRequest(): bool
    {
        return app()->bound('request') && request()->route() !== null;
    }

    /** Bắt đầu lệnh / job: nguồn "Hệ thống: …" + lô mới */
    public static function begin(?string $source): void
    {
        self::$source = $source;
        self::$batch = (string) Str::uuid();
        self::$storeCache = [];
    }

    public static function source(): ?string { return self::$source; }

    /**
     * Chạy đồng bộ kết nối: model nghiệp vụ (đơn, dòng đơn, vận đơn, trả hàng, phiếu kho, khách, liên kết SP, bảng giá…, xem
     * activitylog.sync_models) vẫn ghi thay đổi THẬT vào log 'sync'; model khác (bản thô, chat, đánh giá…) không ghi như trước.
     */
    public static function sync(callable $fn): mixed
    {
        $prev = self::$syncModels;
        self::$syncModels = (array) config('activitylog.sync_models', []);
        try {
            return $fn();
        } finally {
            self::$syncModels = $prev;
        }
    }

    public static function syncing(): bool { return self::$syncModels !== null; }

    /** Đang đồng bộ và model không thuộc nhóm nghiệp vụ → không ghi (Audit::force luôn ghi) */
    public static function muted(?string $class): bool
    {
        return self::$syncModels !== null && ! self::$forcing && ! in_array($class, self::$syncModels, true);
    }

    /** Chạy $fn không ghi chi tiết từng bản ghi; ghi 1 dòng tóm tắt nếu có $summary */
    public static function quietly(callable $fn, ?string $summary = null, ?Model $subject = null, array $props = []): mixed
    {
        $result = activity()->withoutLogging($fn);
        if ($summary !== null) self::log($summary, $subject, event: 'system', props: $props);

        return $result;
    }

    /**
     * Ghi tay 1 dòng nhật ký. $old / $new: [trường => giá trị] (hiện cũ → mới); $event: created|updated|deleted|status|settings|roles|bulk|system|custom
     */
    public static function log(string $description, ?Model $subject = null, array $old = [], array $new = [], string $event = 'custom', string $logName = 'default', array $props = [], ?Model $causer = null): void
    {
        if (! self::enabled() || self::muted($subject ? $subject::class : null)) return;
        if (self::$syncModels !== null && $logName === 'default') $logName = 'sync';
        try {
            $a = activity($logName)->event($event)->withProperties($props);
            if ($subject) $a->performedOn($subject);
            if ($causer) $a->causedBy($causer);
            $changes = array_filter(['attributes' => $new ?: null, 'old' => $old ?: null]);
            if ($changes) $a->withChanges($changes);
            $a->log($description);
        } catch (\Throwable $e) {
            report($e); // nhật ký không được làm hỏng nghiệp vụ
        }
    }

    /** Ghi nhật ký cả khi đang tắt ghi chi tiết (đồng bộ kết nối chạy trong withoutLogging) — dùng cho thay đổi THẬT của bản ghi */
    public static function force(string $description, ?Model $subject = null, array $old = [], array $new = [], string $event = 'custom', string $logName = 'sync', array $props = []): void
    {
        if (! config('activitylog.enabled', true)) return;
        $status = app(ActivityLogStatus::class);
        $was = $status->disabled();
        if ($was) $status->enable();
        self::$forcing = true;
        try {
            self::log($description, $subject, $old, $new, $event, $logName, $props);
        } finally {
            self::$forcing = false;
            if ($was) $status->disable();
        }
    }

    /**
     * Lưu lặng (không chạy observer: đẩy tồn / báo realtime…) nhưng vẫn ghi nhật ký cũ → mới nếu có trường thay đổi thật.
     * Đồng bộ chạy lại không đổi gì thì không ghi (tránh rác). @return bool có thay đổi
     */
    public static function saveQuietly(Model $m, string $description, string $logName = 'sync'): bool
    {
        $creating = ! $m->exists;
        $dirty = collect($m->getDirty())->filter(fn ($v, $k) => self::loggable($m, $k) && ! self::sameNumber($m->getOriginal($k), $v)); // 8 vs "8.00" không phải thay đổi
        $old = $dirty->mapWithKeys(fn ($v, $k) => [$k => self::value($m->getOriginal($k))])->all();
        $new = $dirty->map(fn ($v) => self::value($v))->all();
        $m->saveQuietly();
        if ($creating || $new) self::force($description, $m, $creating ? [] : $old, $new, $creating ? 'created' : 'updated', $logName);

        return $creating || (bool) $new;
    }

    private static function sameNumber(mixed $a, mixed $b): bool
    {
        return is_numeric($a) && is_numeric($b) && (float) $a === (float) $b;
    }

    /** Xoá lặng (không observer) nhưng vẫn ghi dòng "xoá" kèm giá trị cũ (gộp đơn trùng…) */
    public static function deleteQuietly(Model $m, string $description, string $logName = 'sync'): void
    {
        $old = collect($m->getAttributes())->filter(fn ($v, $k) => self::loggable($m, $k))->map(fn ($v) => self::value($v))->all();
        $m->deleteQuietly();
        self::force($description, $m, $old, [], 'deleted', $logName);
    }

    /** Cột có được ghi giá trị không (bí mật / nhịp thay đổi / mốc thời gian thì không) */
    public static function loggable(Model $m, string $key): bool
    {
        return ! self::secret($m, $key) && ! in_array($key, self::excluded($m), true);
    }

    public static function secret(Model $m, string $key): bool
    {
        return Labels::isSecret($key) || in_array($key, $m->getHidden(), true);
    }

    public static function excluded(Model $m): array
    {
        return array_merge((array) config('activitylog.default_except_attributes', []), (array) config('activitylog.noise_attributes', []), property_exists($m, 'auditExcept') ? $m->auditExcept : []);
    }

    /** Giá trị đưa vào nhật ký: thời gian → chuỗi, biểu thức SQL → (tự tính), mảng giữ nguyên */
    public static function value(mixed $v): mixed
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('Y-m-d H:i:s'),
            $v instanceof \Illuminate\Contracts\Database\Query\Expression => '(tự tính)',
            $v instanceof \BackedEnum => $v->value,
            is_object($v) && method_exists($v, 'toArray') => $v->toArray(),
            default => $v,
        };
    }

    /** Shop của bản ghi (lọc nhật ký theo gian hàng): store_id → qua SP / kết nối */
    public static function storeIdFor(?Model $m): ?int
    {
        if (! $m) return null;
        $table = $m->getTable();
        if ($table === 'stores') return (int) $m->getKey();
        if (array_key_exists('store_id', $m->getAttributes())) return $m->getAttribute('store_id') ? (int) $m->getAttribute('store_id') : null;
        $key = $table.':'.$m->getKey();
        if (array_key_exists($key, self::$storeCache)) return self::$storeCache[$key];
        try {
            $cols = self::$columns[$table] ??= Schema::getColumnListing($table);
            $get = fn (string $col) => $m->getAttribute($col) ?? ($m->getKey() ? DB::table($table)->where($m->getKeyName(), $m->getKey())->value($col) : null);
            $id = match (true) {
                in_array('store_id', $cols, true) => $get('store_id'),
                in_array('product_id', $cols, true) => ($p = $get('product_id')) ? DB::table('products')->where('id', $p)->value('store_id') : null,
                in_array('connector_id', $cols, true) => ($c = $get('connector_id')) ? DB::table('connectors')->where('id', $c)->value('store_id') : null,
                default => null,
            };
        } catch (\Throwable) {
            $id = null;
        }

        return self::$storeCache[$key] = $id ? (int) $id : null;
    }

    /** Tên người thực hiện để hiện (cổng không phải Quản trị thì giấu tên nhân viên sàn) */
    public static function causerName(?Model $causer, array $props, bool $admin = true): string
    {
        if ($causer instanceof User) {
            if (! $admin && $causer->role === 'admin') return 'Quản trị';

            return $causer->name ?: ($causer->email ?? 'Tài khoản #'.$causer->id);
        }

        return $props['source'] ?? (($props['portal'] ?? '') === 'web' || ($props['portal'] ?? '') === 'api' ? 'Khách / hệ thống ngoài' : 'Hệ thống');
    }
}
