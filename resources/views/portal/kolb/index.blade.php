@php use App\Models\Kol\{KolDeal, KolSample, KolInvitation, KolEvent}; $k = request()->only('shop'); $fmt = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp
@extends('portal.layout', ['title' => 'Booking KOL (TikTok)', 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => null], 'portal' => $pr])

{{-- tổng quan + việc cần làm (chỉ đọc) --}}
@section('content')
@include('portal.kolb._nav')
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-3">
    @include('portal.partials.stat', ['label' => 'KOC theo dõi', 'value' => $fmt($kpi['creators']), 'icon' => 'users', 'href' => route($pr.'.kolb.creators', $k)])
    @include('portal.partials.stat', ['label' => 'Deal đang mở', 'value' => $fmt($kpi['deals_open']), 'icon' => 'file', 'href' => route($pr.'.kolb.deals', $k + ['open' => 1])])
    @include('portal.partials.stat', ['label' => 'Mẫu cần xử lý', 'value' => $fmt($kpi['samples_open']), 'icon' => 'box', 'href' => route($pr.'.kolb.samples', $k + ['open' => 1]), 'color' => $kpi['samples_open'] ? '#d97706' : null])
    @include('portal.partials.stat', ['label' => 'Hội thoại cần trả lời', 'value' => $fmt($kpi['needs_reply']), 'icon' => 'chat', 'href' => route($pr.'.kolb.inbox', $k + ['f' => 'reply']), 'color' => $kpi['needs_reply'] ? '#e11d48' : null])
    @include('portal.partials.stat', ['label' => 'GMV affiliate 30 ngày', 'value' => vnd((int) ($perf->g ?? 0)), 'icon' => 'money', 'href' => route($pr.'.kolb.performance', $k)])
    @include('portal.partials.stat', ['label' => 'Hoa hồng 30 ngày', 'value' => vnd((int) ($perf->c ?? 0)), 'icon' => 'chart'])
    @include('portal.partials.stat', ['label' => 'Chi phí Ads 30 ngày', 'value' => vnd((int) ($ads->cost ?? 0)), 'icon' => 'bolt', 'href' => route($pr.'.kolb.performance', $k + ['view' => 'ads'])])
    @include('portal.partials.stat', ['label' => 'ROAS Ads 30 ngày', 'value' => ($ads->cost ?? 0) > 0 ? number_format($ads->rev / $ads->cost, 2, ',', '.') : '—', 'icon' => 'chart'])
</div>
<p class="text-xs text-muted mb-3">Kỳ 30 ngày tính tới ngày cuối có dữ liệu: đơn affiliate {{ $perfTo ? \Illuminate\Support\Carbon::parse($perfTo)->format('d/m/Y') : '—' }}, Ads {{ $adsTo ? \Illuminate\Support\Carbon::parse($adsTo)->format('d/m/Y') : '—' }}.
    {{ $fmt($kpi['saved']) }} KOC đã lưu · {{ $fmt($kpi['invitations']) }} lời mời đã gửi · {{ $fmt($kpi['unread']) }} tin chưa đọc · {{ $fmt($kpi['products']) }} SP affiliate.</p>

