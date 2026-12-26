@php
    use App\Support\AiFeatures;
    $title = 'Cấu hình công ty — '.$company->name;
    $crumbs = ['Công ty' => route('portal.crud.index', ['admin', 'companies']), $company->name => route('portal.crud.show', ['admin', 'companies', $company->id]), 'Cấu hình' => null];
    $own = (array) ($company->settings ?? []);
    $ai = AiFeatures::for('chat', $company);
@endphp
@extends('portal.layout', ['title' => $title, 'breadcrumbs' => $crumbs, 'portal' => 'admin'])

@section('content')
<div class="p-card p-4 mb-3 text-[13px] leading-relaxed">
    Cấu hình của <b>{{ $company->path() }}</b> — áp cho cả <b>{{ $childCount }}</b> công ty con chưa đặt riêng. Ô để trống = theo công ty mẹ, không có thì theo file <code>.env</code>.
</div>

<div class="p-card mb-3" id="api-rieng">
    <div class="px-4 py-3 border-b border-line font-semibold">API riêng của công ty</div>
    @php $lineageKeys = \App\Support\CompanyKeys::lineageKeys($company); @endphp
    @foreach(\App\Support\CompanyKeys::PROVIDERS as $prov => $def)
        @php $own = $lineageKeys->first(fn ($k) => (int) $k->company_id === (int) $company->id && $k->provider === $prov); @endphp
        <div class="px-4 py-3 grid md:grid-cols-[260px_minmax(0,1fr)] gap-x-6 gap-y-2 items-start text-sm">
            <div><p class="font-medium">{{ $def['label'] }}</p><p class="text-xs text-muted">{{ $def['help'] }}</p>
                <p class="text-xs mt-1 {{ $own ? 'text-emerald-700' : 'text-muted' }}">{{ \App\Support\CompanyKeys::describe($prov, $company, $lineageKeys) }}{{ $own ? ' ('.$own->hint.', cập nhật '.$own->updated_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i').')' : '' }}</p></div>
            <div class="grid gap-2">
                <form method="POST" action="{{ route('admin.company-api-key', $company) }}" class="flex flex-wrap gap-2">@csrf<input type="hidden" name="provider" value="{{ $prov }}">
                    <input type="password" name="secret" autocomplete="new-password" placeholder="{{ $own ? 'Dán key mới để thay' : 'Dán key của công ty' }}" class="p-input h-9 flex-1 min-w-[260px]">
                    <input name="base_url" value="{{ $own?->base_url }}" placeholder="Base URL (trống = mặc định)" class="p-input h-9 w-64">
                    <button class="p-btn-primary h-9">Lưu key</button></form>
                @if($own)<form method="POST" action="{{ route('admin.company-api-key', $company) }}" onsubmit="return confirm('Xoá key riêng? Công ty sẽ dùng key công ty mẹ / key chung (.env).')">@csrf<input type="hidden" name="provider" value="{{ $prov }}"><input type="hidden" name="forget" value="1"><button class="text-xs text-danger">Xoá key riêng</button></form>@endif
                <p class="text-[11px] text-muted">Key lưu mã hoá, không hiển thị lại; nhật ký chỉ ghi "đã đổi". Công ty con chưa gắn riêng dùng key này.</p>
            </div>
        </div>
    @endforeach
</div>

<form method="POST" action="{{ route('admin.company-settings.save', $company) }}" class="p-card">@csrf
    <div class="px-4 py-3 border-b border-line font-semibold">AI soạn nháp tin nhắn KOC</div>
    <div class="p-4 grid md:grid-cols-3 gap-4 text-[13px]">
        <label class="grid gap-1"><span class="font-medium">Nhà cung cấp</span>
            <select name="chat_provider" class="p-input h-9"><option value="">— Theo công ty mẹ / mặc định OpenAI —</option>
                @foreach(AiFeatures::PROVIDERS as $k => $l)<option value="{{ $k }}" @selected(old('chat_provider', $own['ai.chat_provider'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></label>
        @foreach(['openai' => 'Model OpenAI', 'anthropic' => 'Model Claude'] as $k => $l)
            <label class="grid gap-1"><span class="font-medium">{{ $l }}</span><input name="{{ $k }}_model" value="{{ old($k.'_model', $own['ai.'.$k.'_model'] ?? '') }}" placeholder="{{ config('integrations.'.$k.'.model') }}" class="p-input h-9 font-mono" maxlength="80"></label>
        @endforeach
        <p class="md:col-span-3 text-xs text-muted">Đang dùng: <b>{{ AiFeatures::PROVIDERS[$ai['provider']] }}</b> · model <code>{{ $ai['model'] }}</code> · {{ $ai['key_source'] }}</p>
    </div>
    <div class="px-4 py-3 border-t border-line"><button class="p-btn-primary h-9">Lưu cấu hình</button></div>
</form>
@endsection
