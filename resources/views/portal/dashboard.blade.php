{{-- Trang chủ: số chính Marketing + Booking KOL theo kỳ, việc cần làm, tổng dữ liệu --}}
@extends('portal.layout', ['portal' => 'admin', 'title' => 'Trang chủ'])
@section('content')
<div class="space-y-4">
    @include('portal.partials.dash.hero', ['grad' => 'linear-gradient(120deg,#0f3f6b,#1070B6 60%,#3a8fd9)', 'hello' => 'Xin chào, '.auth()->user()->name,
        'line' => 'Số liệu '.e(\App\Support\DashboardStats::rangeLabel($from, $to, $preset)).', so với kỳ liền trước cùng độ dài.'])
    @include('portal.partials.dash.range')
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px] items-start">
        <div class="space-y-4">
            @foreach($sections as $title => $cards)
                <section><h3 class="font-bold text-[15px] mb-2">{{ $title }}</h3>
                    <div class="grid gap-3 grid-cols-2 xl:grid-cols-4">
                        @foreach($cards as [$label, $value, $color, $icon, $delta, $href])
                            @include('portal.partials.dash.kpi', compact('label', 'value', 'color', 'icon', 'delta', 'href'))
                        @endforeach
                    </div></section>
            @endforeach
            @if($totals)
                <section class="p-card p-4"><h3 class="font-bold text-[15px] mb-2">Dữ liệu đang có</h3>
                    <dl class="grid gap-3 grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 text-sm">
                        @foreach($totals as $label => $v)<div><dt class="text-muted text-xs">{{ $label }}</dt><dd class="text-lg font-bold tabular-nums">{{ number_format($v, 0, ',', '.') }}</dd></div>@endforeach
                    </dl></section>
            @endif
        </div>
        @include('portal.partials.dash.todo')
    </div>
</div>
@endsection
