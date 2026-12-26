{{-- Lịch sử thay đổi 1 bản ghi (nhật ký hoạt động): ai, lúc nào, cổng nào, trường nào cũ → mới. Dùng: @include('portal.crud.activity', ['subject' => $model, 'portal' => 'admin', 'related' => [Model::class => [id…]]]) — related: bản ghi con hiện chung (dòng đơn, biến thể) --}}
@php
    $portal = $portal ?? request()->segment(1);
    $isAdmin = $portal === 'admin';
    $limit = $limit ?? 100;
    $related = array_filter($related ?? []);
    $acts = \App\Models\ActivityLog::query()->with('causer')->where(function ($q) use ($subject, $related) {
        $q->where(fn ($w) => $w->forSubject($subject));
        foreach ($related as $cls => $ids) $q->orWhere(fn ($w) => $w->where('subject_type', (new $cls)->getMorphClass())->whereIn('subject_id', $ids));
    })->latest('id')->limit($limit)->get();
    $colors = ['created' => 'green', 'updated' => 'blue', 'deleted' => 'red', 'status' => 'orange', 'roles' => 'orange', 'settings' => 'orange', 'failed' => 'red'];
    $canAll = auth()->user()?->can('audit.view');
@endphp
<div class="p-section">
    <div class="p-section-head">
        <p class="p-section-title">Lịch sử thay đổi <span class="ml-1 text-muted font-normal text-[13px]">{{ $acts->count() }}{{ $acts->count() >= $limit ? '+ (mới nhất)' : '' }}</span></p>
        @if($canAll && $isAdmin)<a href="{{ route('portal.crud.index', [$portal, 'activity-log', 'subject_type' => $subject->getMorphClass()]) }}" class="p-btn-default p-btn-sm">Nhật ký hoạt động</a>@endif
    </div>
    @if($acts->isEmpty())
        <p class="px-5 py-6 text-center text-muted">Chưa có thay đổi nào được ghi.</p>
    @else
        <ol class="divide-y divide-line">
            @foreach($acts as $a)
                @php $rows = $a->changeRows(); @endphp
                <li class="px-5 py-3">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px]">
                        <span class="p-tag-{{ $colors[$a->event] ?? 'gray' }}">{{ \App\Support\Audit::eventLabel($a->event) }}</span>
                        <span class="font-medium">{{ $a->causerLabel($isAdmin) }}</span>
                        <span class="text-muted">{{ $a->created_at?->timezone(config('app.timezone'))->format('d-m-Y H:i:s') }}</span>
                        @if($a->portal())<span class="text-muted">· {{ \App\Support\Audit::PORTALS[$a->portal()] ?? $a->portal() }}</span>@endif
                        @if($isAdmin && $a->getProperty('ip'))<span class="text-muted">· {{ $a->getProperty('ip') }}</span>@endif
                        @if($canAll && $isAdmin)<a href="{{ route('portal.crud.show', [$portal, 'activity-log', $a->id]) }}" class="ml-auto text-brand hover:underline">Chi tiết</a>@endif
                    </div>
                    @if(! in_array($a->event, ['created', 'updated', 'deleted'], true) || ! $rows)<p class="mt-1">{{ $a->description }}</p>@endif
                    @if($a->subject_type !== $subject->getMorphClass() || (int) $a->subject_id !== (int) $subject->getKey())<p class="mt-1 text-[13px] text-muted">{{ $a->subjectLabel() }}</p>@endif
                    @if($rows)
                        <table class="mt-2 w-full text-[13px]">
                            <tbody>
                            @foreach($a->event === 'created' || $a->event === 'deleted' ? array_slice($rows, 0, 12) : $rows as [$label, $old, $new])
                                <tr class="align-top">
                                    <td class="py-0.5 pr-3 text-muted whitespace-nowrap w-[1%]">{{ $label }}</td>
                                    <td class="py-0.5 break-all">
                                        @if($a->event === 'created')<span>{{ $new }}</span>
                                        @elseif($a->event === 'deleted')<span class="line-through text-muted">{{ $old }}</span>
                                        @else<span class="line-through text-muted">{{ $old }}</span> <span class="text-muted">→</span> <span class="font-medium">{{ $new }}</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                            @if(($a->event === 'created' || $a->event === 'deleted') && count($rows) > 12)<tr><td colspan="2" class="text-muted py-0.5">… {{ count($rows) - 12 }} trường khác</td></tr>@endif
                            </tbody>
                        </table>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
