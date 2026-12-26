@php
    $old = fn ($k) => old($k, request()->input($k));
    $input = function ($name, $f, $prefix) use ($old) {
        $s = $f['schema']; $t = $s['type'] ?? 'string'; $val = $old($prefix.'.'.$name);
        if (! empty($s['enum'])) return '<select name="'.e($prefix.'['.$name.']').'" class="p-input h-9 w-full"><option value="">—</option>'.collect($s['enum'])->map(fn ($e) => '<option value="'.e(is_bool($e) ? ($e ? '1' : '0') : $e).'" '.((string) $val === (string) $e ? 'selected' : '').'>'.e(is_bool($e) ? ($e ? 'true' : 'false') : $e).'</option>')->join('').'</select>';
        if ($t === 'boolean') return '<select name="'.e($prefix.'['.$name.']').'" class="p-input h-9 w-full"><option value="">—</option><option value="1" '.($val === '1' ? 'selected' : '').'>true</option><option value="0" '.($val === '0' ? 'selected' : '').'>false</option></select>';
        if (in_array($t, ['object', 'array'], true)) return '<textarea name="'.e($prefix.'['.$name.']').'" rows="3" class="p-input w-full py-2 font-mono text-[12px]" placeholder="'.($t === 'array' ? '["a","b"] hoặc a, b' : '{ … } JSON').'">'.e(is_array($val) ? json_encode($val) : $val).'</textarea>';
        $type = in_array($t, ['integer', 'number'], true) ? 'number' : (($s['format'] ?? '') === 'date' ? 'date' : 'text');

        return '<input type="'.$type.'" '.($t === 'number' ? 'step="any"' : '').' name="'.e($prefix.'['.$name.']').'" value="'.e($val).'" class="p-input h-9 w-full">';
    };
    $data = $result['data'] ?? $result;
    $list = is_array($data) && array_is_list($data) ? $data : null;
    $cols = $list ? collect($list)->take(20)->flatMap(fn ($r) => is_array($r) ? array_keys(array_filter($r, fn ($x) => ! is_array($x))) : [])->unique()->take(9)->values() : collect();
@endphp
@extends('portal.layout', ['title' => $o['method'].' '.$o['path'], 'breadcrumbs' => ['Marketing' => route('admin.mkt'), 'Toàn bộ API' => route('admin.mkt.api', ['area' => $o['area']]), $o['path'] => null], 'portal' => 'admin'])

{{-- chạy 1 API dịch vụ marketing — form sinh từ đặc tả (MarketingApiSpec::find) --}}
@section('content')
<div class="p-card p-4 mb-3">
    <p class="flex flex-wrap items-center gap-2"><span class="p-tag-blue">{{ $o['method'] }}</span><code class="text-[14px]">/api/v3/{{ $o['path'] }}</code><span class="p-tag-gray">{{ $o['area_label'] }}</span>
        @if($o['confirm'])<span class="p-tag-red">thay đổi dữ liệu thật — cần xác nhận</span>@endif</p>
    <p class="text-[13px] text-muted mt-2 leading-relaxed">{{ $o['summary'] }}</p>
</div>

