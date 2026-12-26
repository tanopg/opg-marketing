<?php

namespace App\Portal;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Trang chi tiết cho người không rành kỹ thuật: chia cột của bản ghi thành
 *  - trường "dễ hiểu" → tab "Thông tin", gom thẻ (Thông tin chính, Tiền & số lượng, Người liên quan, Liên kết, Liên hệ, Thời gian, Hình ảnh, Nội dung);
 *  - trường "kỹ thuật" (ID, khoá ngoại thô, mã tham chiếu / cổng, JSON, mã enum gốc, cờ demo…) → tab "Kỹ thuật" (cuối, chỉ mở khi cần).
 * Giá trị được "dịch": mã trạng thái → nhãn + màu, tiền, %, ngày (kèm "x ngày trước"), Có / Không, email / SĐT bấm được, ảnh, khoá ngoại → chip tên mở trang chi tiết.
 * Màn ghi đè bằng thuộc tính: $technical = [cột…] (ép vào Kỹ thuật), $friendly = [cột…] (ép vào Thông tin), $groups = [cột => 'Tên thẻ'].
 */
class Humanize
{
    /** Thẻ ở tab Thông tin, theo thứ tự hiện: tên => [icon, mô tả ngắn] */
    public const GROUPS = [
        'Thông tin chính' => 'info', 'Tiền & số lượng' => 'money', 'Người liên quan' => 'users', 'Liên kết' => 'link',
        'Liên hệ & địa chỉ' => 'chat', 'Thời gian' => 'clock', 'Hình ảnh' => 'image', 'Nội dung' => 'file',
    ];

    /** Cột luôn là kỹ thuật */
    public const TECH = [
        'id', 'uuid', 'batch_uuid', 'ref', 'txn_ref', 'gateway_txn_id', 'external_ref', 'external_id', 'external_sku', 'external_item_id', 'idempotency_key',
        'payload', 'meta', 'data', 'raw', 'context', 'properties', 'attribute_changes', 'is_demo', 'guard_name', 'log_name', 'subject_type', 'causer_type',
        'event_id', 'erp_id', 'template_id', 'active_key', 'ip', 'user_agent', 'consent_ip', 'sub_id', 'variant_key', 'settle_ref', 'deposit_ref',
        'platform_creator_id', 'buyer_external_id', 'google_id', 'next_attempt_at', 'attempts', 'last_error', 'topic', 'raw_status', 'checksum', 'pushed_qty',
        'notifiable_type', 'model_type', 'tier_code', 'rate_source_id', 'source_id', 'subject_id', 'causer_id', 'remember_token', 'email_verified_at',
    ];

    /** Mẫu tên cột kỹ thuật */
    public const TECH_PATTERNS = ['/_uuid$/', '/(^|_)(hash|token|cursor|signature|checksum|nonce)$/', '/_ref$/', '/^external_/', '/_external_id$/', '/^sync_/', '/_key$/', '/_ids$/', '/_erp_id$/', '/^erp_.*_id$/'];

    /** Cột chứa JSON luôn để ở Kỹ thuật dù là danh sách */
    public const JSON_KEYS = ['payload', 'meta', 'data', 'raw', 'context', 'properties', 'settings', 'options', 'attribute_changes', 'fields', 'lines', 'items', 'attributes', 'taxes', 'combo_lines', 'by_kind', 'conditions', 'actions'];

    /** Mã → nhãn chung theo tên cột (dùng khi màn / model không khai bảng nhãn) */
    public const BY_KEY = [
        'role' => ['admin' => 'Quản trị'],
        'channel' => ['web' => 'Website', 'app' => 'Ứng dụng', 'portal' => 'Cổng quản trị', 'pos' => 'Tại quầy', 'DIRECT' => 'Trực tiếp', 'ZALO' => 'Zalo', 'FACEBOOK' => 'Facebook', 'TIKTOK' => 'TikTok', 'tiktok' => 'TikTok', 'shopee' => 'Shopee', 'lazada' => 'Lazada', 'facebook' => 'Facebook', 'zalo' => 'Zalo'],
        'platform' => ['tiktok' => 'TikTok', 'shopee' => 'Shopee', 'lazada' => 'Lazada', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'web' => 'Website', 'tiki' => 'Tiki'],
        'gender' => ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'],
        'event' => ['created' => 'Tạo mới', 'updated' => 'Cập nhật', 'deleted' => 'Xoá', 'restored' => 'Khôi phục', 'login' => 'Đăng nhập', 'logout' => 'Đăng xuất'],
        'source' => ['manual' => 'Nhập tay', 'import' => 'Nhập từ file', 'platform' => 'Tạo trên platform', 'api' => 'API', 'sync' => 'Đồng bộ'],
    ];

