<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Marketing\{MarketingClient, MarketingApiSpec};
use Illuminate\Http\Request;

/**
 * "Marketing · toàn bộ API" — mọi API dịch vụ marketing đã mở (MarketingApiSpec) dùng được trong hệ thống bằng token tổ chức của bạn:
 * danh sách theo nhóm, form sinh từ đặc tả, kết quả bảng / JSON. Ghi cần bấm chạy; xoá / đăng / gửi / duyệt / huỷ phải tích xác nhận.
 */
class MarketingApiController extends Controller
{
    public function index(Request $request)
    {
        $ops = collect(MarketingApiSpec::operations());
        $areas = $ops->groupBy('area')->map(fn ($g) => ['label' => $g->first()['area_label'], 'count' => $g->count()])->sortByDesc('count');
        $area = $areas->has($request->query('area')) ? $request->query('area') : null;
        $q = trim((string) $request->query('q'));
        $list = $ops->when($area, fn ($c) => $c->where('area', $area))
            ->when($q !== '', fn ($c) => $c->filter(fn ($o) => str_contains(mb_strtolower($o['path'].' '.$o['summary']), mb_strtolower($q))))
            ->sortBy(fn ($o) => $o['path'].' '.array_search($o['method'], ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']))->values();

        return view('portal.marketing-api.index', ['areas' => $areas, 'area' => $area, 'q' => $q, 'ops' => $list, 'client' => MarketingClient::make(),
            'specAt' => MarketingApiSpec::updatedAt(), 'total' => $ops->count()]);
    }

    public function show(Request $request, string $op)
    {
        $o = MarketingApiSpec::find($op) ?? abort(404);
        $result = null;
        $error = null;
        if ($o['method'] === 'GET' && $request->boolean('run')) [$result, $error] = $this->call($o, $request);

        return view('portal.marketing-api.show', ['o' => $o, 'result' => $result, 'error' => $error, 'client' => MarketingClient::make()]);
    }

    public function run(Request $request, string $op)
    {
        $o = MarketingApiSpec::find($op) ?? abort(404);
        abort_if($o['method'] === 'GET', 405);
        if ($o['confirm'] && ! $request->boolean('confirm')) return back()->withInput()->withErrors(['confirm' => 'Thao tác này thay đổi dữ liệu thật trên dịch vụ marketing (xoá / đăng / gửi / duyệt / huỷ…) — tích ô xác nhận để chạy.']);
        [$result, $error] = $this->call($o, $request);
        \App\Support\Audit::log('Marketing API: '.$o['method'].' '.$o['path'], null, [], ['ok' => $error === null], 'custom', 'marketing', ['error' => $error], $request->user());

        return view('portal.marketing-api.show', ['o' => $o, 'result' => $result, 'error' => $error, 'client' => MarketingClient::make()]);
    }

    /** @return array{0: ?array, 1: ?string} */
    private function call(array $o, Request $request): array
    {
        $client = MarketingClient::make();
        if (! $client) return [null, 'Chưa kết nối dịch vụ marketing (Admin › Kết nối → Marketing (social)).'];
        $in = (array) $request->input('p', []);
        $path = $o['path'];
        $query = [];
        foreach ($o['params'] as $p) {
            $v = $in[$p['name']] ?? null;
            if ($v === null || $v === '') {
                if ($p['in'] === 'path') return [null, 'Thiếu tham số {'.$p['name'].'}.'];
                continue;
            }
            if ($p['in'] === 'path') $path = str_replace('{'.$p['name'].'}', rawurlencode((string) $v), $path);
            else $query[$p['name']] = self::cast($v, $p['schema']);
        }
        $body = [];
        $raw = trim((string) $request->input('raw_body'));
        if ($raw !== '') {
            $body = json_decode($raw, true);
            if (! is_array($body)) return [null, 'Body JSON không hợp lệ.'];
        } else {
            foreach ($o['body'] as $f) {
                $v = $request->input('b.'.$f['name']);
                if ($v === null || $v === '') continue;
                $cast = self::cast($v, $f['schema']);
                if ($cast === self::BAD) return [null, 'Ô "'.$f['name'].'" cần JSON hợp lệ.'];
                $body[$f['name']] = $cast;
            }
        }
        try {
            return [self::clean($client, $client->request($o['method'], $path, $query, $body)), null];
        } catch (\Throwable $e) {
            return [null, $e->getMessage()];
        }
    }

    /** Kết quả hiện ra màn hình: bỏ tên + địa chỉ nhà cung cấp */
    private static function clean(MarketingClient $c, mixed $v): mixed
    {
        if (is_array($v)) return array_map(fn ($x) => self::clean($c, $x), $v);
        if (! is_string($v)) return $v;

        return ($h = $c->hidden($v)) ? route('admin.mkt.open', $h) : MarketingClient::mask($v);
    }

    private const BAD = "\0bad";

    /** Ép giá trị ô form theo kiểu trong đặc tả */
    private static function cast(mixed $v, array $schema): mixed
    {
        return match ($schema['type'] ?? 'string') {
            'integer' => (int) $v,
            'number' => (float) $v,
            'boolean' => filter_var($v, FILTER_VALIDATE_BOOLEAN),
            'array', 'object' => is_array($v) ? $v : (is_array($j = json_decode((string) $v, true)) ? $j : (($schema['type'] ?? '') === 'array' && ! str_starts_with(trim((string) $v), '[') ? array_values(array_filter(array_map('trim', explode(',', (string) $v)), 'strlen')) : self::BAD)),
            default => (string) $v,
        };
    }
}
