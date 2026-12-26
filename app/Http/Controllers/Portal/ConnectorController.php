<?php

namespace App\Http\Controllers\Portal;

use App\Connectors\Connectors;
use App\Http\Controllers\Controller;
use App\Models\{Connector, Store};
use App\Support\PerPage;
use Illuminate\Http\Request;

/** Kết nối: Marketing (social), Facebook / Instagram (Meta), kênh TikTok. Khoá lưu mã hoá, không hiện lại. */
class ConnectorController extends Controller
{
    public const TABS = ['overview' => 'Tổng quan', 'logs' => 'Nhật ký'];

    public function index(Request $request)
    {
        $q = Connector::with('store')->orderBy('store_id')->orderBy('provider');
        if (is_string($request->query('q')) && trim($request->query('q')) !== '') {
            $term = '%'.mb_strtolower(trim($request->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$term])->orWhereRaw('lower(cast(external_id as varchar)) like ?', [$term]));
        }
        $q->when($request->query('store_id') === 'platform', fn ($w) => $w->whereNull('store_id'))
            ->when(ctype_digit((string) $request->query('store_id')), fn ($w) => $w->where('store_id', $request->query('store_id')))
            ->when($request->query('provider'), fn ($w, $p) => $w->where('provider', $p))->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));

        return view('portal.connectors.index', ['portal' => 'admin', 'connectors' => $q->get(), 'drivers' => Connectors::enabled(), 'stores' => Store::orderBy('name')->pluck('name', 'id')]);
    }

    public function create(Request $request)
    {
        abort_unless(array_key_exists((string) $request->query('provider'), Connectors::enabled()), 404);

        return view('portal.connectors.create', ['portal' => 'admin', 'driver' => Connectors::driver((string) $request->query('provider')),
            'stores' => Store::orderBy('name')->pluck('name', 'id'), 'storeId' => $request->query('store_id')]);
    }

    public function store(Request $request)
    {
        abort_unless(array_key_exists((string) $request->input('provider'), Connectors::enabled()), 404);
        $driver = Connectors::driver((string) $request->input('provider'));
        $rules = ['provider' => 'required|string', 'name' => 'required|string|max:120', 'store_id' => 'nullable|exists:stores,id'];
        foreach ($driver->credentialFields() as $f) $rules['cred.'.$f['key']] = (! empty($f['required']) ? 'required' : 'nullable').'|string|max:2000'.(($f['type'] ?? '') === 'url' ? '|url' : '');
        $data = $request->validate($rules);
        $c = Connector::create(['store_id' => $data['store_id'] ?? null, 'provider' => $driver->key(), 'name' => $data['name'], 'credentials' => array_filter($data['cred'] ?? []),
            'settings' => [], 'status' => 'active', 'created_by' => auth()->id()]);
        $c->log('setup', 'Tạo kết nối '.$driver->label().' bởi '.auth()->user()->name);
        $msg = $this->runTest($c);

        return redirect(route('admin.connectors.show', $c))->with($msg[0] ? 'status' : 'warning', $msg[1]);
    }

    /** @return array{0: bool, 1: string} */
    private function runTest(Connector $c): array
    {
        try {
            $m = $c->driver()->test($c);
            $c->forceFill(['status' => $c->status === 'error' ? 'active' : $c->status, 'last_error' => null])->save();
            $c->log('test', $m);

            return [true, $m];
        } catch (\Throwable $e) {
            $c->forceFill(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            $c->log('test', $e->getMessage(), 'error');

            return [false, 'Chưa kết nối được: '.$e->getMessage()];
        }
    }

    public function show(Request $request, Connector $connector)
    {
        $driver = $connector->driver();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'overview';
        $data = ['portal' => 'admin', 'c' => $connector, 'driver' => $driver, 'tabs' => self::TABS, 'tab' => $tab, 'q' => $request->query(), 'error' => null, 'stores' => Store::orderBy('name')->pluck('name', 'id')];
        try {
            $data += $tab === 'logs'
                ? ['rows' => $connector->logs()->latest('id')->when($request->query('level'), fn ($w, $l) => $w->where('level', $l))->paginate(PerPage::get())->withQueryString()]
                : ['settingFields' => collect($driver->settingFields())->map(fn ($f) => ['options' => is_callable($f['options'] ?? null) ? ($f['options'])($connector) : ($f['options'] ?? null)] + $f)->all()];
        } catch (\Throwable $e) {
            $data['error'] = $e->getMessage();
        }

        return view('portal.connectors.show', $data);
    }

    public function update(Request $request, Connector $connector)
    {
        $driver = $connector->driver();
        $rules = ['name' => 'required|string|max:120', 'settings' => 'array'];
        foreach ($driver->credentialFields() as $f) $rules['cred.'.$f['key']] = 'nullable|string|max:2000'.(($f['type'] ?? '') === 'url' ? '|url' : '');
        foreach ($driver->settingFields() as $f) $rules['settings.'.$f['key']] = 'nullable|string|max:191';
        $rules['store_id'] = 'nullable|exists:stores,id';
        $data = $request->validate($rules);
        $creds = $connector->credentials ?? [];
        foreach ($data['cred'] ?? [] as $k => $v) if ($v !== null && $v !== '') $creds[$k] = $v; // ô khoá để trống = giữ nguyên
        $urlChanged = collect($driver->credentialFields())->contains(fn ($f) => ($f['type'] ?? '') === 'url' && ($creds[$f['key']] ?? null) !== $connector->cred($f['key']));
        if ($urlChanged) { // đổi URL thì token / secret cũ không đi theo sang máy chủ mới — phải nhập lại
            foreach ($driver->credentialFields() as $f) {
                if (! empty($f['secret']) && blank($data['cred'][$f['key']] ?? null)) unset($creds[$f['key']]);
            }
        }
        $settings = array_merge($connector->settings ?? [], array_map(fn ($v) => (string) $v, $data['settings'] ?? []));
        $connector->fill(['name' => $data['name'], 'credentials' => $creds, 'settings' => $settings]);
        $connector->store_id = $data['store_id'] ?? null;
        $connector->save();
        $connector->log('setup', 'Sửa cài đặt bởi '.auth()->user()->name);
        if (array_filter($data['cred'] ?? [])) {
            [$ok, $m] = $this->runTest($connector);

            return back()->with($ok ? 'status' : 'warning', 'Đã lưu. '.$m);
        }

        return back()->with('status', 'Đã lưu cài đặt.');
    }

    public function test(Connector $connector)
    {
        [$ok, $m] = $this->runTest($connector);

        return back()->with($ok ? 'status' : 'warning', $m);
    }

    public function sync(Request $request, Connector $connector)
    {
        $streams = $connector->driver()->streams();
        $what = $request->validate(['stream' => 'required|in:all,'.implode(',', array_keys($streams))])['stream'];
        $out = [];
        foreach ($what === 'all' ? array_diff(array_keys($streams), $connector->driver()->manualStreams()) : [$what] as $s) {
            $r = Connectors::run($connector->fresh(), $s);
            $out[] = $streams[$s].': '.(isset($r['error']) ? 'lỗi — '.$r['error'] : Connectors::summary($r).(isset($r['skipped']) && is_string($r['skipped']) ? ' ('.$r['skipped'].')' : ''));
        }

        return back()->with('status', implode(' · ', $out));
    }

    public function toggle(Connector $connector)
    {
        $connector->update(['status' => $connector->status === 'paused' ? 'active' : 'paused']);
        $connector->log('setup', ($connector->status === 'paused' ? 'Tạm dừng' : 'Chạy lại').' bởi '.auth()->user()->name);

        return back()->with('status', $connector->status === 'paused' ? 'Đã tạm dừng kết nối.' : 'Đã chạy lại kết nối.');
    }

    public function destroy(Connector $connector)
    {
        $connector->delete();

        return redirect(route('admin.connectors.index'))->with('status', 'Đã xoá kết nối '.$connector->name.'.');
    }
}
