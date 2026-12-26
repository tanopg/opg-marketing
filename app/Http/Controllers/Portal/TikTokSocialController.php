<?php

namespace App\Http\Controllers\Portal;

use App\Connectors\Drivers\TikTokSocialDriver;
use App\Http\Controllers\Controller;
use App\Models\Connector;
use App\Support\Social\TikTokAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Thêm / bỏ kênh của kết nối "Kênh TikTok (Accounts API)" — chỉ admin sàn.
 * Thêm kênh: chuyển sang link uỷ quyền của app (kèm state) → TikTok gọi lại /admin/connectors/tiktok-social/callback/ với auth_code.
 */
class TikTokSocialController extends Controller
{
    private function connector(Connector $connector): Connector
    {
        abort_unless($connector->provider === 'tiktok_social', 404);

        return $connector;
    }

    public function authorize(Request $request, Connector $connector)
    {
        $c = $this->connector($connector);
        $state = 'admin.'.Str::random(40); // tiền tố cổng: callback chung chọn đúng cookie phiên (EncryptCookies::portal)
        $request->session()->put('tiktok_social_oauth', ['state' => $state, 'connector_id' => $c->id]);
        try {
            $url = (new TikTokAccounts($c))->authorizeUrl($state);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['connector' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    public function callback(Request $request)
    {
        $s = $request->session()->pull('tiktok_social_oauth');
        abort_unless($s && hash_equals((string) $s['state'], (string) $request->query('state')), 403, 'Phiên thêm kênh TikTok không hợp lệ, thử lại.');
        abort_unless($request->user()?->role === 'admin', 403);
        $c = $this->connector(Connector::findOrFail($s['connector_id']));
        $back = redirect()->route('admin.connectors.show', $c);
        $code = (string) ($request->query('code') ?? $request->query('auth_code') ?? '');
        if ($code === '') {
            return $back->withErrors(['connector' => 'TikTok không trả mã uỷ quyền'.($request->query('error_description') ? ': '.$request->query('error_description') : ' (người dùng huỷ?).')]);
        }

        try {
            $api = new TikTokAccounts($c);
            $acc = $api->exchange($code);
            $p = rescue(fn () => $api->profile($acc), [], false);
            $acc += ['username' => $p['username'] ?? null, 'display_name' => $p['display_name'] ?? null];
        } catch (\Throwable $e) {
            return $back->withErrors(['connector' => $e->getMessage()]);
        }
        $new = ! isset(TikTokSocialDriver::accounts($c)[$acc['open_id']]);
        TikTokSocialDriver::saveAccount($c, $acc);
        $c->forceFill(['status' => $c->status === 'error' ? 'active' : $c->status, 'last_error' => null])->save();
        $c->log('setup', ($new ? 'Thêm' : 'Uỷ quyền lại').' kênh TikTok @'.($acc['username'] ?? $acc['open_id']).' bởi '.$request->user()->name);

        // kéo số kênh vừa thêm ngay sau khi trả trang (không chờ lịch 06:45) → báo cáo / bộ lọc có kênh luôn
        dispatch(function () use ($c, $acc) {
            try {
                (new TikTokSocialDriver)->syncAccount($c->fresh(), TikTokSocialDriver::accounts($c->fresh())[$acc['open_id']] ?? $acc);
                $c->log('social', 'Kéo số kênh mới @'.($acc['username'] ?? $acc['open_id']).' xong');
            } catch (\Throwable $e) {
                $c->log('social', 'Kéo số kênh mới @'.($acc['username'] ?? $acc['open_id']).' lỗi: '.$e->getMessage(), 'error');
            }
        })->afterResponse();

        return $back->with('status', ($new ? 'Đã thêm' : 'Đã uỷ quyền lại').' kênh @'.($acc['username'] ?? $acc['open_id']).'. Số liệu kênh đang được kéo về, tải lại báo cáo sau ít phút.');
    }

    public function remove(Request $request, Connector $connector, string $openId)
    {
        $c = $this->connector($connector);
        $creds = $c->credentials ?? [];
        $acc = $creds['accounts'][$openId] ?? abort(404);
        unset($creds['accounts'][$openId]);
        $c->forceFill(['credentials' => $creds])->save();
        $c->log('setup', 'Bỏ kênh TikTok @'.($acc['username'] ?? $openId).' bởi '.$request->user()->name);

        return back()->with('status', 'Đã bỏ kênh @'.($acc['username'] ?? $openId).' (số liệu cũ vẫn giữ trong báo cáo).');
    }
}
