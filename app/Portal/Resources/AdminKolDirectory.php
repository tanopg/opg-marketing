<?php

namespace App\Portal\Resources;

use App\Models\{KolDirectory, KolDirectoryContact, User};
use App\Portal\Resource;
use App\Support\KolDirectoryService;
use Illuminate\Database\Eloquent\{Builder, Model};

/**
 * Danh Bạ KOL: KOL / KOC mình liên hệ, chỉ nguồn có đồng ý (nhập tay, file có ngày đồng ý). Ghi lần liên hệ, không liên hệ nữa; nhập từ CSV / XLSX.
 */
class AdminKolDirectory extends Resource
{
    public string $title = 'Danh Bạ KOL';
    public string $singular = 'KOL';
    public string $model = KolDirectory::class;
    public bool $canDelete = true;
    public array $with = ['owner'];
    public array $detailHidden = ['channels', 'niches_text', 'platforms', 'handles'];

    public function stats(): array
    {
        return [$this->kpi('Danh bạ KOL', KolDirectory::query(), ['icon' => 'users', 'color' => 'partners']),
            $this->kpi('Mới', KolDirectory::where('status', 'new'), ['icon' => 'plus', 'color' => 'info', 'tab' => 'new']),
            $this->kpi('Đang liên hệ', KolDirectory::whereIn('status', ['contacted', 'interested']), ['icon' => 'chat', 'color' => 'warn', 'tab' => 'working']),
            $this->kpi('Đã hợp tác', KolDirectory::where('status', 'onboarded'), ['icon' => 'check', 'color' => 'ok', 'tab' => 'onboarded'])];
    }

    public function query(): Builder { return KolDirectory::query(); }

    public static function followerBuckets(): array
    {
        return ['0-10000' => 'Dưới 10k', '10000-100000' => '10k – 100k', '100000-500000' => '100k – 500k', '500000-1000000' => '500k – 1 triệu', '1000000-' => 'Trên 1 triệu'];
    }

    public static function priceBuckets(): array
    {
        return ['0-1000000' => 'Dưới 1 triệu', '1000000-5000000' => '1 – 5 triệu', '5000000-20000000' => '5 – 20 triệu', '20000000-' => 'Trên 20 triệu'];
    }

    /** Cột chính */
    public static function baseColumns(): array
    {
        return [['avatar_url', '', 'image'], ['name', 'KOL', 'text', 'class' => 'font-semibold'],
            ['platforms', 'Nền tảng', 'text', 'value' => fn ($r) => $r->platformList(), 'filterable' => false],
            ['followers_total', 'Follower', 'text', 'value' => fn ($r) => number_format($r->followers_total, 0, ',', '.'), 'sort' => 'followers_total', 'filterable' => false],
            ['niches', 'Ngách', 'text', 'value' => fn ($r) => $r->nicheList(), 'filterable' => false], ['city', 'Tỉnh / thành'],
            ['price', 'Báo giá', 'text', 'value' => fn ($r) => $r->price_min === null ? '—' : number_format($r->price_min, 0, ',', '.').($r->price_max > $r->price_min ? ' – '.number_format($r->price_max, 0, ',', '.') : '').' đ', 'sort' => 'price_min', 'filterable' => false]];
    }

    public function columns(): array
    {
        return [...self::baseColumns(),
            ['status', 'Trạng thái', 'tag', 'value' => fn ($r) => [KolDirectory::STATUSES[$r->status] ?? $r->status, KolDirectory::STATUS_COLORS[$r->status] ?? 'gray'], 'sort' => 'status', 'filter' => 'status', 'map' => KolDirectory::STATUSES],
            ['source', 'Nguồn', 'text', 'map' => KolDirectory::SOURCES], ['owner.name', 'Phụ trách'], ['last_contacted_at', 'Liên hệ gần nhất', 'datetime']];
    }

