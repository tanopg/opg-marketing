<?php

namespace App\Support;

use App\Models\{KolDirectory, User};
use Illuminate\Support\Facades\DB;

/**
 * Nhập Danh Bạ KOL từ CSV / XLSX: 1 dòng = 1 KOL + 1 kênh; ghi đè (upsert) theo nền tảng + kênh. Dòng không có ngày đồng ý /
 * hình thức đồng ý bị loại (P32: chỉ dữ liệu KOL đã đồng ý, không nhận dữ liệu cào từ web khác).
 */
class KolImport
{
    /** khoá => [tên cột (thường) chấp nhận] — tên đầu tiên là tên trong file mẫu */
    public const COLUMNS = [
        'name' => ['tên kol', 'tên', 'name'], 'platform' => ['nền tảng', 'platform'], 'handle' => ['kênh', 'tên kênh', 'handle'], 'url' => ['link kênh', 'url'],
        'followers' => ['follower', 'followers'], 'avg_views' => ['lượt xem tb', 'avg views'], 'engagement_rate' => ['tương tác (%)', 'engagement rate'],
        'niches' => ['ngách', 'niches'], 'city' => ['tỉnh / thành', 'tỉnh thành', 'city'], 'gender' => ['giới tính', 'gender'],
        'rate_video_min' => ['giá video từ'], 'rate_video_max' => ['giá video đến'], 'rate_live_min' => ['giá live / giờ từ'], 'rate_live_max' => ['giá live / giờ đến'],
        'rate_post_min' => ['giá bài đăng từ'], 'rate_post_max' => ['giá bài đăng đến'], 'rate_story_min' => ['giá story từ'], 'rate_story_max' => ['giá story đến'],
        'phone' => ['sđt', 'số điện thoại', 'phone'], 'email' => ['email'], 'zalo' => ['zalo'],
        'consent_at' => ['ngày đồng ý', 'consent date'], 'consent_by' => ['hình thức đồng ý', 'consent by'], 'consent_text' => ['nội dung đồng ý', 'consent text'],
        'bio' => ['giới thiệu', 'bio'], 'audience_notes' => ['khán giả', 'audience'], 'tags' => ['thẻ', 'tags'], 'notes' => ['ghi chú', 'notes'],
    ];
    public const REQUIRED = ['name', 'platform', 'handle', 'consent_at', 'consent_by'];
    public const SAMPLE = ['Nguyễn Demo A', 'TikTok', '@demo.kol.a', 'https://www.tiktok.com/@demo.kol.a', '120k', '35000', '4.5', 'Làm đẹp, Mẹ & bé', 'TP. Hồ Chí Minh', 'Nữ',
        '1500000', '3000000', '2000000', '4000000', '', '', '', '', '0900000000', 'demo.kol.a@example.com', '0900000000',
        '01/12/2026', 'Gọi điện, KOL đồng ý miệng + xác nhận qua Zalo', '', 'Review mỹ phẩm, skincare', 'Nữ 18–30, TP lớn', 'tiềm năng', ''];

    /** Đọc file → ['rows' => [[line, data, error]], 'valid' => n, 'errors' => n]; lỗi cấu trúc file → InvalidArgumentException */
    public static function parse(string $path, string $fileName): array
    {
        $rows = Xlsx::read($path, pathinfo($fileName, PATHINFO_EXTENSION));
        if (count($rows) < 2) throw new \InvalidArgumentException('File không có dữ liệu (dòng 1 là tiêu đề).');
        $head = Xlsx::header(array_shift($rows));
        $map = [];
        foreach (self::COLUMNS as $key => $names) foreach ($names as $n) if (isset($head[$n])) { $map[$key] = $head[$n]; break; }
        $missing = array_diff(self::REQUIRED, array_keys($map));
        if ($missing) throw new \InvalidArgumentException('Thiếu cột: '.implode(', ', array_map(fn ($k) => self::title(self::COLUMNS[$k][0]), $missing)).'. Tải file mẫu để xem đúng tên cột.');
        if (count($rows) > 5000) throw new \InvalidArgumentException('Tối đa 5.000 dòng / lần nhập.');
        $out = [];
        $seen = [];
        $bad = 0;
        foreach ($rows as $i => $r) {
            $d = array_map(fn ($idx) => trim((string) ($r[$idx] ?? '')), $map);
            if (implode('', $d) === '') continue;
            $err = self::validate($d, $seen, $i + 2);
            $bad += $err ? 1 : 0;
            $out[] = ['line' => $i + 2, 'data' => $d, 'error' => $err];
        }

        return ['rows' => $out, 'valid' => count($out) - $bad, 'errors' => $bad];
    }

