@extends('portal.layout', ['title' => 'Content Hub · Đã lưu', 'breadcrumbs' => ['Marketing' => null, 'Content Hub' => route($pr.'.hub'), 'Đã lưu' => null], 'portal' => $pr])

{{-- bài đã lưu của từng người (hệ cũ lưu trên trình duyệt) --}}
@section('content')
@include('portal.content-hub._tabs')
@php $saved = $posts->pluck('id')->flip(); @endphp
<div class="flex items-center gap-2 mb-2 text-sm"><span class="text-muted">{{ $posts->total() }} bài đã lưu</span>
    @if($posts->total())<button type="button" class="p-btn-ghost h-8 ml-auto" onclick="navigator.clipboard.writeText(@js($posts->pluck('url')->join("\n"))); this.textContent = 'Đã copy'">Copy toàn bộ link</button>@endif</div>
<div class="grid gap-3 grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
    @forelse($posts as $p)@include('portal.content-hub._post-card', ['p' => $p])@empty<p class="col-span-full p-card p-8 text-center text-muted">Chưa lưu bài nào. Ở Thư viện bấm ☆ để lưu.</p>@endforelse
</div>
<div class="mt-3">@include('portal.partials.pagination', ['paginator' => $posts])</div>
@endsection
