<?php

namespace App\Support\Marketing;

use App\Models\Connector;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * gọi API `/api/v3` của dịch vụ marketing (địa chỉ ở MARKETING_API_URL) bằng token của tổ chức của bạn
 * — Token lưu mã hoá ở kết nối loại `marketing` (không gắn shop = dùng chung cả công ty mẹ).
 * Lỗi dịch vụ marketing dạng {error: {code, message, details}}; thiếu gói → 402 plan_upgrade_required (báo gói cần nâng).
 */
class MarketingClient
{
    /** Mã ngoại lệ: token bị giới hạn theo project listening (không gọi được API marketing) */
    public const SCOPE_ERROR = 4031;

    public function hasMarketingToken(): bool { return (bool) $this->c->cred('marketing_token'); }

    public function __construct(private readonly Connector $c) {}

    /** Kết nối dịch vụ marketing đang dùng (bản ghi đầu tiên không tạm dừng), null khi chưa có */
    public static function connector(): ?Connector
    {
        return Connector::where('provider', 'marketing')->where('status', '!=', 'paused')->orderBy('id')->first();
    }

    public static function make(): ?self
    {
        $c = self::connector();

        return $c && $c->cred('token') && ($c->cred('base_url') ?: config('opg.marketing_api.url')) ? new self($c) : null;
    }

    public function base(): string
    {
        $u = rtrim((string) ($this->c->cred('base_url') ?: config('opg.marketing_api.url')), '/');

        return $u !== '' ? $u : throw new RuntimeException('Chưa khai địa chỉ dịch vụ marketing (MARKETING_API_URL trong .env, hoặc ô Địa chỉ dịch vụ của kết nối).');
    }

    /** Link mở dashboard dịch vụ marketing (đăng nhập bằng tài khoản của người dùng, đứng ở tổ chức của bạn) */
    public function dashboard(string $path = ''): string { return $this->base().'/'.ltrim($path, '/'); }

    public function get(string $path, array $query = []): array { return $this->send('get', $path, $query); }

    public function post(string $path, array $body = []): array { return $this->send('post', $path, $body); }

    public function patch(string $path, array $body = []): array { return $this->send('patch', $path, $body); }

    public function put(string $path, array $body = []): array { return $this->send('put', $path, $body); }

    public function delete(string $path, array $body = []): array { return $this->send('delete', $path, $body); }

    /** tải 1 file lên thư viện media marketing (multipart `file`) → bản ghi media (id, url, kind…) */
    public function upload(string $path, string $contents, string $filename): array
    {
        $res = $this->http($path)->timeout(120)->attach('file', $contents, $filename)->post($this->base().'/api/v3/'.ltrim($path, '/'));

        return $this->answer($res);
    }

    /** Mã lỗi của lần gọi hỏng gần nhất (vd session_required, plan_upgrade_required, stale) — để màn hình chọn cách báo */
    public ?string $lastError = null;

    /** gọi 1 API bất kỳ (màn "Marketing · toàn bộ API"): query luôn ở URL, body JSON với POST / PUT / PATCH / DELETE */
    public function request(string $method, string $path, array $query = [], array $body = []): array
    {
        $m = strtolower($method);
        if ($m === 'get') return $this->send('get', ltrim($path, '/'), $query); // GET: query là dữ liệu (Guzzle ghi đè query viết trong URL)

        return $this->send($m, ltrim($path, '/').($query ? '?'.http_build_query($query) : ''), $body);
    }

    private function http(?string $path = null)
    {
        // API marketing/* dùng token marketing nếu có (token listening bị giới hạn theo project)
        $token = str_starts_with(ltrim((string) $path, '/'), 'marketing') && $this->c->cred('marketing_token') ? $this->c->cred('marketing_token') : $this->c->cred('token');

        return Http::withToken((string) $token)->acceptJson()->timeout(30)->connectTimeout(8)
            ->withHeaders(['Accept-Language' => 'vi', 'User-Agent' => 'Marketing-KOL']);
    }

    private function send(string $method, string $path, array $data): array
    {
        $res = $this->http($path)
            // 429 (dịch vụ marketing ~20 lượt collect / phút): chờ theo Retry-After (≤ 60 s), thử lại tối đa 3 lần (Content Hub)
            ->retry(3, fn (int $attempt, \Throwable $e) => $e instanceof \Illuminate\Http\Client\RequestException ? min(60, max(1, (int) $e->response->header('Retry-After'))) * 1000 : 1000,
                fn (\Throwable $e) => $e instanceof \Illuminate\Http\Client\RequestException && $e->response->status() === 429, throw: false)
            ->{$method}($this->base().'/api/v3/'.ltrim($path, '/'), $data);

        return $this->answer($res);
    }

