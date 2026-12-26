{{-- Content Hub: thanh tab chung --}}
@php $tabs = ['admin.hub' => 'Thư viện', 'admin.hub.listening' => 'Social listening', 'admin.hub.saved' => 'Đã lưu', 'admin.hub.analytics' => 'Thống kê', 'admin.hub.settings' => 'Cấu hình']; @endphp
<div class="flex flex-wrap items-center gap-1 mb-3 border-b border-line">
    @foreach($tabs as $r => $label)
        <a href="{{ route($r) }}" class="px-3 h-10 inline-flex items-center text-sm border-b-2 -mb-px {{ request()->routeIs($r) || request()->routeIs($r.'.*') && $r !== $pr.'.hub' ? 'border-brand text-brand font-medium' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}</a>
    @endforeach
    @isset($running)
        @if($running)<span class="ml-auto text-xs rounded-full bg-amber-100 text-amber-800 px-2.5 py-1">Đang crawl lượt #{{ $running->id }} ({{ $running->stage }})</span>@endif
    @endisset
</div>
