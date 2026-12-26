<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\{KolImport, Xlsx};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Admin: nhập Danh Bạ KOL từ CSV / XLSX — Kiểm tra (xem trước từng dòng, lỗi) → Ghi dòng hợp lệ (upsert theo nền tảng + kênh) */
class KolImportController extends Controller
{
    public function create()
    {
        return view('portal.admin.kol-import', ['columns' => KolImport::COLUMNS, 'required' => KolImport::REQUIRED]);
    }

    public function preview(Request $request)
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:xlsx,csv,txt']);
        $f = $request->file('file');
        try {
            $parsed = KolImport::parse($f->getRealPath(), $f->getClientOriginalName());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $token = Str::random(24);
        Cache::put('kol-import:'.$token, $parsed + ['file' => $f->getClientOriginalName(), 'user_id' => $request->user()->id], now()->addHour());

        return redirect()->route('admin.kol-import', ['t' => $token]);
    }

    public function show(Request $request)
    {
        $parsed = ($t = $request->query('t')) ? Cache::get('kol-import:'.$t) : null;
        if (! $parsed || $parsed['user_id'] !== $request->user()->id) return $this->create();

        return view('portal.admin.kol-import-preview', ['p' => $parsed, 'token' => $t, 'columns' => KolImport::COLUMNS, 'onlyErrors' => $request->boolean('errors')]);
    }

    public function write(Request $request, string $token)
    {
        $parsed = Cache::pull('kol-import:'.$token);
        if (! $parsed || $parsed['user_id'] !== $request->user()->id) return redirect()->route('admin.kol-import')->withErrors(['file' => 'Bản kiểm tra đã hết hạn — tải file lên lại.']);
        $st = KolImport::write($parsed['rows'], $request->user(), $parsed['file']);

        return redirect()->route('portal.crud.index', ['admin', 'kol-directory'])
            ->with('status', "Đã nhập {$parsed['file']}: thêm {$st['created']}, cập nhật {$st['updated']}, bỏ qua {$st['skipped']} dòng lỗi.");
    }

    /** File mẫu: ?format=csv cho CSV (UTF-8 BOM), mặc định XLSX */
    public function template(Request $request)
    {
        $head = array_map(fn ($names) => KolImport::title($names[0]), array_values(KolImport::COLUMNS));
        if ($request->query('format') === 'csv') {
            $fh = fopen('php://temp', 'w+');
            fwrite($fh, "\xEF\xBB\xBF");
            fputcsv($fh, $head, ',', '"', '');
            fputcsv($fh, KolImport::SAMPLE, ',', '"', '');
            rewind($fh);

            return response(stream_get_contents($fh), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="mau-danh-ba-kol.csv"']);
        }

        return response()->download(Xlsx::make([$head, KolImport::SAMPLE]), 'mau-danh-ba-kol.xlsx')->deleteFileAfterSend();
    }
}
