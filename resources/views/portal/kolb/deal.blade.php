@php use App\Models\Kol\{KolDeal, KolSample, KolProduct, KolPackage, KolProposal, KolEvent, KolInvitation}; $d = $deal; @endphp
@extends('portal.layout', ['title' => $d->title, 'breadcrumbs' => ['Livestream & Creator' => null, 'Booking KOL (TikTok)' => route($pr.'.kolb'), 'Deal' => route($pr.'.kolb.deals'), $d->title => null], 'portal' => $pr])

{{-- chi tiết deal — điều khoản, giai đoạn, SP, mẫu, file, đề xuất, diễn biến (nhật ký hệ cũ + nhật ký hệ thống) --}}
@section('content')
@include('portal.kolb._nav')
@php $stageKeys = array_keys(KolDeal::STAGES); $cur = array_search($d->stage, $stageKeys, true); @endphp
<div class="p-card p-4 mb-3">
    <div class="flex flex-wrap items-start gap-4">
        <div class="flex-1 min-w-[260px]">
            <h1 class="text-lg font-bold">{{ $d->title }}</h1>
            <p class="text-sm text-muted mt-1">{{ KolDeal::TYPES[$d->type] ?? $d->type }} · {{ $d->commitmentLabel() }} · {{ $d->shop?->label() }}</p>
            <div class="mt-2">@include('portal.kolb._koc', ['c' => $d->creator, 'size' => 36])</div>
        </div>
        <div class="grid grid-cols-3 gap-5 text-center">
            <div><p class="text-xs text-muted">Cát-xê</p><p class="font-bold tabular-nums">{{ $d->cast_amount ? vnd($d->cast_amount) : '—' }}</p></div>
            <div><p class="text-xs text-muted">Đã giao</p><p class="font-bold tabular-nums">{{ $d->delivered }}/{{ $d->target() }}{{ $d->delivered_manual ? ' (tay)' : '' }}</p></div>
            <div><p class="text-xs text-muted">Thanh toán</p><p class="font-bold">{{ KolDeal::PAYMENT[$d->payment['status'] ?? ''] ?? '—' }}</p>@if(! empty($d->payment['paidAmount']))<p class="text-xs text-muted">{{ vnd((int) $d->payment['paidAmount']) }}</p>@endif</div>
        </div>
    </div>
    @if($d->stage === 'cancelled')
        <p class="mt-3"><span class="p-tag-gray">Đã huỷ</span></p>
    @else
        <div class="mt-4 flex flex-wrap gap-1 text-xs">
            @foreach(array_diff_key(KolDeal::STAGES, ['cancelled' => 1]) as $key => $label)@php $i = array_search($key, $stageKeys, true); @endphp
                <span class="px-2.5 h-7 inline-flex items-center rounded-full border {{ $i < $cur ? 'bg-brand/10 border-brand/30 text-brand' : ($i === $cur ? 'bg-brand text-white border-brand' : 'border-line text-muted') }}">{{ $label }}</span>
            @endforeach
        </div>
    @endif