    /**
     * gọi nhiều GET song song (Http::pool) thay vì lần lượt.
     * $reqs: khoá => [path, query]; trả khoá => [data|null, lỗi|null] (lỗi đã dịch như get()).
     */
    public function getMany(array $reqs): array
    {
        if (! $reqs) return [];
        $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($reqs) {
            foreach ($reqs as $k => [$path, $query]) {
                $token = str_starts_with(ltrim((string) $path, '/'), 'marketing') && $this->c->cred('marketing_token') ? $this->c->cred('marketing_token') : $this->c->cred('token');
                $pool->as((string) $k)->withToken((string) $token)->acceptJson()->timeout(30)->connectTimeout(8)
                    ->withHeaders(['Accept-Language' => 'vi', 'User-Agent' => 'Marketing-KOL'])->get($this->base().'/api/v3/'.ltrim($path, '/'), $query ?: []);
            }
        });
        $out = [];
        foreach ($reqs as $k => $_) {
            $res = $responses[(string) $k] ?? null;
            try {
                if (! $res instanceof \Illuminate\Http\Client\Response) throw new RuntimeException('Dịch vụ marketing không phản hồi — thử lại.');
                $out[$k] = [$this->answer($res), null];
            } catch (\Throwable $e) {
                $out[$k] = [null, $e->getMessage()];
            }
        }

