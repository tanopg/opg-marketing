<?php

namespace App\Console\Commands;

use App\Models\Kol\KolShop;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * chép khoá app + token TikTok Shop / Ads của Booking KOL từ hệ cũ vào hệ thống (mã hoá). Chỉ chạy TRÊN SERVER, đọc JSON từ
 * stdin (ống nối thẳng từ container hệ cũ, không qua file / log): {"shops":[{shop_id, app_key, app_secret, service_id, shop_cipher,
 * tokens:{accessToken, accessExpiresAt, refreshToken, refreshExpiresAt}, granted_scopes, ads_token, ads_app_id, ads_app_secret}]}.
 * Không bao giờ in giá trị: chỉ "ok", độ dài, 4 ký tự cuối. Không đổi `live` (bật riêng bằng opg:kol-live lúc chuyển hẳn).
 */
class KolSecretsImport extends Command
{
    protected $signature = 'opg:kol-secrets-import';

    protected $description = 'Booking KOL: nhập khoá / token TikTok từ stdin (mã hoá, không in giá trị)';

    public function handle(): int
    {
        $in = json_decode((string) stream_get_contents(STDIN), true);
        if (! is_array($in['shops'] ?? null)) {
            $this->error('stdin không phải JSON {"shops": [...]}');

            return self::FAILURE;
        }
        $tail = fn (?string $v) => $v ? 'len '.strlen($v).' …'.substr($v, -4) : 'trống';
        foreach ($in['shops'] as $s) {
            $shop = KolShop::where('shop_id', (string) ($s['shop_id'] ?? ''))->first();
            if (! $shop) { $this->warn('Không có kol_shops cho shop …'.substr((string) ($s['shop_id'] ?? ''), -4)); continue; }
            $t = (array) ($s['tokens'] ?? []);
            $set = array_filter([
                'app_key' => $s['app_key'] ?? null, 'app_secret' => $s['app_secret'] ?? null, 'service_id' => $s['service_id'] ?? null, 'shop_cipher' => $s['shop_cipher'] ?? null,
                'tokens' => ! empty($t['accessToken']) ? ['access_token' => (string) $t['accessToken'], 'refresh_token' => (string) ($t['refreshToken'] ?? '')] : null,
                'token_expires_at' => ! empty($t['accessExpiresAt']) ? Carbon::createFromTimestamp((int) $t['accessExpiresAt'], config('app.timezone')) : null,
                'refresh_expires_at' => ! empty($t['refreshExpiresAt']) ? Carbon::createFromTimestamp((int) $t['refreshExpiresAt'], config('app.timezone')) : null,
                'granted_scopes' => $s['granted_scopes'] ?? null,
                'ads_tokens' => ! empty($s['ads_token']) ? ['access_token' => (string) $s['ads_token']] : null,
                'ads_app' => ! empty($s['ads_app_id']) ? ['app_id' => (string) $s['ads_app_id'], 'secret' => (string) ($s['ads_app_secret'] ?? '')] : null,
            ], fn ($v) => $v !== null && $v !== '' && $v !== []);
            $shop->forceFill($set + ['credentials_at' => now()])->save(); // cột bí mật: nhật ký chỉ ghi "(đã đổi)"
            Audit::log('Booking KOL: nạp khoá / token TikTok của '.$shop->label().' (mã hoá)', $shop, event: 'settings');
            $this->line($shop->label().': ok · app_key '.$tail($s['app_key'] ?? null).' · app_secret '.$tail($s['app_secret'] ?? null).' · access '.$tail($t['accessToken'] ?? null)
                .' · refresh '.$tail($t['refreshToken'] ?? null).' · cipher '.$tail($s['shop_cipher'] ?? null).' · ads '.$tail($s['ads_token'] ?? null)
                .' · hết hạn '.($set['token_expires_at'] ?? null)?->format('d/m H:i'));
        }

        return self::SUCCESS;
    }
}