    /** Trạng thái chung (cột status / *_status / state): mã => [nhãn, màu] */
    public const STATUS = [
        'pending' => ['Chờ xử lý', 'orange'], 'paid' => ['Đã thanh toán', 'green'], 'unpaid' => ['Chưa thanh toán', 'orange'], 'failed' => ['Thất bại', 'red'],
        'refunded' => ['Đã hoàn tiền', 'gray'], 'active' => ['Đang hoạt động', 'green'], 'inactive' => ['Ngừng hoạt động', 'gray'], 'approved' => ['Đã duyệt', 'green'],
        'rejected' => ['Bị từ chối', 'red'], 'cancelled' => ['Đã huỷ', 'gray'], 'canceled' => ['Đã huỷ', 'gray'], 'cancel' => ['Đã huỷ', 'gray'], 'completed' => ['Hoàn tất', 'green'],
        'done' => ['Hoàn tất', 'green'], 'draft' => ['Nháp', 'gray'], 'published' => ['Đã đăng', 'green'], 'error' => ['Lỗi', 'red'], 'success' => ['Thành công', 'green'],
        'processing' => ['Đang xử lý', 'blue'], 'open' => ['Đang mở', 'blue'], 'closed' => ['Đã đóng', 'gray'], 'confirmed' => ['Đã xác nhận', 'blue'], 'shipping' => ['Đang giao', 'blue'],
        'delivered' => ['Đã giao', 'green'], 'returned' => ['Đã trả hàng', 'gray'], 'expired' => ['Hết hạn', 'gray'], 'paused' => ['Tạm dừng', 'orange'], 'ended' => ['Đã kết thúc', 'gray'],
        'payable' => ['Chờ thanh toán', 'orange'], 'recorded' => ['Đã ghi nhận', 'blue'], 'selling' => ['Đang bán', 'blue'], 'none' => ['Không có', 'gray'], 'new' => ['Mới', 'blue'],
        'sent' => ['Đã gửi', 'blue'], 'accepted' => ['Đã chấp nhận', 'green'], 'declined' => ['Đã từ chối', 'red'], 'queued' => ['Trong hàng đợi', 'gray'], 'running' => ['Đang chạy', 'blue'],
        'awaiting_pickup' => ['Chờ lấy hàng', 'blue'], 'needs_info' => ['Cần bổ sung', 'blue'], 'received' => ['Đã nhận', 'blue'], 'resolved' => ['Đã giải quyết', 'green'],
        'sale' => ['Đơn bán', 'blue'], 'purchase' => ['Đơn mua', 'blue'], 'locked' => ['Đã khoá', 'red'], 'blocked' => ['Bị chặn', 'red'], 'verified' => ['Đã xác minh', 'green'],
    ];

    /** Màu kiểu Bootstrap của vài model → màu pill của cổng */
    private const COLOR_ALIAS = ['warning' => 'orange', 'info' => 'blue', 'primary' => 'purple', 'success' => 'green', 'danger' => 'red', 'secondary' => 'gray', 'muted' => 'gray'];

    private const ENUM_KEY = '/(^|_)(status|state|type|kind|role|source|gateway|method|channel|platform|provider|driver|mode|stage|action|event|scope|gender|decision|verdict|outcome|suggestion|purpose)$/';

    private const MONEY_KEY = '/^(?!qty_)(.*_)?(price|amount|total|subtotal|fee|fees|discount|cost|revenue|balance|gmv|budget|bonus|penalty)$|_value$|_fee_|^(amount|price)_|_amount_|^(min|max)_(order|discount)$|_price_|^rate_(video|live|post|story)_/';

    private const PERCENT_KEY = '/(_percent|_pct|^rate|_rate)$/';

    private const NUMBER_KEY = '/(^|_)(qty|quantity|count|stock|points|sold|views|likes|rows|minutes|hours|days|months|capacity|followers|attempts|on_hand|reserved|used|limit|threshold|weight_gram|length_cm|width_cm|height_cm|area_m2|step|sort|sort_order|position|level)$/';

    private const PEOPLE_KEY = '/^(user|customer|creator|owner|referrer|admin|actor|handler|studio_user|attributed_ctv|mcn)_id$|_by$/';

    private static array $resourceMap = [];