<div class="grid lg:grid-cols-3 gap-3 mb-3">
    <div class="p-card p-4">
        <h3 class="font-semibold mb-2">Deal theo giai đoạn</h3>
        <table class="w-full text-sm"><tbody>
            @foreach(KolDeal::STAGES as $st => $label)@php $row = $stages[$st] ?? null; @endphp
                <tr class="border-t border-line first:border-0"><td class="py-1.5"><a href="{{ route($pr.'.kolb.deals', $k + ['cf' => ['stage' => [$st]]]) }}" class="hover:text-brand">{{ $label }}</a></td>
                    <td class="text-right tabular-nums {{ $row ? 'font-medium' : 'text-muted' }}">{{ $row->n ?? 0 }}</td><td class="text-right tabular-nums text-xs text-muted">{{ $row && $row->cast ? vnd((int) $row->cast) : '' }}</td></tr>
            @endforeach
        </tbody></table>
    </div>
    <div class="p-card p-4">
        <h3 class="font-semibold mb-2">Mẫu TikTok theo trạng thái</h3>
        <table class="w-full text-sm"><tbody>
            @forelse($sampleStatus as $st => $n)
                <tr class="border-t border-line first:border-0"><td class="py-1.5"><a href="{{ route($pr.'.kolb.samples', $k + ['cf' => ['status' => [$st]]]) }}">@include('portal.kolb._tag', ['value' => $st, 'map' => KolSample::STATUSES, 'colors' => KolSample::COLORS])</a></td><td class="text-right tabular-nums">{{ $n }}</td></tr>
            @empty<tr><td class="text-muted py-2">Chưa có đơn mẫu.</td></tr>@endforelse
        </tbody></table>
    </div>
    <div class="p-card p-4">
        <h3 class="font-semibold mb-2">Lời mời</h3>
        <table class="w-full text-sm"><tbody>
            @forelse($inviteStatus as $st => $n)
                <tr class="border-t border-line first:border-0"><td class="py-1.5">@include('portal.kolb._tag', ['value' => $st, 'map' => KolInvitation::STATUSES, 'colors' => KolInvitation::COLORS])</td><td class="text-right tabular-nums">{{ $n }}</td></tr>
            @empty<tr><td class="text-muted py-2">Chưa có lời mời.</td></tr>@endforelse
        </tbody></table>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-3 mb-3">
    <div class="p-card">
        <div class="px-4 pt-4 pb-2 flex items-center"><h3 class="font-semibold flex-1">Việc cần làm · Mẫu đang chờ</h3><a href="{{ route($pr.'.kolb.samples', $k + ['open' => 1]) }}" class="text-xs text-brand">Xem hết</a></div>
        <table class="p-table"><tbody>
            @forelse($todoSamples as $s)
                <tr><td>@include('portal.kolb._koc', ['c' => $s->creator, 'fallback' => $s->tracking['creator'] ?? []])</td><td class="text-xs">{{ \Illuminate\Support\Str::limit($s->productTitle(), 50) }}</td>
                    <td>@include('portal.kolb._tag', ['value' => $s->status, 'map' => KolSample::STATUSES, 'colors' => KolSample::COLORS])</td></tr>
            @empty<tr><td class="text-muted">Không có mẫu đang chờ.</td></tr>@endforelse
        </tbody></table>
    </div>
    <div class="p-card">
        <div class="px-4 pt-4 pb-2 flex items-center"><h3 class="font-semibold flex-1">Việc cần làm · Hội thoại</h3><a href="{{ route($pr.'.kolb.inbox', $k + ['f' => 'reply']) }}" class="text-xs text-brand">Mở hộp thư</a></div>
        <table class="p-table"><tbody>
            @forelse($todoConvs as $c)
                <tr class="cursor-pointer hover:bg-gray-50" onclick="location.href=@js(route($pr.'.kolb.inbox', $k + ['c' => $c->id]))">
                    <td>@include('portal.kolb._koc', ['c' => $c->creator, 'fallback' => ['username' => $c->username, 'avatarUrl' => $c->avatar_url]])</td>
                    <td class="text-xs text-muted">{{ \Illuminate\Support\Str::limit($c->last_message_preview, 60) }}</td>
                    <td class="text-right whitespace-nowrap">@if($c->needs_reply)<span class="p-tag-red">Cần trả lời</span>@endif @if($c->escalated)<span class="p-tag-orange">Chuyển người</span>@endif @if($c->unread)<span class="p-tag-blue">{{ $c->unread }} chưa đọc</span>@endif</td></tr>
            @empty<tr><td class="text-muted">Không có hội thoại cần xử lý.</td></tr>@endforelse
        </tbody></table>
    </div>
    <div class="p-card">
        <div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Deal sắp tới hạn</h3></div>
        <table class="p-table"><tbody>
            @forelse($dueDeals as $d)
                <tr><td><a href="{{ route($pr.'.kolb.deal', $d) }}" class="font-medium hover:text-brand">{{ $d->title }}</a><div class="text-xs text-muted">{{ $d->creator?->name() }}</div></td>
                    <td>@include('portal.kolb._tag', ['value' => $d->stage, 'map' => KolDeal::STAGES, 'colors' => KolDeal::COLORS])</td>
                    <td class="text-xs whitespace-nowrap {{ $d->due_date->isPast() ? 'text-danger' : 'text-muted' }}">Hạn {{ $d->due_date->format('d/m/Y') }}</td></tr>
            @empty<tr><td class="text-muted">Không có deal có hạn.</td></tr>@endforelse
        </tbody></table>
    </div>
    <div class="p-card">
        <div class="px-4 pt-4 pb-2 flex items-center"><h3 class="font-semibold flex-1">Lỗi TikTok gần đây</h3><a href="{{ route($pr.'.kolb.shops', $k + ['errors' => 1]) }}" class="text-xs text-brand">Nhật ký</a></div>
        <table class="p-table"><tbody>
            @forelse($eventErrors as $e)
                <tr><td class="text-xs text-muted whitespace-nowrap">{{ $e->created_at?->format('H:i d/m') }}</td><td class="text-xs">{{ KolEvent::KINDS[$e->kind] ?? $e->kind }}</td>
                    <td class="text-xs">{{ \Illuminate\Support\Str::limit((string) ($e->data['message'] ?? $e->data['code'] ?? ''), 90) }}</td></tr>
            @empty<tr><td class="text-muted">Không có lỗi.</td></tr>@endforelse
        </tbody></table>
    </div>
</div>
@endsection
