@php use App\Models\Kol\{KolPackage, KolCreator}; @endphp
@extends('portal.layout', ['title' => 'Gói deal mẫu', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Gói deal mẫu' => null], 'portal' => $pr])

{{-- gói deal mẫu — điều kiện chỉ số KOC, điều khoản, tin nhắn mẫu khi mời --}}
@section('content')
@include('portal.kolb._nav')
<div class="grid lg:grid-cols-2 gap-3">
    @forelse($packages as $p)
        <div class="p-card p-4">
            <div class="flex items-center gap-2 mb-2"><h3 class="font-semibold flex-1">{{ $p->name }}</h3><span class="p-tag-blue">{{ KolPackage::TYPES[$p->type] ?? $p->type }}</span>
                <span class="p-tag-{{ $p->enabled ? 'green' : 'gray' }}">{{ $p->enabled ? 'Đang dùng' : 'Tắt' }}</span></div>
            <p class="text-xs text-muted mb-3">{{ $p->shop?->label() }} · {{ $dealCounts[$p->id] ?? 0 }} deal dùng gói</p>
            <div class="grid sm:grid-cols-2 gap-4 text-sm">
                <div><p class="text-xs text-muted mb-1">Điều kiện KOC</p>
                    @forelse((array) $p->conditions as $key => $range)<p>{{ KolCreator::METRICS[$key][0] ?? $key }}: {{ is_array($range) ? KolCreator::formatMetric($key, $range['min'] ?? null).' – '.KolCreator::formatMetric($key, $range['max'] ?? null) : $range }}</p>
                    @empty<p class="text-muted">Không giới hạn</p>@endforelse</div>
                <div><p class="text-xs text-muted mb-1">Điều khoản</p>
                    @forelse((array) $p->terms as $key => $v)<p>{{ KolPackage::TERMS[$key] ?? $key }}: <b>{{ str_starts_with($key, 'cast') ? vnd((int) $v) : (is_scalar($v) ? $v : json_encode($v)) }}</b></p>
                    @empty<p class="text-muted">—</p>@endforelse</div>
            </div>
            @if($p->message_template)<p class="text-xs text-muted mt-3 mb-1">Tin nhắn mẫu</p><p class="text-sm whitespace-pre-line rounded-lg bg-gray-50 p-3">{{ $p->message_template }}</p>@endif
        </div>
    @empty
        <div class="p-card p-6 text-muted">Chưa có gói deal mẫu.</div>
    @endforelse
</div>
@endsection