    public static function title(string $s): string { return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1); }

    private static function platform(string $v): ?string
    {
        $v = mb_strtolower(trim($v));
        foreach (KolDirectory::PLATFORMS as $k => $l) if ($v === $k || $v === mb_strtolower($l)) return $k;

        return match ($v) { 'fb' => 'facebook', 'yt' => 'youtube', 'ig' => 'instagram', 'tt', 'tiktok shop' => 'tiktok', 'other' => 'other', default => null };
    }

    private static function money(string $v): ?int
    {
        return $v === '' ? null : KolDirectory::number($v);
    }

    /** Kiểm 1 dòng, chuẩn hoá $d tại chỗ (nền tảng, số, ngày); trả lỗi hoặc null */
    private static function validate(array &$d, array &$seen, int $line): ?string
    {
        foreach (self::REQUIRED as $k) if (($d[$k] ?? '') === '') {
            return in_array($k, ['consent_at', 'consent_by'], true) ? 'Thiếu '.self::COLUMNS[$k][0].' — chỉ nhập KOL đã đồng ý cho lưu thông tin.' : 'Thiếu '.self::COLUMNS[$k][0].'.';
        }
        $p = self::platform($d['platform']) ?? null;
        if (! $p) return 'Nền tảng "'.$d['platform'].'" không hợp lệ (TikTok / Facebook / YouTube / Instagram / Shopee / Khác).';
        $d['platform'] = $p;
        $at = Xlsx::toDate($d['consent_at']);
        if (! $at) return 'Ngày đồng ý "'.$d['consent_at'].'" không đúng dạng dd/mm/yyyy.';
        if ($at->isFuture()) return 'Ngày đồng ý ở tương lai.';
        $d['consent_at'] = $at->toDateTimeString();
        if (($d['email'] ?? '') !== '' && ! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) return 'Email "'.$d['email'].'" không hợp lệ.';
        if (($d['url'] ?? '') !== '' && ! preg_match('#^https?://#i', $d['url'])) return 'Link kênh phải bắt đầu bằng http(s)://.';
        if (($d['gender'] ?? '') !== '') {
            $g = mb_strtolower($d['gender']);
            $d['gender'] = match (true) { in_array($g, ['nữ', 'nu', 'female', 'f'], true) => 'female', in_array($g, ['nam', 'male', 'm'], true) => 'male', default => 'other' };
        }
        foreach (array_keys(KolDirectory::RATES) as $f) {
            foreach (['min', 'max'] as $e) $d['rate_'.$f.'_'.$e] = self::money($d['rate_'.$f.'_'.$e] ?? '');
            if ($d['rate_'.$f.'_min'] !== null && $d['rate_'.$f.'_max'] !== null && $d['rate_'.$f.'_min'] > $d['rate_'.$f.'_max']) return 'Giá '.KolDirectory::RATES[$f].': "từ" lớn hơn "đến".';
        }
        $key = KolDirectory::handleKey($p, $d['handle']);
        if (isset($seen[$key])) return 'Trùng kênh với dòng '.$seen[$key].' trong file.';
        $seen[$key] = $line;

        return null;
    }

    /** Ghi các dòng hợp lệ: kênh đã có (nền tảng + kênh) → cập nhật, chưa có → thêm; trả [thêm, cập nhật, bỏ qua] */
    public static function write(array $rows, User $by, string $fileName): array
    {
        $st = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        DB::transaction(function () use ($rows, $by, $fileName, &$st) {
            foreach ($rows as $r) {
                if ($r['error']) { $st['skipped']++; continue; }
                $d = $r['data'];
                $channel = array_filter(['platform' => $d['platform'], 'handle' => $d['handle'], 'url' => $d['url'] ?? null, 'followers' => ($d['followers'] ?? '') !== '' ? KolDirectory::number($d['followers']) : null,
                    'avg_views' => ($d['avg_views'] ?? '') !== '' ? KolDirectory::number($d['avg_views']) : null,
                    'engagement_rate' => ($d['engagement_rate'] ?? '') !== '' ? (float) str_replace(',', '.', $d['engagement_rate']) : null], fn ($v) => $v !== null && $v !== '');
                $k = KolDirectory::findByChannels([$channel]);
                $attrs = array_filter(['name' => mb_substr($d['name'], 0, 120), 'city' => $d['city'] ?? null, 'gender' => $d['gender'] ?? null, 'bio' => $d['bio'] ?? null,
                    'audience_notes' => $d['audience_notes'] ?? null, 'phone' => KolDirectoryService::phone($d['phone'] ?? null) ?? (($d['phone'] ?? '') ?: null), 'email' => $d['email'] ?? null, 'zalo' => $d['zalo'] ?? null,
                    'tags' => $d['tags'] ?? null, 'notes' => $d['notes'] ?? null,
                    'niches' => ($d['niches'] ?? '') !== '' ? array_values(array_filter(array_map('trim', preg_split('/[,;]/', $d['niches'])))) : null,
                ] + collect(array_keys(KolDirectory::RATES))->flatMap(fn ($f) => ['rate_'.$f.'_min' => $d['rate_'.$f.'_min'], 'rate_'.$f.'_max' => $d['rate_'.$f.'_max']])->all(),
                    fn ($v) => $v !== null && $v !== '');
                $consent = ['consent_at' => $d['consent_at'], 'consent_by' => mb_substr($d['consent_by'], 0, 190),
                    'consent_text' => ($d['consent_text'] ?? '') ?: 'KOL đồng ý cho lưu thông tin kênh / liên hệ để giới thiệu tới nhà bán hàng (ghi nhận: '.$d['consent_by'].').'];
                if ($k) {
                    $k->fill($attrs + $consent + ['channels' => KolDirectory::mergeChannels($k->channels ?? [], [$channel])])->save();
                    $st['updated']++;
                } else {
                    KolDirectory::create($attrs + $consent + ['channels' => [$channel], 'source' => 'import', 'source_ref' => mb_substr($fileName, 0, 190), 'owner_id' => $by->id]);
                    $st['created']++;
                }
            }
        });

        return $st;
    }
}