    // ------------------------------------------------------------------ fields

    /**
     * Mọi trường của bản ghi đã "dịch": danh sách mảng
     * [key, label, value, type, html, tech(bool), group, empty(bool), code(?mã gốc), fk(?['id', 'name', 'href', 'user'])].
     */
    public static function fields(Resource $res, Model $record): array
    {
        $declared = collect(rescue(fn () => $res->columns(), [], false))->keyBy(fn ($c) => $c[0]);
        // Màn tự viết detailInfo (vd nhật ký hoạt động) → dùng bộ [nhãn, giá trị, kiểu] của màn
        if ((new \ReflectionMethod($res, 'detailInfo'))->getDeclaringClass()->getName() !== Resource::class) {
            return collect($res->detailInfo($record))->map(function ($f) {
                $x = self::field(null, $f[0], $f[1], $f[2] ?? 'text', in_array($f[0], ['ID', 'IP', 'Trình duyệt', 'Route', 'Mã lô', 'Nguồn hệ thống', 'Đường dẫn', 'Nhóm nhật ký'], true));
                $x['group'] = self::groupOf($x);

                return $x;
            })->all();
        }
        $casts = $record->getCasts();
        $out = [];
        foreach ($record->getAttributes() as $key => $raw) {
            if (Labels::isSecret($key) || in_array($key, $record->getHidden(), true) || in_array($key, $res->detailHidden, true)) continue;
            $value = $record->getAttribute($key);
            $cast = (string) ($casts[$key] ?? '');
            if (is_string($value) && strlen($value) > 1 && in_array($value[0], ['{', '['], true) && is_array($j = json_decode($value, true))) $value = $j;
            $type = self::typeOf($key, $value, $raw, $cast);
            $tech = self::isTechnical($key, $value, $res);
            $f = self::field($key, Labels::for($key), $value, $type, $tech);
            // mã enum → nhãn + màu
            if (in_array($type, ['text', 'number'], true) && (is_string($raw) || is_int($raw)) && $raw !== '' && ($enum = self::enum($record, $key, $raw, $declared->get($key)))) {
                [$label, $color] = $enum;
                $f['type'] = 'enum';
                $f['code'] = (string) $raw;
                $f['html'] = self::pill($label, $color, preg_match('/(^|_)(channel|platform|provider|driver|system|carrier)$/', $key) ? \App\Support\BrandIcon::img((string) $raw, 14) : '');
                $f['text'] = $label;
            }
            // khoá ngoại → chip tên bản ghi, mở trang chi tiết
            if ($raw !== null && ($fk = self::foreign($res, $record, $key))) {
                $f['fk'] = $fk;
                $f['type'] = 'fk';
                $f['html'] = self::chip($fk);
                $f['text'] = $fk['name'];
                $f['tech'] = in_array($key, $res->technical, true);
            }
            $f['group'] = $res->groups[$key] ?? self::groupOf($f);
            $out[] = $f;
        }

        return $out;
    }

    private static function field(?string $key, string $label, mixed $value, string $type, bool $tech): array
    {
        $empty = $value === null || $value === '' || $value === [] || ($value instanceof \Illuminate\Support\Collection && $value->isEmpty());
        if ($type === 'datetime' && ! $empty && ! $value instanceof \DateTimeInterface && ! strtotime((string) $value)) $type = 'text';

        return ['key' => $key, 'label' => $label, 'value' => $value, 'type' => $type, 'html' => self::format($value, $type, true), 'text' => null,
            'tech' => $tech, 'group' => null, 'empty' => $empty, 'code' => null, 'fk' => null];
    }