        return $out;
    }

    /** quyền token mà dịch vụ báo thiếu (403 insufficient_permissions → `permission`), null khi không rõ */
    public ?string $lastPermission = null;

    /** mã từ chối nghĩa là "chưa làm được qua token" (dịch vụ chưa mở / token toàn quyền / token thiếu quyền / qua MCP / vai trò thành viên / gói / origin quay về) */
    public const NOT_GRANTED = ['session_required', 'insufficient_permissions', 'via_mcp', 'permission_denied', 'plan_upgrade_required', 'return_url_not_allowed'];

    public function notGranted(): bool { return in_array($this->lastError, self::NOT_GRANTED, true); }

    private function answer(\Illuminate\Http\Client\Response $res): array
    {
        $this->lastError = $this->lastPermission = null;
        if ($res->successful()) return $res->status() === 204 ? ['status' => 204] : (array) ($res->json() ?? ['body' => mb_substr($res->body(), 0, 2000)]);
        $json = (array) ($res->json() ?? []);
        // 3 dạng lỗi: {error: {code, message, details}} · {message, error: "session_required"} · {code, message, permission} (insufficient_permissions)
        $err = is_array($json['error'] ?? null) ? $json['error'] : [];
        if (! $err && is_string($json['error'] ?? null)) $err = ['code' => $json['error'], 'message' => $json['message'] ?? null];
        if (! $err && is_string($json['code'] ?? null)) $err = ['code' => $json['code'], 'message' => $json['message'] ?? null];
        $code = (string) ($err['code'] ?? 'http_'.$res->status());
        $this->lastError = $code;
        $perm = $err['details']['permission'] ?? $err['permission'] ?? $json['permission'] ?? null;
        if (! $perm && preg_match('/\b((?:marketing|social_accounts)\.[a-z_]+)\b/', (string) ($err['message'] ?? ''), $m)) $perm = $m[1];
        $this->lastPermission = is_string($perm) && $perm !== '' ? $perm : null;
        $msg = match ($code) {
            'plan_upgrade_required' => 'Gói dịch vụ marketing chưa có quyền này — cần gói '.($err['details']['required_plan_name'] ?? 'cao hơn').' (đang: '.($err['details']['current_plan'] ?? '?').').',
            'unauthenticated' => 'Token dịch vụ marketing không hợp lệ hoặc đã hết hạn — nhờ kỹ thuật tạo token mới rồi dán vào kết nối Marketing (social).',
            'token_account_mismatch', 'personal_tokens_blocked' => 'Token là token cá nhân — cần token tạo khi đang đứng ở tổ chức của bạn (Settings → API).',
            'insufficient_permissions' => 'Token của kết nối chưa được cấp quyền '.($this->lastPermission ?? 'này').' trên dịch vụ marketing.',
            'project_not_in_token_scope' => 'Token hiện chỉ có quyền social listening (giới hạn theo project) nên không dùng được cho Marketing — thêm "Token marketing" ở Kết nối › Marketing (social).',
            'session_required', 'via_mcp' => 'Dịch vụ marketing chưa cho làm thao tác này qua token API (dịch vụ chưa cập nhật, hoặc token đang để toàn quyền).',
            'permission_denied' => 'Thành viên sở hữu token trên dịch vụ marketing không có quyền này (vai trò) — nhờ chủ tổ chức trên dịch vụ cấp vai trò phù hợp.',
            'return_url_not_allowed' => 'Token chưa khai báo địa chỉ quay về của hệ thống này — trên dịch vụ, sửa token, thêm '.self::origin().' vào "Return origins".',
            'not_refreshable' => 'Kênh này không làm mới được (nền tảng không cho gia hạn) — nối lại kênh.',
            'account_busy' => 'Kênh đang đăng bài — chờ vài phút rồi thử gỡ lại.',
            'stale' => 'Bài vừa được người khác sửa — tải lại rồi thử lại.',
            'inbox_disabled' => 'Hộp thư chưa được bật cho tổ chức trên dịch vụ marketing.',
            default => $err['message'] ?? 'Dịch vụ marketing trả lỗi '.$res->status(),
        };
        if (! empty($err['fields']) && is_array($err['fields'])) { // lỗi validate: ghi từng ô
            $msg .= ' — '.collect($err['fields'])->map(fn ($v, $k) => $k.': '.(is_array($v) ? implode(', ', $v) : $v))->implode('; ');
        }
        $msg = self::brandless($msg);
        throw new RuntimeException($msg, $code === 'project_not_in_token_scope' ? self::SCOPE_ERROR : 0);
    }

    /** Origin của hệ thống (khai vào "Return origins" của token để nối kênh qua token) */
    public static function origin(): string
    {
        $u = parse_url((string) config('app.url'));

        return ($u['scheme'] ?? 'https').'://'.($u['host'] ?? 'localhost').(isset($u['port']) ? ':'.$u['port'] : '');
    }

    /** Tên miền gốc của dịch vụ (https://app.example.com → example.com, https://app.example.com.vn → example.com.vn); IP / localhost giữ nguyên */
    private static function root(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $p = explode('.', $host);
        if (count($p) < 3 || is_numeric(end($p))) return $host;

        return implode('.', array_slice($p, in_array($p[count($p) - 2], ['com', 'net', 'org', 'co', 'gov', 'edu'], true) ? -3 : -2));
    }

    /** Tên nhà cung cấp, suy từ MARKETING_API_URL (vd https://app.example.com → example) */
    public static function vendor(): string
    {
        $root = self::root((string) config('opg.marketing_api.url'));

        return str_contains($root, '.') && ! is_numeric($root[0]) ? strtok($root, '.') : '';
    }

    /** Link / ảnh nằm trên dịch vụ → tham số cho route `mkt.open` (không để địa chỉ dịch vụ trong mã nguồn trang); link nơi khác → null */
    public function hidden(string $url): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $own = strtolower((string) parse_url($this->base(), PHP_URL_HOST));
        if ($host === '' || ! preg_match('#^https?://[^/]+/?(.*)$#is', $url, $m)) return null;
        if ($host === $own) return ['p' => $m[1]];
        $root = self::root($this->base());

        return str_ends_with($host, '.'.$root) ? ['h' => substr($host, 0, -strlen($root) - 1), 'p' => $m[1]] : null;
    }

    /** Ngược lại của hidden(): luôn trỏ về đúng tên miền dịch vụ, không chuyển đi nơi khác được */
    public function target(string $path, string $sub = ''): string
    {
        $path = ltrim($path, '/');
        if ($sub === '') return $this->base().'/'.$path;
        abort_unless(preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/', $sub) === 1, 404);

        return 'https://'.$sub.'.'.self::root($this->base()).'/'.$path;
    }

    /** Dữ liệu trả ra màn hình: link ảnh / trang của dịch vụ qua $link, tên người vận hành + lỗi bỏ tên nhà cung cấp. Nội dung bài và link theo dõi giữ nguyên */
    public function scrub(mixed $v, callable $link, string $key = '', string $parent = ''): mixed
    {
        if (is_array($v)) {
            foreach ($v as $k => $x) $v[$k] = $this->scrub($x, $link, is_int($k) ? $key : (string) $k, is_int($k) ? $parent : $key);

            return $v;
        }
        if (! is_string($v) || $v === '') return $v;
        if (in_array($key, ['url', 'avatar_url', 'thumbnail_url', 'preview_url'], true)) return ($h = $this->hidden($v)) ? $link($h) : $v;
        $person = $key === 'name' && (str_ends_with($parent, '_by') || in_array($parent, ['creator', 'assignee', 'author', 'members'], true));

        return $person || in_array($key, ['author_name', 'error_message'], true) || ($key === 'body' && $parent === 'messages') ? self::brandless($v) : $v;
    }

    /** Bỏ hẳn tên + tên miền nhà cung cấp trong chữ mô tả (đặc tả API), giữ kiểu chữ hoa / thường */
    public static function mask(string $text): string
    {
        $v = self::vendor();
        if ($v === '' || stripos($text, $v) === false) return $text;
        $text = (string) preg_replace('~(https?://)?([a-z0-9-]+\.)*'.preg_quote(self::root((string) config('opg.marketing_api.url')), '~').'~i', 'marketing.example', $text);

        return (string) preg_replace_callback('/'.preg_quote($v, '/').'/i', fn ($m) => $m[0] === mb_strtoupper($m[0]) ? 'MARKETING' : (ctype_upper($m[0][0]) ? 'Marketing' : 'marketing'), $text);
    }

    /** không hiện tên nhà cung cấp ra giao diện — thay trong chữ hiển thị (lỗi, tên người của tài khoản vận hành) */
    public static function brandless(?string $text): string
    {
        $v = self::vendor();

        return $v === '' ? (string) $text : (string) preg_replace('/\b'.preg_quote($v, '/').'\b/iu', 'Marketing', (string) $text);
    }
}