    /** Bộ lọc chính */
    public static function baseFilters(): array
    {
        $range = fn (string $col) => function ($q, $v) use ($col) {
            [$a, $b] = array_pad(explode('-', (string) $v, 2), 2, '');
            if ($a !== '') $q->where($col, '>=', (int) $a);
            if ($b !== '') $q->where($col, '<', (int) $b);
        };

        return [['key' => 'q', 'label' => 'Tìm tên, kênh, thẻ', 'type' => 'search', 'columns' => ['name', 'handles', 'tags', 'bio']],
            ['key' => 'niche', 'label' => 'Ngách', 'type' => 'select', 'options' => array_combine(KolDirectory::NICHES, KolDirectory::NICHES), 'apply' => fn ($q, $v) => $q->where('niches_text', 'like', '%'.mb_strtolower($v).'%')],
            ['key' => 'platform', 'label' => 'Nền tảng', 'type' => 'select', 'options' => KolDirectory::PLATFORMS, 'apply' => fn ($q, $v) => $q->where('platforms', 'like', '%,'.$v.',%')],
            ['key' => 'followers', 'label' => 'Follower', 'type' => 'select', 'options' => self::followerBuckets(), 'apply' => $range('followers_total')],
            ['key' => 'price', 'label' => 'Báo giá', 'type' => 'select', 'options' => self::priceBuckets(), 'apply' => function ($q, $v) {
                [$a, $b] = array_pad(explode('-', (string) $v, 2), 2, '');
                $q->whereNotNull('price_min');
                if ($a !== '') $q->where('price_max', '>=', (int) $a);
                if ($b !== '') $q->where('price_min', '<', (int) $b);
            }],
            ['key' => 'city', 'label' => 'Tỉnh / thành', 'type' => 'select', 'options' => rescue(fn () => KolDirectory::whereNotNull('city')->distinct()->orderBy('city')->pluck('city', 'city')->all(), [], false)],
            ['key' => 'gender', 'label' => 'Giới tính', 'type' => 'select', 'options' => KolDirectory::GENDERS]];
    }

    public function filters(): array
    {
        return [...self::baseFilters(), ['key' => 'status', 'label' => 'Trạng thái', 'type' => 'select', 'options' => KolDirectory::STATUSES],
            ['key' => 'source', 'label' => 'Nguồn', 'type' => 'select', 'options' => KolDirectory::SOURCES],
        ];
    }

    public function tabs(): array
    {
        return ['new' => ['Mới', fn ($q) => $q->where('status', 'new')], 'working' => ['Đang liên hệ', fn ($q) => $q->whereIn('status', ['contacted', 'interested'])],
            'onboarded' => ['Đã hợp tác', fn ($q) => $q->where('status', 'onboarded')], 'stop' => ['Từ chối / không liên hệ', fn ($q) => $q->whereIn('status', ['declined', 'do_not_contact'])]];
    }

    public function fields(?Model $r): array
    {
        $staff = User::where('role', 'admin')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
        $rates = [];
        foreach (KolDirectory::RATES as $f => $l) {
            $rates[] = ['rate_'.$f.'_min', $l.' từ', 'money', 'section' => 'Báo giá (đ)', 'width' => 'md'];
            $rates[] = ['rate_'.$f.'_max', $l.' đến', 'money', 'section' => 'Báo giá (đ)', 'width' => 'md'];
        }

        return [
            ['name', 'Tên KOL', 'text', 'required' => true, 'section' => 'Thông tin KOL', 'icon' => 'users'], ['gender', 'Giới tính', 'select', 'options' => ['' => '—'] + KolDirectory::GENDERS, 'section' => 'Thông tin KOL'],
            ['city', 'Tỉnh / thành', 'text', 'section' => 'Thông tin KOL'], ['avatar_url', 'Ảnh đại diện', 'image', 'section' => 'Thông tin KOL'],
            ['niches', 'Ngách', 'tags', 'section' => 'Thông tin KOL', 'help' => 'vd: '.implode(', ', array_slice(KolDirectory::NICHES, 0, 5))],
            ['bio', 'Giới thiệu', 'textarea', 'section' => 'Thông tin KOL'], ['audience_notes', 'Khán giả (độ tuổi, giới tính, khu vực…)', 'textarea', 'section' => 'Thông tin KOL'],
            ['channels', 'Kênh', 'repeater', 'span' => 2, 'section' => 'Kênh & chỉ số', 'icon' => 'video', 'columns' => [['platform', 'Nền tảng', 'select', 'options' => KolDirectory::PLATFORMS], ['handle', 'Tên kênh'],
                ['url', 'Link kênh'], ['followers', 'Follower (12k, 1.2m)'], ['avg_views', 'Lượt xem TB'], ['engagement_rate', 'Tương tác %']]],
            ...$rates,
            ['phone', 'SĐT', 'text', 'section' => 'Liên hệ (chỉ khi KOL đồng ý)', 'icon' => 'phone'], ['email', 'Email', 'email', 'section' => 'Liên hệ (chỉ khi KOL đồng ý)'], ['zalo', 'Zalo', 'text', 'section' => 'Liên hệ (chỉ khi KOL đồng ý)'],
            ['consent_at', 'Ngày KOL đồng ý', 'datetime', 'required' => true, 'default' => now(), 'section' => 'Đồng ý của KOL (bắt buộc)', 'icon' => 'shield'],
            ['consent_by', 'Hình thức / người ghi nhận', 'text', 'required' => true, 'section' => 'Đồng ý của KOL (bắt buộc)', 'placeholder' => 'vd: Gọi điện 04/12, KOL xác nhận qua Zalo — Lan (sales)'],
            ['consent_text', 'Nội dung KOL đã đồng ý', 'textarea', 'required' => true, 'default' => KolDirectory::CONSENT_TEXT, 'section' => 'Đồng ý của KOL (bắt buộc)'],
            ['status', 'Trạng thái', 'select', 'options' => KolDirectory::STATUSES, 'sidebar' => true], ['owner_id', 'Nhân viên phụ trách', 'select', 'options' => ['' => '—'] + $staff, 'sidebar' => true],
            ['tags', 'Thẻ', 'tags', 'sidebar' => true], ['notes', 'Ghi chú nội bộ', 'textarea', 'sidebar' => true],
        ];
    }