    private static function typeOf(string $key, mixed $value, mixed $raw, string $cast): string
    {
        return match (true) {
            in_array($cast, ['bool', 'boolean'], true) || (preg_match('/^(is|has|can|allow|must|auto)_/', $key) && in_array($raw, [0, 1, '0', '1', true, false], true)) => 'bool',
            $cast === 'date' || $key === 'birthday' || (str_starts_with($key, 'date_') && is_string($raw) && strlen($raw) === 10) => 'date',
            str_starts_with($cast, 'date') || str_starts_with($cast, 'immutable_date') || str_ends_with($key, '_at') || str_ends_with($key, '_until') => 'datetime',
            is_array($value) || (is_object($value) && ! $value instanceof \DateTimeInterface) => array_is_list((array) $value) && collect((array) $value)->every(fn ($x) => is_scalar($x)) && ! in_array($key, self::JSON_KEYS, true)
                ? (self::isImageKey($key) ? 'images' : 'tags') : 'json',
            (bool) preg_match(self::MONEY_KEY, $key) && is_numeric($raw) && ! str_contains($key, 'percent') => 'money',
            (bool) preg_match(self::PERCENT_KEY, $key) && is_numeric($raw) && ! str_ends_with($key, 'rate_source') => 'percent',
            (is_int($raw) || is_float($raw)) && (bool) preg_match(self::NUMBER_KEY, $key) => 'number',
            is_string($raw) && str_contains($key, 'email') && filter_var($raw, FILTER_VALIDATE_EMAIL) => 'email',
            is_string($raw) && (bool) preg_match('/(^|_)(phone|zalo|hotline)$/', $key) => 'phone',
            is_string($raw) && $key === 'color_hex' => 'color',
            is_string($raw) && self::isImageKey($key) && (str_starts_with($raw, 'http') || str_starts_with($raw, '/')) => 'image',
            is_string($raw) && (bool) preg_match('#^https?://#', $raw) => 'link',
            is_string($raw) && (mb_strlen($raw) > 160 || str_contains($raw, "\n") || $raw !== strip_tags($raw)) => 'longtext',
            default => 'text',
        };
    }

    private static function isImageKey(string $key): bool
    {
        return (bool) preg_match('/(^|_)(image|images|avatar|logo|thumbnail|cover|banner|photo|photos|picture)(_url|_mobile)?$|^id_(front|back)$/', $key);
    }

    public static function isTechnical(string $key, mixed $value, ?Resource $res = null): bool
    {
        if ($res && in_array($key, $res->technical, true)) return true;
        if ($res && in_array($key, $res->friendly, true)) return false;
        if (in_array($key, self::TECH, true)) return true;
        foreach (self::TECH_PATTERNS as $p) if (preg_match($p, $key)) return true;
        if (str_ends_with($key, '_id') || (str_ends_with($key, '_by') && is_numeric($value))) return true; // khoá ngoại thô (chip tên vẫn hiện ở Thông tin nếu có quan hệ)
        if (is_string($value) && str_contains($value, '\\') && preg_match('/^[A-Z][A-Za-z]+\\\\/', $value)) return true; // tên lớp PHP
        if ((is_array($value) || is_object($value)) && ! $value instanceof \DateTimeInterface) {
            return in_array($key, self::JSON_KEYS, true) || ! array_is_list((array) $value) || ! collect((array) $value)->every(fn ($x) => is_scalar($x));
        }

        return false;
    }

    private static function groupOf(array $f): string
    {
        $k = (string) $f['key'];

        return match (true) {
            $f['type'] === 'fk' => (bool) preg_match(self::PEOPLE_KEY, $k) || ($f['fk']['user'] ?? false) ? 'Người liên quan' : 'Liên kết',
            in_array($f['type'], ['money', 'percent', 'number'], true) => 'Tiền & số lượng',
            in_array($f['type'], ['datetime', 'date'], true) => 'Thời gian',
            in_array($f['type'], ['image', 'images'], true) => 'Hình ảnh',
            in_array($f['type'], ['email', 'phone'], true) || (bool) preg_match('/(^|_)(address|street|province|district|ward|city|country|ship_to|website|zalo)$/', $k) => 'Liên hệ & địa chỉ',
            $f['type'] === 'link' => 'Liên kết',
            $f['type'] === 'longtext' => 'Nội dung',
            default => 'Thông tin chính',
        };
    }

    // ------------------------------------------------------------------ enum

    /** Nhãn + màu cho mã: cột khai 'map' của màn → hằng số model (STATUSES, TYPES, KINDS, <COT>S…) → bảng chung → mã làm đẹp */
    public static function enum(Model|string|null $model, string $key, mixed $code, ?array $col = null): ?array
    {
        $code = (string) $code;
        $isStatus = (bool) preg_match('/(^|_)(status|state)$/', $key);
        $label = null; $color = null;
        if ($col && isset($col['map']) && is_array($col['map']) && isset($col['map'][$code])) {
            $label = $col['map'][$code];
            $color = $col['colors'][$code] ?? null;
        }
        $cls = is_object($model) ? $model::class : $model;
        if ($label === null && $cls) {
            foreach (self::constCandidates($key) as [$labels, $colors]) {
                $map = self::constOf($cls, $labels);
                if (is_array($map) && ! array_is_list($map) && isset($map[$code]) && is_string($map[$code]) && $map[$code] !== '') {
                    $label = $map[$code];
                    foreach ($colors as $cc) if (is_array($cm = self::constOf($cls, $cc)) && isset($cm[$code])) { $color = $cm[$code]; break; }
                    break;
                }
            }
        }
        if ($label === null && isset(self::BY_KEY[$key][$code])) $label = self::BY_KEY[$key][$code];
        if ($label === null && $isStatus && isset(self::STATUS[$code])) [$label, $color] = self::STATUS[$code];
        if ($label === null) {
            if (! preg_match(self::ENUM_KEY, $key) || ! preg_match('/^[A-Za-z][A-Za-z0-9_\-]{0,40}$/', $code) || ctype_digit($code)) return null;
            $label = Str::ucfirst(str_replace(['_', '-'], ' ', strtolower($code)));
        }
        if ($color === null && $isStatus) $color = self::STATUS[$code][1] ?? 'gray';
        if ($color !== null) $color = self::COLOR_ALIAS[$color] ?? $color;

        return [$label, $color];
    }

