{{-- % so với kỳ trước : $now, $prev (số), $invert? (giảm là tốt) — cùng kiểu thẻ KPI --}}
@php $d = \App\Support\DashboardStats::delta($now, $prev); $good = $d === null ? null : (($invert ?? false) ? $d <= 0 : $d >= 0); @endphp
@if($d === null)<span class="text-[11.5px] font-semibold text-muted">mới</span>@elseif($d == 0)<span class="text-[11.5px] text-muted">0%</span>@else<span class="text-[11.5px] font-bold whitespace-nowrap {{ $good ? 'text-green-600' : 'text-rose-600' }}">{{ $d > 0 ? '▲' : '▼' }} {{ number_format(abs($d), 1, ',', '.') }}%</span>@endif