    public function rules(?Model $r): array
    {
        $rules = ['name' => 'required|string|max:120', 'gender' => 'nullable|in:'.implode(',', array_keys(KolDirectory::GENDERS)), 'city' => 'nullable|string|max:120', 'avatar_url' => 'nullable|string|max:500',
            'niches' => 'nullable|string|max:500', 'bio' => 'nullable|string|max:3000', 'audience_notes' => 'nullable|string|max:2000',
            'channels' => 'nullable|array', 'channels.*.platform' => 'nullable|in:'.implode(',', array_keys(KolDirectory::PLATFORMS)), 'channels.*.handle' => 'nullable|string|max:120',
            'channels.*.url' => 'nullable|url|max:255', 'channels.*.followers' => 'nullable|string|max:20', 'channels.*.avg_views' => 'nullable|string|max:20', 'channels.*.engagement_rate' => 'nullable|numeric|min:0|max:100',
            'phone' => 'nullable|string|max:20', 'email' => 'nullable|email|max:190', 'zalo' => 'nullable|string|max:60',
            'consent_at' => 'required|date|before_or_equal:now', 'consent_by' => 'required|string|max:190', 'consent_text' => 'required|string|max:3000',
            'status' => 'required|in:'.implode(',', array_keys(KolDirectory::STATUSES)), 'owner_id' => 'nullable|exists:users,id', 'tags' => 'nullable|string|max:500', 'notes' => 'nullable|string|max:3000'];
        foreach (array_keys(KolDirectory::RATES) as $f) {
            $rules['rate_'.$f.'_min'] = 'nullable|integer|min:0';
            $rules['rate_'.$f.'_max'] = 'nullable|integer|min:0|gte:rate_'.$f.'_min';
        }

        return $rules;
    }

    /** Kênh từ repeater: bỏ dòng trống, số follower / lượt xem dạng 12k → số */
    public static function channelsFrom(mixed $rows): array
    {
        return array_map(fn ($c) => array_filter(['platform' => ($c['platform'] ?? '') ?: 'other', 'handle' => trim($c['handle']), 'url' => trim((string) ($c['url'] ?? '')) ?: null,
            'followers' => ($c['followers'] ?? '') !== '' ? KolDirectory::number($c['followers']) : null, 'avg_views' => ($c['avg_views'] ?? '') !== '' ? KolDirectory::number($c['avg_views']) : null,
            'engagement_rate' => ($c['engagement_rate'] ?? '') !== '' ? (float) $c['engagement_rate'] : null], fn ($v) => $v !== null), array_values(array_filter((array) $rows, fn ($c) => is_array($c) && trim((string) ($c['handle'] ?? '')) !== '')));
    }

    public function prepare(array $d, ?Model $r): array
    {
        $d['niches'] = collect(explode(',', (string) ($d['niches'] ?? '')))->map(fn ($x) => trim($x))->filter()->unique()->values()->all() ?: null;
        $d['channels'] = self::channelsFrom($d['channels'] ?? []);
        $d['phone'] = KolDirectoryService::phone($d['phone'] ?? null) ?? (($d['phone'] ?? '') ?: null);
        $dup = $d['channels'] ? KolDirectory::findByChannels($d['channels']) : null;
        if ($dup && $dup->id !== $r?->id) throw \Illuminate\Validation\ValidationException::withMessages(['channels' => 'Kênh đã có trong danh bạ: '.$dup->name.' (#'.$dup->id.').']);

        return $r ? $d : $d + ['source' => 'manual', 'owner_id' => $d['owner_id'] ?? $this->user()->id];
    }

    public function headerLinks(): array
    {
        return [['Nhập từ file', route('admin.kol-import')], ['Tải file mẫu', route('admin.kol-import.template')]];
    }