<form method="{{ $o['method'] === 'GET' ? 'GET' : 'POST' }}" action="{{ $o['method'] === 'GET' ? route('admin.mkt.api.show', $o['id']) : route('admin.mkt.api.run', $o['id']) }}" class="p-card p-4 mb-3 space-y-3 text-[13px]">
    @if($o['method'] !== 'GET') @csrf @else <input type="hidden" name="run" value="1"> @endif
    @if($o['params'])
        <p class="font-semibold">Tham số</p>
        <div class="grid md:grid-cols-2 gap-3">
            @foreach($o['params'] as $p)
                <label class="block"><span class="font-medium">{{ $p['name'] }}</span>@if($p['required'])<span class="text-danger">*</span>@endif <span class="text-xs text-muted">{{ $p['in'] }} · {{ $p['schema']['type'] ?? 'string' }}</span>
                    {!! $input($p['name'], $p, 'p') !!}
                    @if($p['description'])<span class="block text-xs text-muted mt-0.5">{{ \Illuminate\Support\Str::limit($p['description'], 220) }}</span>@endif</label>
            @endforeach
        </div>
    @endif
    @if($o['body'])
        <p class="font-semibold pt-2">Body</p>
        <div class="grid md:grid-cols-2 gap-3">
            @foreach($o['body'] as $f)
                <label class="block"><span class="font-medium">{{ $f['name'] }}</span>@if($f['required'])<span class="text-danger">*</span>@endif <span class="text-xs text-muted">{{ $f['schema']['type'] ?? 'string' }}</span>
                    {!! $input($f['name'], $f, 'b') !!}
                    @if($f['description'])<span class="block text-xs text-muted mt-0.5">{{ \Illuminate\Support\Str::limit($f['description'], 220) }}</span>@endif</label>
            @endforeach
        </div>
    @endif
    @if($o['has_body'])
        <details @if($old('raw_body')) open @endif><summary class="cursor-pointer text-muted">Hoặc dán nguyên body JSON (thay cho các ô trên)</summary>
            <textarea name="raw_body" rows="6" class="p-input w-full py-2 mt-2 font-mono text-[12px]">{{ $old('raw_body') }}</textarea></details>
        @if($o['multipart'])<p class="text-xs text-muted">API này nhận tải file (multipart) — chưa hỗ trợ ở đây.</p>@endif
    @endif
    @if($o['confirm'])
        <label class="flex items-center gap-2 text-danger"><input type="checkbox" name="confirm" value="1"> Tôi hiểu thao tác này thay đổi dữ liệu thật trên dịch vụ marketing</label>
        @error('confirm')<p class="text-danger">{{ $message }}</p>@enderror
    @endif
    <div class="flex items-center gap-3"><button class="p-btn-primary">{{ $o['method'] === 'GET' ? 'Xem' : 'Chạy '.$o['method'] }}</button>
        @unless($client)<span class="text-danger">Chưa kết nối dịch vụ marketing — <a class="underline" href="{{ route('admin.mkt') }}">cách nối</a></span>@endunless</div>
</form>

@if($error)
    <div class="p-card p-4 mb-3 text-danger text-[13px]">{{ $error }}</div>
@elseif($result !== null)
    <div class="p-card mb-3">
        <div class="px-4 py-3 border-b border-line font-semibold flex items-center gap-2">Kết quả
            @if($list !== null)<span class="text-xs text-muted">{{ count($list) }} dòng</span>@endif
            @if(isset($result['meta']))<span class="text-xs text-muted">· meta: {{ \Illuminate\Support\Str::limit(json_encode($result['meta'], JSON_UNESCAPED_UNICODE), 160) }}</span>@endif</div>
        @if($list !== null && $cols->isNotEmpty())
            <div class="overflow-x-auto"><table class="p-table"><thead><tr>@foreach($cols as $c)<th>{{ $c }}</th>@endforeach</tr></thead><tbody>
            @foreach($list as $r)<tr>@foreach($cols as $c)@php $x = $r[$c] ?? null; @endphp<td>{{ is_bool($x) ? ($x ? 'true' : 'false') : \Illuminate\Support\Str::limit((string) $x, 70) }}</td>@endforeach</tr>@endforeach
            </tbody></table></div>
        @elseif(is_array($data) && ! $list)
            <div class="grid md:grid-cols-2 gap-x-6 px-4 py-3 text-[13px]">
                @foreach($data as $k => $x)<p class="flex justify-between gap-3 py-1 border-b border-line"><span class="text-muted">{{ $k }}</span><span class="text-right break-all">{{ is_array($x) ? \Illuminate\Support\Str::limit(json_encode($x, JSON_UNESCAPED_UNICODE), 120) : (is_bool($x) ? ($x ? 'true' : 'false') : $x) }}</span></p>@endforeach
            </div>
        @endif
        <details class="px-4 py-3 border-t border-line"><summary class="cursor-pointer text-muted text-[13px]">JSON đầy đủ</summary>
            <pre class="mt-2 text-[12px] overflow-x-auto max-h-[480px]">{{ json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>
    </div>
@endif
@endsection
