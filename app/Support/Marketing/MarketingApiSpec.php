<?php

namespace App\Support\Marketing;

use Illuminate\Support\Facades\{Http, Process};
use RuntimeException;

/**
 * đặc tả OpenAPI của dịch vụ marketing → danh sách API dùng được trong hệ thống (màn "Marketing · toàn bộ API").
 * `opg:marketing-spec` tải `{base}/api/v3/openapi.yaml` (công khai), chuyển JSON bằng scripts/marketing-spec.mjs (js-yaml), lưu ở path().
 * Chỉ mở nhóm nghiệp vụ; nhóm đụng tiền / đăng nhập / sở hữu tài khoản không mở, vài nhóm chỉ xem —
 */
class MarketingApiSpec
{
    /** Nhóm mở (đọc + ghi): đoạn đầu của đường dẫn sau /api/v3/ => nhãn */
    public const AREAS = [
        'marketing' => 'Marketing', 'listening' => 'Social listening', 'actors' => 'Actor', 'actor-builds' => 'Bản build actor', 'runs' => 'Lượt chạy',
        'tasks' => 'Task', 'schedules' => 'Lịch chạy', 'webhooks' => 'Webhook', 'hooks' => 'REST hook', 'datasets' => 'Dataset', 'key-value-stores' => 'Kho khoá – giá trị',
        'request-queues' => 'Hàng đợi request', 'storages' => 'Lưu trữ', 'notifications' => 'Thông báo', 'newsletter' => 'Bản tin', 'data-sources' => 'Nguồn dữ liệu',
        'ai-connections' => 'Kết nối AI', 'integrations' => 'Tích hợp', 'actor-integrations' => 'Tích hợp actor', 'monitors' => 'Giám sát', 'scrape' => 'Scrape nhanh',
        'usage' => 'Mức dùng', 'proxy' => 'Proxy', 'support' => 'Hỗ trợ', 'trash' => 'Thùng rác',
    ];

    /** Nhóm chỉ xem (GET) */
    public const READ_ONLY = ['billing' => 'Gói & thanh toán (chỉ xem)', 'organizations' => 'Tổ chức (chỉ xem)', 'me' => 'Tài khoản đang dùng (chỉ xem)'];

    /** Thao tác ghi phải tích xác nhận: xoá, đăng, gửi, duyệt, huỷ… */
    public const CONFIRM = '/(publish|approve|send|resend|cancel|delete|erase|archive|reject|discard|commit|abort|disable|rotate|empty|purge|transfer|run|start|mark-sent)/';

    private static ?array $doc = null;

    public static function path(): string { return (string) config('opg.marketing_api.spec_path', storage_path('app/marketing/openapi.json')); }

    public static function exists(): bool { return is_file(self::path()); }

    public static function updatedAt(): ?int { return self::exists() ? filemtime(self::path()) : null; }

    /** Tải đặc tả mới nhất từ dịch vụ marketing và chuyển JSON; trả số đường dẫn */
    public static function refresh(string $base): int
    {
        $res = Http::timeout(60)->get(rtrim($base, '/').'/api/v3/openapi.yaml');
        if (! $res->successful()) throw new RuntimeException('Không tải được openapi.yaml ('.$res->status().')');
        @mkdir(dirname(self::path()), 0775, true);
        $tmp = tempnam(sys_get_temp_dir(), 'lfspec');
        file_put_contents($tmp, $res->body());
        $out = self::path().'.new';
        $p = Process::timeout(120)->run(['node', base_path('scripts/marketing-spec.mjs'), $tmp, $out]);
        @unlink($tmp);
        if (! $p->successful() || ! is_array($j = json_decode((string) @file_get_contents($out), true)) || empty($j['paths'])) {
            @unlink($out);
            throw new RuntimeException('Không đọc được đặc tả: '.trim($p->errorOutput() ?: $p->output()));
        }
        rename($out, self::path());
        self::$doc = null;

        return count($j['paths']);
    }

    public static function doc(): array
    {
        if (self::$doc !== null) return self::$doc;
        $j = self::exists() ? json_decode((string) file_get_contents(self::path()), true) : null;

        return self::$doc = is_array($j) ? $j : ['paths' => [], 'components' => []];
    }

    public static function flush(): void { self::$doc = null; }

    /** @return array{label: string, read_only: bool}|null nhóm của 1 đường dẫn tương đối, null = không mở */
    public static function area(string $relative): ?array
    {
        $head = strtok($relative, '/') ?: '';
        if (isset(self::AREAS[$head])) return ['key' => $head, 'label' => self::AREAS[$head], 'read_only' => false];
        if (isset(self::READ_ONLY[$head])) return ['key' => $head, 'label' => self::READ_ONLY[$head], 'read_only' => true];

        return null;
    }