</div>
<div class="grid lg:grid-cols-3 gap-3">
    <div class="lg:col-span-2 space-y-3">
        <div class="p-card"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Sản phẩm của deal</h3></div>
            <table class="p-table"><thead><tr><th>Sản phẩm TikTok</th><th class="text-right">Giá</th><th class="text-right">Hoa hồng mặc định</th><th>SP hệ thống</th></tr></thead><tbody>
            @forelse($products as $p)
                <tr><td class="text-sm">{{ $p->name }}</td><td class="text-right tabular-nums">{{ vnd($p->price) }}</td><td class="text-right">{{ KolProduct::rate($p->default_rate) }}</td>
                    <td class="text-xs">@if($p->product)<a href="{{ route('portal.crud.show', ['admin', 'products', $p->product_id]) }}" class="text-brand hover:underline">{{ $p->product->name }}</a>@else<span class="text-muted">Chưa ghép</span>@endif</td></tr>
            @empty<tr><td colspan="4" class="text-muted">{{ $d->product_ids ? 'SP '.implode(', ', $d->product_ids).' chưa có trong danh sách SP affiliate' : 'Không có SP' }}</td></tr>@endforelse
            </tbody></table></div>
        <div class="p-card"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Mẫu liên quan</h3></div>
            <table class="p-table"><tbody>
            @forelse($samples as $s)
                <tr><td class="font-mono text-xs">{{ $s->application_id }}</td><td class="text-xs">{{ \Illuminate\Support\Str::limit($s->productTitle(), 60) }}</td><td>@include('portal.kolb._tag', ['value' => $s->status, 'map' => KolSample::STATUSES, 'colors' => KolSample::COLORS])</td></tr>
            @empty<tr><td class="text-muted">Chưa có mẫu.</td></tr>@endforelse
            </tbody></table></div>
        <div class="p-card"><div class="px-4 pt-4 pb-2"><h3 class="font-semibold">Diễn biến</h3></div>
            <ul class="px-4 pb-4 text-sm space-y-2">
                <li class="flex gap-3"><span class="text-xs text-muted w-28 shrink-0">{{ $d->created_at?->format('H:i d/m/Y') }}</span><span>Tạo deal ({{ KolDeal::STAGES['proposed'] }})</span></li>
                @foreach($events as $e)
                    <li class="flex gap-3"><span class="text-xs text-muted w-28 shrink-0">{{ $e->created_at?->format('H:i d/m/Y') }}</span><span>{{ KolEvent::KINDS[$e->kind] ?? $e->kind }}</span></li>
                @endforeach
                @if($d->updated_at && $d->updated_at->ne($d->created_at))<li class="flex gap-3"><span class="text-xs text-muted w-28 shrink-0">{{ $d->updated_at->format('H:i d/m/Y') }}</span><span>Cập nhật lần cuối ở hệ cũ — giai đoạn {{ KolDeal::STAGES[$d->stage] ?? $d->stage }}</span></li>@endif
            </ul>
            <p class="px-4 pb-4 text-xs text-muted">Mọi thay đổi giai đoạn ghi vào nhật ký hoạt động.</p>
        </div>
        @include('portal.crud.activity', ['subject' => $d, 'portal' => $pr, 'limit' => 30])
    </div>
    <div class="space-y-3">
        <div class="p-card p-4 text-sm"><h3 class="font-semibold mb-2">Điều khoản</h3>
            <dl class="space-y-1.5">
                <div class="flex justify-between gap-3"><dt class="text-muted">Bắt đầu</dt><dd>{{ $d->start_date?->format('d/m/Y') ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">Hạn</dt><dd>{{ $d->due_date?->format('d/m/Y') ?? '—' }}</dd></div>
                @foreach((array) $d->commitment as $key => $v)<div class="flex justify-between gap-3"><dt class="text-muted">{{ KolPackage::TERMS[$key] ?? $key }}</dt><dd>{{ is_scalar($v) ? $v : json_encode($v) }}</dd></div>@endforeach
                <div class="flex justify-between gap-3"><dt class="text-muted">Gói</dt><dd>{{ $d->package?->name ?? '—' }}</dd></div>
                @if($d->invitation)<div class="flex justify-between gap-3"><dt class="text-muted">Lời mời</dt><dd>@include('portal.kolb._tag', ['value' => $d->invitation->status, 'map' => KolInvitation::STATUSES, 'colors' => KolInvitation::COLORS])</dd></div>@endif
            </dl>
            @if($d->note)<p class="mt-3 text-sm whitespace-pre-line">{{ $d->note }}</p>@endif
        </div>
        <div class="p-card p-4 text-sm"><h3 class="font-semibold mb-2">File hợp đồng</h3>
            @forelse($d->files as $f)<div class="flex items-center gap-2 py-1"><a href="{{ route($pr.'.kolb.files.show', $f) }}" class="text-brand hover:underline flex-1 truncate">{{ $f->name }}</a>
                <span class="text-xs text-muted">{{ $f->size ? number_format($f->size / 1024, 0, ',', '.').' KB' : '' }}</span>
                @if($canManage)<form method="POST" action="{{ route($pr.'.kolb.files.delete', $f) }}" onsubmit="return confirm('Xoá file này?')">@csrf<button class="text-xs text-danger">Xoá</button></form>@endif</div>
            @empty<p class="text-muted">Chưa có file.</p>@endforelse
            @if($canManage)<form method="POST" action="{{ route($pr.'.kolb.files.store', $d) }}" enctype="multipart/form-data" class="mt-2 flex gap-2">@csrf
                <input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx" class="text-xs flex-1"><button class="p-btn-default h-8">Tải lên</button></form>
                <p class="text-[11px] text-muted mt-1">Lưu kho riêng tư, tối đa 20 MB (pdf, ảnh, doc).</p>@endif</div>
        <div class="p-card p-4 text-sm"><h3 class="font-semibold mb-2">Đề xuất chờ duyệt</h3>
            @forelse($proposals as $p)<div class="py-1 border-b border-line"><p>{{ ['commission' => 'Đổi hoa hồng', 'deal_terms' => 'Điều khoản deal'][$p->kind] ?? $p->kind }} · {{ KolProposal::STATUSES[$p->status] ?? $p->status }}
                    <span class="text-xs text-muted">{{ json_encode($p->value, JSON_UNESCAPED_UNICODE) }}</span></p>
                @if($p->status === 'pending' && $canManage)<div class="flex gap-1 mt-1">
                    <form method="POST" action="{{ route($pr.'.kolb.proposals.decide', $p) }}" onsubmit="return confirm('Duyệt đề xuất này? Đề xuất về tiền / hoa hồng là cam kết với KOC.')">@csrf<input type="hidden" name="decision" value="approved"><button class="p-btn-primary h-7 text-xs">Duyệt</button></form>
                    <form method="POST" action="{{ route($pr.'.kolb.proposals.decide', $p) }}" onsubmit="return confirm('Từ chối đề xuất này?')">@csrf<input type="hidden" name="decision" value="rejected"><button class="p-btn-default h-7 text-xs">Từ chối</button></form></div>@endif
                </div>@empty<p class="text-muted">Không có.</p>@endforelse</div>
        @if($canManage)
        <div class="p-card p-4 text-sm"><h3 class="font-semibold mb-2">Sửa deal</h3>
            @php $cm = (array) $d->commitment; $pay = (array) $d->payment; @endphp
            <form method="POST" action="{{ route($pr.'.kolb.deals.update', $d) }}" class="space-y-2" onsubmit="return confirm('Lưu thay đổi deal? Mọi thay đổi được ghi nhật ký.')">@csrf
                <input name="title" value="{{ old('title', $d->title) }}" required class="p-input h-9">
                <div class="grid grid-cols-2 gap-2">
                    <select name="type" class="p-input h-9">@foreach(KolDeal::TYPES as $k => $v)<option value="{{ $k }}" @selected($d->type === $k)>{{ $v }}</option>@endforeach</select>
                    <select name="stage" class="p-input h-9">@foreach(KolDeal::STAGES as $k => $v)<option value="{{ $k }}" @selected($d->stage === $k)>{{ $v }}</option>@endforeach</select>
                    <label><span class="text-xs text-muted">Bắt đầu</span><input type="date" name="start_date" value="{{ $d->start_date?->toDateString() }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Hạn</span><input type="date" name="due_date" value="{{ $d->due_date?->toDateString() }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Số video</span><input type="number" min="0" name="videos" value="{{ $cm['videos'] ?? '' }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Số phiên live</span><input type="number" min="0" name="sessions" value="{{ $cm['sessions'] ?? '' }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Giờ / phiên</span><input type="number" min="0" step="0.5" name="hours" value="{{ $cm['hoursPerSession'] ?? '' }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Đã giao (sửa tay)</span><input type="number" min="0" name="delivered" value="{{ $d->delivered }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Cát-xê (đ)</span><input type="number" min="0" name="cast_amount" value="{{ $d->cast_amount }}" class="p-input h-9"></label>
                    <label><span class="text-xs text-muted">Thanh toán</span><select name="payment_status" class="p-input h-9">@foreach(KolDeal::PAYMENT as $k => $v)<option value="{{ $k }}" @selected(($pay['status'] ?? 'unpaid') === $k)>{{ $v }}</option>@endforeach</select></label>
                    <label class="col-span-2"><span class="text-xs text-muted">Đã trả (đ)</span><input type="number" min="0" name="paid_amount" value="{{ $pay['paidAmount'] ?? '' }}" class="p-input h-9"></label>
                </div>
                <textarea name="note" rows="3" class="p-input" placeholder="Ghi chú">{{ old('note', $d->note) }}</textarea>
                <div class="flex justify-end"><button class="p-btn-primary">Lưu deal</button></div>
            </form></div>
        @endif
    </div>
</div>
@endsection
