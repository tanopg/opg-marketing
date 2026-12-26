<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Danh Bạ KOL: KOL / KOC, chỉ từ nguồn có đồng ý (nhập tay, file có ngày đồng ý).
 * Mỗi dòng bắt buộc consent_at + consent_text + consent_by.
 */
class KolDirectory extends Model
{
    use Concerns\Audited;

    protected $table = 'kol_directory';

    public const PLATFORMS = ['tiktok' => 'TikTok', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'shopee' => 'Shopee', 'other' => 'Khác'];
    public const STATUSES = ['new' => 'Mới', 'contacted' => 'Đã liên hệ', 'interested' => 'Quan tâm', 'onboarded' => 'Đã hợp tác', 'declined' => 'Từ chối', 'do_not_contact' => 'Không liên hệ nữa'];
    public const STATUS_COLORS = ['new' => 'blue', 'contacted' => 'orange', 'interested' => 'green', 'onboarded' => 'green', 'declined' => 'gray', 'do_not_contact' => 'red'];
    public const SOURCES = ['self_signup' => 'KOL tự đăng ký', 'manual' => 'Nhập tay', 'import' => 'Nhập từ file', 'existing_creator' => 'Creator sẵn có'];
    public const GENDERS = ['female' => 'Nữ', 'male' => 'Nam', 'other' => 'Khác'];
    public const RATES = ['video' => 'Video', 'live' => 'Livestream / giờ', 'post' => 'Bài đăng', 'story' => 'Story'];
    public const NICHES = ['Làm đẹp', 'Thời trang', 'Mẹ & bé', 'Ẩm thực', 'Gia dụng', 'Sức khoẻ', 'Công nghệ', 'Du lịch', 'Thể thao', 'Giải trí', 'Giáo dục', 'Nông sản / đặc sản'];
    /** Nội dung đồng ý lưu kèm mỗi lần KOL tự đăng ký (bản đúng lúc gửi được lưu vào consent_text) */
    public const CONSENT_TEXT = 'Tôi đồng ý để công ty lưu và xử lý thông tin tôi cung cấp (tên, kênh, số liệu kênh, bảng giá, thông tin liên hệ) '
        .'nhằm liên hệ mời hợp tác quảng bá sản phẩm. Tôi có thể yêu cầu sửa, xoá hoặc ngừng liên hệ bất cứ lúc nào (Nghị định 13/2023/NĐ-CP).';

    protected $guarded = ['id'];
    protected $casts = ['niches' => 'array', 'channels' => 'array', 'consent_at' => 'datetime', 'last_contacted_at' => 'datetime', 'is_demo' => 'bool', 'followers_total' => 'int'];

    protected static function booted(): void
    {
        static::saving(function (self $k) {
            $ch = collect($k->channels ?? [])->filter(fn ($c) => trim((string) ($c['handle'] ?? '')) !== '');
            $k->platforms = $ch->isEmpty() ? null : ','.$ch->pluck('platform')->filter()->unique()->join(',').',';
            $k->handles = $ch->isEmpty() ? null : mb_substr(','.$ch->map(fn ($c) => self::handleKey($c['platform'] ?? 'other', $c['handle']))->unique()->join(',').',', 0, 1000);
            $k->followers_total = (int) $ch->sum(fn ($c) => (int) ($c['followers'] ?? 0));
            $niches = collect($k->niches ?? [])->map(fn ($x) => trim((string) $x))->filter()->unique()->values();
            $k->niches_text = $niches->isEmpty() ? null : mb_substr(','.mb_strtolower($niches->join(',')).',', 0, 500);
            $prices = collect(array_keys(self::RATES))->flatMap(fn ($f) => [$k->{'rate_'.$f.'_min'}, $k->{'rate_'.$f.'_max'}])->filter(fn ($v) => $v !== null && $v !== '');
            $k->price_min = $prices->isEmpty() ? null : (int) $prices->min();
            $k->price_max = $prices->isEmpty() ? null : (int) $prices->max();
        });
    }

    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function contacts() { return $this->hasMany(KolDirectoryContact::class)->orderByDesc('contacted_at')->orderByDesc('id'); }

    /** "12k", "1,2m", "35.000" → số nguyên */
    public static function number(mixed $v): int
    {
        $v = mb_strtolower(trim((string) $v));
        $mul = preg_match('/(tr|m)$/', $v) ? 1_000_000 : (str_ends_with($v, 'k') ? 1000 : 1);
        $v = trim(preg_replace('/(tr|m|k)$/', '', $v));
        if ($mul === 1) return (int) preg_replace('/\D/', '', $v);

        return (int) round((float) str_replace(',', '.', $v) * $mul);
    }

    /** "tiktok:@abc" — chuẩn hoá handle (bỏ @, link → phần cuối, chữ thường) để chống trùng */
    public static function handleKey(string $platform, string $handle): string
    {
        $h = mb_strtolower(trim($handle));
        if (preg_match('#^https?://#', $h)) $h = trim((string) parse_url($h, PHP_URL_PATH), '/') ?: $h;
        $h = ltrim(preg_replace('#[/?\#].*$#', '', ltrim($h, '@')), '@');

        return (isset(self::PLATFORMS[$platform]) ? $platform : 'other').':'.str_replace([',', ' '], '', $h);
    }

    /** Dòng đã có kênh trùng (platform + handle) với một trong các kênh */
    public static function findByChannels(array $channels): ?self
    {
        foreach ($channels as $c) {
            if (trim((string) ($c['handle'] ?? '')) === '') continue;
            if ($hit = self::where('handles', 'like', '%,'.self::handleKey($c['platform'] ?? 'other', $c['handle']).',%')->first()) return $hit;
        }

        return null;
    }

    /** Gộp kênh mới vào kênh cũ theo platform + handle (số liệu mới thắng) */
    public static function mergeChannels(array $old, array $new): array
    {
        $out = [];
        foreach ([...$old, ...$new] as $c) {
            if (trim((string) ($c['handle'] ?? '')) === '') continue;
            $key = self::handleKey($c['platform'] ?? 'other', $c['handle']);
            $out[$key] = array_merge($out[$key] ?? [], array_filter($c, fn ($v) => $v !== null && $v !== ''));
        }

        return array_values($out);
    }

    public function nicheList(): string { return implode(', ', $this->niches ?? []); }

    public function platformList(): string
    {
        return collect($this->channels ?? [])->pluck('platform')->unique()->map(fn ($p) => self::PLATFORMS[$p] ?? $p)->join(' · ');
    }

    public function rate(string $f): ?string
    {
        [$a, $b] = [$this->{'rate_'.$f.'_min'}, $this->{'rate_'.$f.'_max'}];
        if ($a === null && $b === null) return null;
        $m = fn ($v) => number_format((int) $v, 0, ',', '.');

        return $a !== null && $b !== null && (int) $a !== (int) $b ? $m($a).' – '.$m($b).' đ' : $m($a ?? $b).' đ';
    }
}