    /** @return list<array{id: string, method: string, path: string, area: string, area_label: string, summary: string, confirm: bool}> */
    public static function operations(): array
    {
        $out = [];
        foreach (self::doc()['paths'] ?? [] as $path => $ops) {
            if (! str_starts_with($path, '/api/v3/')) continue;
            $rel = substr($path, 8);
            if (! ($a = self::area($rel))) continue;
            foreach ((array) $ops as $m => $op) {
                $m = strtolower((string) $m);
                if (! in_array($m, ['get', 'post', 'put', 'patch', 'delete'], true) || ! is_array($op)) continue;
                if ($a['read_only'] && $m !== 'get') continue;
                $out[] = ['id' => self::id($m, $rel), 'method' => strtoupper($m), 'path' => $rel, 'area' => $a['key'], 'area_label' => $a['label'],
                    'summary' => MarketingClient::mask((string) ($op['summary'] ?? '')), 'confirm' => $m !== 'get' && ($m === 'delete' || preg_match(self::CONFIRM, $rel) === 1)];
            }
        }

        return $out;
    }

    public static function id(string $method, string $rel): string { return rtrim(strtr(base64_encode(strtoupper($method).' '.$rel), '+/', '-_'), '='); }

    /** Một API theo id (đã lọc nhóm), kèm tham số + ô body; null khi không có / không mở */
    public static function find(string $id): ?array
    {
        $raw = base64_decode(strtr($id, '-_', '+/'), true);
        if (! $raw || ! str_contains($raw, ' ')) return null;
        [$m, $rel] = explode(' ', $raw, 2);
        $op = self::doc()['paths']['/api/v3/'.$rel][strtolower($m)] ?? null;
        $base = collect(self::operations())->firstWhere('id', $id);
        if (! $op || ! $base) return null;
        $params = collect(array_merge((array) (self::doc()['paths']['/api/v3/'.$rel]['parameters'] ?? []), (array) ($op['parameters'] ?? [])))
            ->map(fn ($p) => self::resolve($p))->filter(fn ($p) => in_array($p['in'] ?? '', ['path', 'query'], true))
            ->map(fn ($p) => ['name' => $p['name'], 'in' => $p['in'], 'required' => (bool) ($p['required'] ?? $p['in'] === 'path'), 'description' => MarketingClient::mask((string) ($p['description'] ?? '')),
                'schema' => self::flatten(self::resolve($p['schema'] ?? []))])->values()->all();
        // tham số path chưa khai báo vẫn phải có ô
        preg_match_all('/\{([a-zA-Z_]+)\}/', $rel, $mm);
        foreach ($mm[1] as $name) if (! collect($params)->contains(fn ($p) => $p['in'] === 'path' && $p['name'] === $name)) $params[] = ['name' => $name, 'in' => 'path', 'required' => true, 'description' => '', 'schema' => ['type' => 'string']];
        $schema = self::flatten(self::resolve($op['requestBody']['content']['application/json']['schema'] ?? []));
        $required = (array) ($schema['required'] ?? []);
        $body = collect((array) ($schema['properties'] ?? []))->map(fn ($s, $name) => ['name' => $name, 'required' => in_array($name, $required, true),
            'description' => MarketingClient::mask((string) (self::resolve($s)['description'] ?? '')), 'schema' => self::flatten(self::resolve($s))])->values()->all();

        return $base + ['params' => $params, 'body' => $body, 'has_body' => isset($op['requestBody']), 'multipart' => isset($op['requestBody']['content']['multipart/form-data'])];
    }

    /** Thay $ref (#/components/...) bằng nội dung; tối đa 8 tầng */
    public static function resolve(mixed $node, int $depth = 0): array
    {
        if (! is_array($node)) return [];
        for ($i = 0; isset($node['$ref']) && $i < 8; $i++) {
            $ref = $node['$ref'];
            if (! str_starts_with($ref, '#/')) return [];
            $node = data_get(self::doc(), str_replace('/', '.', substr($ref, 2)), []) + array_diff_key($node, ['$ref' => 1]);
        }

        return is_array($node) ? $node : [];
    }

    /** Gộp allOf / chọn nhánh đầu của oneOf | anyOf (bỏ nhánh null) cho form; kiểu ["string","null"] → string */
    public static function flatten(array $s): array
    {
        foreach (['allOf'] as $k) if (isset($s[$k])) {
            foreach ((array) $s[$k] as $part) {
                $part = self::flatten(self::resolve($part));
                $s['properties'] = array_merge((array) ($s['properties'] ?? []), (array) ($part['properties'] ?? []));
                $s['required'] = array_merge((array) ($s['required'] ?? []), (array) ($part['required'] ?? []));
                $s += $part;
            }
            unset($s[$k]);
        }
        foreach (['oneOf', 'anyOf'] as $k) if (isset($s[$k])) {
            $pick = collect((array) $s[$k])->map(fn ($x) => self::resolve($x))->first(fn ($x) => ($x['type'] ?? null) !== 'null');
            $s = array_diff_key($s, [$k => 1]) + self::flatten($pick ?? []);
        }
        if (is_array($s['type'] ?? null)) $s['type'] = collect($s['type'])->first(fn ($t) => $t !== 'null') ?? 'string';

        return $s;
    }
}