    /** Tên hằng số thử theo cột: status → STATUSES / ST, colors COLORS / STATUS_COLORS; kind → KINDS, KIND_COLORS; partner_type → PARTNER_TYPES… */
    private static function constCandidates(string $key): array
    {
        $up = strtoupper($key);
        $plural = strtoupper(Str::plural($key));
        $out = [];
        if ($key === 'status') $out[] = [['STATUSES', 'ST'], ['COLORS', 'STATUS_COLORS']];
        $out[] = [[$plural, $up.'S'], [$up.'_COLORS', $plural.'_COLORS']];
        if (str_ends_with($key, '_status')) $out[] = [[strtoupper(substr($key, 0, -7))], [strtoupper(substr($key, 0, -7)).'_COLORS']]; // deposit_status → DEPOSIT
        if (str_ends_with($key, '_type') || str_ends_with($key, '_kind')) $out[] = [[strtoupper(Str::plural(substr($key, 0, -5))), 'TYPES', 'KINDS'], []];

        return collect($out)->map(fn ($c) => [array_unique($c[0]), array_unique($c[1])])
            ->flatMap(fn ($c) => array_map(fn ($l) => [$l, $c[1]], $c[0]))->all();
    }

    private static function constOf(string $cls, string $name): mixed
    {
        return defined($cls.'::'.$name) ? constant($cls.'::'.$name) : null;
    }

    /** $icon: HTML đã an toàn đặt trước nhãn (logo kênh — App\Support\BrandIcon::img) */
    public static function pill(string $label, ?string $color, string $icon = ''): string
    {
        return $color ? '<span class="p-tag-'.e($color).'">'.$icon.e($label).'</span>' : '<span'.($icon !== '' ? ' class="inline-flex items-center gap-1.5"' : '').'>'.$icon.e($label).'</span>';
    }

    // ------------------------------------------------------------------ khoá ngoại

    /** Khoá ngoại có quan hệ belongsTo → ['id', 'name', 'href', 'user', 'avatar'] */
    public static function foreign(Resource $res, Model $record, string $key): ?array
    {
        if (! str_ends_with($key, '_id') && ! str_ends_with($key, '_by')) return null;
        $base = str_ends_with($key, '_id') ? substr($key, 0, -3) : $key;
        $names = array_unique([Str::camel($base), Str::camel($key), $key === 'created_by' ? 'creator' : null]);
        foreach (array_filter($names) as $rel) {
            if (! method_exists($record, $rel)) continue;
            try {
                $relation = $record->{$rel}();
                if (! $relation instanceof BelongsTo) continue;
                $related = $record->relationLoaded($rel) ? $record->getRelation($rel) : $relation->getResults();
            } catch (\Throwable) { continue; }
            if (! $related instanceof Model) return null;
            $isUser = $related instanceof User;
            $name = (string) ($related->name ?? $related->title ?? $related->display_name ?? $related->full_name ?? $related->code ?? $related->email ?? '');
            if ($name === '') $name = '#'.$related->getKey();
            if (isset($related->code) && $related->code !== $name && ! $isUser && mb_strlen((string) $related->code) <= 24) $name .= ' · '.$related->code;

            return ['id' => $related->getKey(), 'name' => $name, 'href' => self::recordUrl($res->portal, $related), 'user' => $isUser,
                'avatar' => $isUser ? ($related->avatar_url ?? null) : null, 'sub' => $isUser ? ($related->email ?? $related->phone ?? null) : null];
        }

        return null;
    }

