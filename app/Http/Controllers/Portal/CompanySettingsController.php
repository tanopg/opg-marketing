<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\{AiFeatures, Audit, CompanyKeys};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cấu hình công ty: API key riêng (mã hoá, không hiện lại) + AI soạn nháp tin nhắn. Công ty con chưa đặt thì dùng của công ty mẹ, cuối cùng là .env */
class CompanySettingsController extends Controller
{
    public function show(Company $company)
    {
        return view('portal.company-settings', ['company' => $company, 'childCount' => count($company->descendantIds()) - 1]);
    }

    public function save(Request $r, Company $company)
    {
        $d = $r->validate(['chat_provider' => ['nullable', Rule::in(array_keys(AiFeatures::PROVIDERS))], 'openai_model' => 'nullable|string|max:80', 'anthropic_model' => 'nullable|string|max:80']);
        $set = $old = (array) ($company->settings ?? []);
        foreach (['chat_provider', 'openai_model', 'anthropic_model'] as $k) {
            if (filled($d[$k] ?? null)) $set['ai.'.$k] = $d[$k];
            else unset($set['ai.'.$k]);
        }
        $company->update(['settings' => $set ?: null]); // model Audited tự ghi cũ → mới

        return back()->with('status', $set == $old ? 'Không có gì thay đổi.' : 'Đã lưu cấu hình của '.$company->name.'.');
    }

    public function apiKey(Request $r, Company $company)
    {
        $d = $r->validate(['provider' => ['required', Rule::in(array_keys(CompanyKeys::PROVIDERS))], 'secret' => 'nullable|required_without:forget|string|min:8|max:500', 'base_url' => 'nullable|url:https|max:255', 'forget' => 'nullable|boolean']);
        $label = CompanyKeys::PROVIDERS[$d['provider']]['label'];
        if (! empty($d['forget'])) {
            CompanyKeys::forget($company, $d['provider']);
            Audit::log('Xoá API key '.$label.' của '.$company->name, $company, event: 'settings');

            return back()->with('status', 'Đã xoá key '.$label.' của '.$company->name.' — giờ '.mb_strtolower(CompanyKeys::describe($d['provider'], $company)).'.');
        }
        CompanyKeys::set($company, $d['provider'], $d['secret'], $d['base_url'] ?? null, $r->user());
        Audit::log('Đổi API key '.$label.' của '.$company->name, $company, event: 'settings');

        return back()->with('status', 'Đã lưu key '.$label.' cho '.$company->name.' (áp cho công ty con chưa gắn riêng).');
    }
}