    public function actions(): array
    {
        return [
            'contact' => ['Ghi lần liên hệ', 'primary', 'prompt' => self::contactPrompt(), 'visible' => fn ($r) => $r->status !== 'do_not_contact',
                'handle' => fn ($r, $req) => KolDirectoryService::logContact($r, $this->user(), $req->only(['contacted_at', 'channel', 'outcome', 'note'])) ? 'Đã ghi lần liên hệ.' : null],
            'stop' => ['Không liên hệ nữa', 'danger', 'visible' => fn ($r) => $r->status !== 'do_not_contact',
                'prompt' => [['reason', 'Lý do (vd KOL yêu cầu ngừng liên hệ)', 'textarea', 'rules' => 'nullable|string|max:500']],
                'handle' => fn ($r, $req) => KolDirectoryService::doNotContact($r, $this->user(), $req->input('reason'))],
        ];
    }

    public static function contactPrompt(): array
    {
        return [['contacted_at', 'Thời gian (Y-m-d H:i)', 'text', 'default' => fn () => now()->format('Y-m-d H:i'), 'rules' => 'nullable|date|before_or_equal:now'],
            ['channel', 'Kênh liên hệ', 'select', 'options' => KolDirectoryContact::CHANNELS, 'rules' => 'required|in:'.implode(',', array_keys(KolDirectoryContact::CHANNELS))],
            ['outcome', 'Kết quả', 'select', 'options' => array_diff_key(KolDirectoryContact::OUTCOMES, ['onboarded' => 1]), 'rules' => 'required|in:talked,no_answer,interested,follow_up,declined,do_not_contact'],
            ['note', 'Ghi chú', 'textarea', 'rules' => 'nullable|string|max:2000']];
    }

    /** Các phần của trang chi tiết */
    public static function sections(KolDirectory $r): array
    {
        return array_values(array_filter([
            ['title' => 'Hồ sơ', 'cols' => true, 'fields' => [['Tên', $r->name], ['Giới tính', KolDirectory::GENDERS[$r->gender] ?? null], ['Tỉnh / thành', $r->city], ['Ngách', $r->niches ?? [], 'tags'],
                ['Follower (tổng)', $r->followers_total, 'number'], ['Nền tảng', $r->platformList()], ['Giới thiệu', $r->bio], ['Khán giả', $r->audience_notes],
                ['Nguồn', KolDirectory::SOURCES[$r->source] ?? $r->source], ['Thẻ', $r->tags], ['Ghi chú nội bộ', $r->notes]]],
            ['title' => 'Liên hệ', 'fields' => [['SĐT', $r->phone], ['Email', $r->email], ['Zalo', $r->zalo]]],
            ['title' => 'Đồng ý của KOL', 'fields' => [['Ngày đồng ý', $r->consent_at, 'datetime'], ['Hình thức / người ghi nhận', $r->consent_by], ['Nội dung', $r->consent_text], ['IP', $r->consent_ip]]],
            ['title' => 'Kênh', 'tab' => 'Kênh & chỉ số', 'table' => ['rows' => $r->channels ?? [], 'columns' => [['platform', 'Nền tảng', 'text', 'value' => fn ($x) => KolDirectory::PLATFORMS[$x['platform'] ?? 'other'] ?? ''],
                ['handle', 'Kênh', 'text', 'value' => fn ($x) => $x['handle'] ?? ''], ['url', 'Link', 'link', 'value' => fn ($x) => $x['url'] ?? null],
                ['followers', 'Follower', 'number', 'value' => fn ($x) => $x['followers'] ?? null], ['avg_views', 'Lượt xem TB', 'number', 'value' => fn ($x) => $x['avg_views'] ?? null],
                ['engagement_rate', 'Tương tác', 'percent', 'value' => fn ($x) => $x['engagement_rate'] ?? null]]]],
            ['title' => 'Báo giá theo hình thức', 'tab' => 'Báo giá', 'table' => ['rows' => collect(KolDirectory::RATES)->map(fn ($l, $f) => ['format' => $l, 'min' => $r->{'rate_'.$f.'_min'}, 'max' => $r->{'rate_'.$f.'_max'}])->values(),
                'columns' => [['format', 'Hình thức'], ['min', 'Từ', 'money'], ['max', 'Đến', 'money']]]],
            ['title' => 'Lịch sử liên hệ', 'tab' => 'Lịch sử liên hệ', 'table' => ['rows' => $r->contacts()->with(['user', 'store'])->limit(200)->get(), 'limit' => 200,
                'columns' => [['contacted_at', 'Thời gian', 'datetime'], ['user.name', 'Người ghi'], ['store.name', 'Shop'], ['channel', 'Kênh', 'text', 'value' => fn ($x) => KolDirectoryContact::CHANNELS[$x->channel] ?? $x->channel],
                    ['outcome', 'Kết quả', 'text', 'value' => fn ($x) => KolDirectoryContact::OUTCOMES[$x->outcome] ?? $x->outcome], ['note', 'Ghi chú']]]],
        ]));
    }

    public function detail(Model $r): array { return array_values(array_filter([...self::sections($r), \App\Support\Kol\KolLinks::directory($r)])); }
}