    /** Link trang chi tiết của bản ghi trong cổng hiện tại: đơn → trang đơn riêng; còn lại → màn khai cùng model (ưu tiên màn chính) */
    public static function recordUrl(string $portal, Model $m): ?string
    {
        $key = self::resourceFor($portal, $m::class);

        return $key ? route('portal.crud.show', [$portal, $key, $m->getKey()]) : null;
    }

    private static function resourceFor(string $portal, string $model): ?string
    {
        if (! array_key_exists($portal, self::$resourceMap)) {
            $map = [];
            $preferred = ['users', 'products', 'stores', 'brands', 'categories', 'warehouses', 'coupons', 'commissions', 'payouts', 'returns', 'bookings', 'live-rooms', 'customers', 'creators'];
            $entries = collect(Registry::MAP[$portal] ?? [])->sortBy(fn ($cls, $k) => ($i = array_search($k, $preferred, true)) === false ? 999 : $i);
            foreach ($entries as $k => $cls) {
                $props = rescue(fn () => (new \ReflectionClass($cls))->getDefaultProperties(), [], false);
                if (empty($props['model']) || ($props['canView'] ?? true) === false || isset($map[$props['model']])) continue;
                if ($portal === 'admin' && ! rescue(fn () => (bool) auth()->user()?->can(\App\Auth\Permissions::forResource($k)), false, false)) continue;
                $map[$props['model']] = $k;
            }
            self::$resourceMap[$portal] = $map;
        }

        return self::$resourceMap[$portal][$model] ?? null;
    }

    public static function chip(array $fk): string
    {
        $inner = $fk['user']
            ? '<span class="w-6 h-6 rounded-full shrink-0 grid place-items-center text-[11px] font-semibold bg-brand/10 text-brand overflow-hidden">'
                .($fk['avatar'] ? '<img src="'.e($fk['avatar']).'" class="w-full h-full object-cover" alt="">' : e(mb_strtoupper(mb_substr(trim($fk['name']), 0, 1))))
                .'</span><span class="min-w-0"><span class="block truncate font-medium">'.e($fk['name']).'</span>'.($fk['sub'] ? '<span class="block truncate text-[12px] text-muted font-normal">'.e($fk['sub']).'</span>' : '').'</span>'
            : '<span class="truncate font-medium">'.e($fk['name']).'</span>';
        $cls = 'inline-flex items-center gap-2 max-w-full rounded-lg border border-line px-2 py-1 align-middle';

        return $fk['href']
            ? '<a href="'.e($fk['href']).'" class="'.$cls.' hover:border-brand hover:text-brand transition-colors" title="Mở trang chi tiết">'.$inner.'<svg class="w-3.5 h-3.5 shrink-0 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></a>'
            : '<span class="'.$cls.'">'.$inner.'</span>';
    }

    // ------------------------------------------------------------------ định dạng

