@php $st = ['active' => ['p-tag-green', 'Đang chạy'], 'paused' => ['p-tag-gray', 'Tạm dừng'], 'error' => ['p-tag-red', 'Lỗi']][$c->status] ?? ['p-tag-gray', $c->status]; @endphp
<span class="{{ $st[0] }}">{{ $st[1] }}</span>
