{{-- Nút thao tác của 1 bản ghi (action của Resource: xác nhận / hộp nhập lý do) — dùng ở trang chi tiết CRUD và trang viết tay (hồ sơ nhà bán hàng). Cần $res, $record, $portal --}}
    @foreach($res->actions() as $k => $a)
        @continue(isset($a['visible']) && ! ($a['visible'])($record))
        @if(!empty($a['prompt']))
            <div x-data="{ open: false }" class="inline">
                <button type="button" @click="open = true" class="{{ ($a[1] ?? '') === 'danger' ? 'p-btn-danger' : (($a[1] ?? '') === 'primary' ? 'p-btn-primary' : 'p-btn-default') }}">{{ $a[0] }}</button>
                <div x-show="open" x-cloak class="fixed inset-0 z-50 bg-black/40 grid place-items-center p-4 text-left">
                    <form method="POST" action="{{ route('portal.crud.action', [$portal, $res->key, $record->id, $k]) }}" class="p-card p-5 w-full max-w-md space-y-3" @click.outside="open = false">@csrf
                        <p class="font-semibold">{{ $a[0] }}</p>
                        @foreach($a['prompt'] as $pf)
                            <label class="p-label">{{ $pf[1] }}</label>
                            @php $dv = is_callable($pf['default'] ?? null) ? $pf['default']($record) : ''; @endphp
                            @if(($pf[2] ?? 'text') === 'textarea')<textarea name="{{ $pf[0] }}" rows="3" class="p-input h-auto py-2">{{ $dv }}</textarea>
                            @elseif(($pf[2] ?? 'text') === 'select')<select name="{{ $pf[0] }}" class="p-input">@foreach($pf['options'] ?? [] as $ov => $ol)<option value="{{ $ov }}" @selected((string) $dv === (string) $ov)>{{ $ol }}</option>@endforeach</select>
                            @else<input name="{{ $pf[0] }}" value="{{ $dv }}" class="p-input">@endif
                        @endforeach
                        <div class="flex justify-end gap-2"><button type="button" @click="open = false" class="p-btn-ghost">Huỷ</button><button class="p-btn-primary">Xác nhận</button></div>
                    </form>
                </div>
            </div>
        @else
            <form method="POST" action="{{ route('portal.crud.action', [$portal, $res->key, $record->id, $k]) }}" @if(!empty($a['confirm'])) onsubmit="return confirm(@js($a['confirm']))" @endif>@csrf
                <button class="{{ ($a[1] ?? '') === 'danger' ? 'p-btn-danger' : (($a[1] ?? '') === 'primary' ? 'p-btn-primary' : 'p-btn-default') }}">{{ $a[0] }}</button></form>
        @endif
    @endforeach