    /** Giá trị → HTML. $rich: ngày kèm "x ngày trước", văn bản dài thu gọn */
    public static function format(mixed $v, string $type = 'text', bool $rich = false): string
    {
        if ($v === null || $v === '' || $v === [] || ($v instanceof \Illuminate\Support\Collection && $v->isEmpty())) return '<span class="text-muted">—</span>';
        try {
            return match ($type) {
                'number' => e(self::number($v)),
                'percent' => e(rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',')).'%',
                'money' => '<span class="font-semibold tabular-nums whitespace-nowrap">'.e(number_format((float) $v, 0, ',', '.')).' đ</span>',
                'bool' => $v ? '<span class="inline-flex items-center gap-1 text-[#15803D] font-medium"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l5 5 9-10"/></svg>Có</span>'
                    : '<span class="inline-flex items-center gap-1 text-muted"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6L6 18"/></svg>Không</span>',
                'datetime' => self::datetime($v, $rich),
                'date' => e(Carbon::parse($v)->format('d/m/Y')),
                'tags' => collect($v)->map(fn ($x) => '<span class="p-tag-gray mr-1 mb-1 inline-flex">'.e(is_scalar($x) ? (is_bool($x) ? ($x ? 'Có' : 'Không') : $x) : json_encode($x, JSON_UNESCAPED_UNICODE)).'</span>')->join(''),
                'image' => '<a href="'.e($v).'" target="_blank"><img src="'.e($v).'" class="w-24 h-24 rounded-lg object-cover border border-line" alt="" loading="lazy"></a>',
                'images' => '<div class="flex flex-wrap gap-2">'.collect($v)->take(12)->map(fn ($x) => '<a href="'.e($x).'" target="_blank"><img src="'.e($x).'" class="w-16 h-16 rounded-lg object-cover border border-line" alt="" loading="lazy"></a>')->join('')
                    .(count($v) > 12 ? '<span class="w-16 h-16 rounded-lg border border-line grid place-items-center text-muted text-[13px]">+'.(count($v) - 12).'</span>' : '').'</div>',
                'json' => '<pre class="text-xs whitespace-pre-wrap break-all bg-black/[.03] rounded p-2 max-h-64 overflow-auto">'.e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)).'</pre>',
                'link' => '<a href="'.e($v).'" target="_blank" rel="noopener" class="text-brand hover:underline break-all">'.e(Str::limit(preg_replace('#^https?://(www\.)?#', '', (string) $v), 60)).'</a>',
                'email' => '<a href="mailto:'.e($v).'" class="text-brand hover:underline break-all">'.e($v).'</a>',
                'phone' => '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', (string) $v)).'" class="text-brand hover:underline whitespace-nowrap">'.e($v).'</a>',
                'color' => '<span class="inline-flex items-center gap-2"><span class="w-4 h-4 rounded border border-line" style="background:'.e($v).'"></span>'.e($v).'</span>',
                'longtext' => self::longtext((string) $v, $rich),
                'html' => (string) $v,
                default => nl2br(e(is_scalar($v) ? (is_bool($v) ? ($v ? 'Có' : 'Không') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE))),
            };
        } catch (\Throwable) {
            return e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE));
        }
    }

    public static function money(mixed $v): string
    {
        return number_format((float) $v, 0, ',', '.').' đ';
    }

    private static function number(mixed $v): string
    {
        return is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') : (string) $v;
    }

    private static function datetime(mixed $v, bool $rich): string
    {
        $d = Carbon::parse($v)->timezone(config('app.timezone'));
        $s = e($d->format('d/m/Y H:i'));

        return $rich ? '<span class="whitespace-nowrap">'.$s.'</span> <span class="text-muted text-[12.5px] whitespace-nowrap">('.e($d->copy()->locale('vi')->diffForHumans()).')</span>' : $s;
    }

    private static function longtext(string $v, bool $rich): string
    {
        $plain = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h\d)\s*\/?>/i', "\n", $v)), ENT_QUOTES | ENT_HTML5));
        $plain = preg_replace("/\n{3,}/", "\n\n", $plain);
        if (! $rich || mb_strlen($plain) <= 400) return nl2br(e($plain));

        return '<div x-data="{ more: false }"><div :class="more ? \'\' : \'line-clamp-4\'" class="whitespace-pre-line">'.e($plain).'</div>'
            .'<button type="button" @click="more = !more" class="mt-1 text-brand text-[13px] hover:underline" x-text="more ? \'Thu gọn\' : \'Xem thêm\'">Xem thêm</button></div>';
    }

    // ------------------------------------------------------------------ tiêu đề, tóm tắt

    /** Tiêu đề trang chi tiết: tên bản ghi; không có tên → "Giao dịch VNPay 700.320 đ · Đơn #…" */
    public static function title(Resource $res, Model $record): string
    {
        foreach (['name', 'title', 'display_name', 'full_name', 'store_name'] as $c) {
            if (is_string($v = $record->getAttribute($c)) && trim($v) !== '') return $v;
        }
        $parts = [Str::ucfirst($res->singular)];
        foreach (['gateway', 'platform'] as $c) {
            if (($code = $record->getAttribute($c)) && is_string($code) && ($enum = self::enum($record, $c, $code, collect(rescue(fn () => $res->columns(), [], false))->firstWhere(0, $c))) && mb_strlen($enum[0]) <= 28) {
                $parts[] = $enum[0];
                break;
            }
        }
        foreach (['code', 'order_no', 'order_name', 'period'] as $c) {
            if (is_scalar($v = $record->getAttribute($c)) && (string) $v !== '') { $parts[] = (string) $v; break; }
        }
        foreach (['amount', 'total', 'amount_total', 'order_value', 'refund_amount', 'gross_amount'] as $c) {
            if (is_numeric($v = $record->getAttribute($c))) { $parts[] = self::money($v); break; }
        }
        if (count($parts) === 1) { // không có mã / tiền → chữ chính hoặc tên bản ghi liên quan (SP, người, kho…)
            foreach (['keyword', 'sku', 'label', 'question', 'subject', 'description'] as $c) {
                if (is_string($v = $record->getAttributes()[$c] ?? null) && trim($v) !== '') { $parts[] = '“'.Str::limit($v, 60).'”'; break; }
            }
        }
        if (count($parts) === 1) {
            foreach (['product_id', 'product_variant_id', 'creator_id', 'user_id', 'spec_attribute_id', 'warehouse_id', 'store_id'] as $c) {
                if ($record->getAttribute($c) && ($fk = self::foreign($res, $record, $c))) { $parts[] = '· '.$fk['name']; break; }
            }
        }
        $t = implode(' ', $parts);
        if ($record->getAttribute('order_id') && method_exists($record, 'order') && ($order = rescue(fn () => $record->order, null, false)) && $order->code && ! str_contains($t, $order->code)) {
            $t .= ' · Đơn '.$order->code;
        }

        return count($parts) === 1 && ! str_contains($t, '·') ? $t.' #'.$record->getKey() : $t;
    }

    /** Trường cho thẻ Tóm tắt: trạng thái, số tiền chính, gian hàng / người, ngày chính */
    public static function summary(array $fields): array
    {
        $f = collect($fields)->reject(fn ($x) => $x['empty'] || $x['key'] === 'id');
        if ($f->every(fn ($x) => $x['key'] === null)) { // màn tự khai detailInfo
            $keys = ['Trạng thái', 'Trạng thái duyệt', 'Đang hoạt động', 'Hiển thị', 'Có thể bán', 'Loại', 'Vai trò', 'Tạo lúc', 'Cập nhật lúc'];

            return $f->filter(fn ($x) => in_array($x['label'], $keys, true))->sortBy(fn ($x) => array_search($x['label'], $keys))->values()->all();
        }
        $status = $f->filter(fn ($x) => $x['type'] === 'enum' && preg_match('/(^|_)(status|state)$/', $x['key']))->take(3);
        $kind = $f->filter(fn ($x) => $x['type'] === 'enum' && preg_match('/^(type|kind|role|gateway|payment_method|platform|channel|partner_type|product_type)$/', $x['key']))->take(2);
        $flags = $f->filter(fn ($x) => $x['type'] === 'bool' && in_array($x['key'], ['is_active', 'active', 'is_visible', 'sale_ok', 'enabled', 'is_public', 'paid'], true))->take(2);
        $moneyOrder = ['amount', 'total', 'amount_total', 'order_value', 'price', 'sale_price', 'refund_amount', 'gross_amount', 'subtotal', 'balance', 'budget'];
        $money = $f->filter(fn ($x) => $x['type'] === 'money' && ! $x['tech'])->sortBy(fn ($x) => ($i = array_search($x['key'], $moneyOrder, true)) === false ? 99 : $i)->take(2);
        $links = $f->filter(fn ($x) => $x['type'] === 'fk' && in_array($x['key'], ['store_id', 'user_id', 'customer_id', 'order_id', 'creator_id', 'owner_id', 'brand_id'], true))->take(3);
        $dateOrder = ['paid_at', 'approved_at', 'completed_at', 'confirmed_at', 'delivered_at', 'starts_at', 'ends_at', 'expires_at', 'eligible_at', 'published_at', 'last_login_at'];
        $dates = $f->filter(fn ($x) => in_array($x['key'], $dateOrder, true))->sortBy(fn ($x) => array_search($x['key'], $dateOrder, true))->take(2)
            ->merge($f->filter(fn ($x) => $x['key'] === 'created_at'));

        return $status->merge($kind)->merge($flags)->merge($money)->merge($links)->merge($dates)->unique('label')->values()->all();
    }

    /** Bảng khoá / giá trị cho JSON (tab Kỹ thuật): [đường dẫn, nhãn, giá trị chữ] */
    public static function jsonRows(mixed $v, int $limit = 200): array
    {
        $arr = json_decode(json_encode($v, JSON_UNESCAPED_UNICODE), true);
        if (! is_array($arr)) return [['', 'Giá trị', (string) $arr]];
        $rows = [];
        foreach (Arr::dot($arr) as $path => $x) {
            if (count($rows) >= $limit) break;
            $last = (string) Str::afterLast((string) $path, '.');
            $rows[] = [(string) $path, ctype_digit($last) ? '#'.((int) $last + 1) : Labels::for($last), match (true) {
                is_bool($x) => $x ? 'Có' : 'Không', $x === null => '—', $x === [] => '—', is_array($x) => json_encode($x, JSON_UNESCAPED_UNICODE), default => (string) $x,
            }];
        }

        return $rows;
    }
}
