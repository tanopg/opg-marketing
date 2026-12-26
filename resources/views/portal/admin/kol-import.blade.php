@extends('portal.layout', ['title' => 'Nhập Danh Bạ KOL', 'breadcrumbs' => ['Danh Bạ KOL' => route('portal.crud.index', ['admin', 'kol-directory']), 'Nhập từ file' => null], 'portal' => 'admin'])

@section('actions')
    <a href="{{ route('admin.kol-import.template') }}" class="p-btn-default">Tải file mẫu (.xlsx)</a>
    <a href="{{ route('admin.kol-import.template', ['format' => 'csv']) }}" class="p-btn-default">File mẫu .csv</a>
@endsection

@section('content')
<div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_380px] items-start">
    <form method="POST" action="{{ route('admin.kol-import.preview') }}" enctype="multipart/form-data" class="p-card p-5 space-y-4">@csrf
        <div><label class="p-label">File (.xlsx / .csv, dòng 1 là tiêu đề, tối đa 5.000 dòng)</label><input type="file" name="file" accept=".xlsx,.csv" class="p-input py-1.5" required></div>
        <p class="text-[13px] text-muted">Mỗi dòng = 1 KOL + 1 kênh. Kênh đã có trong danh bạ (cùng nền tảng + tên kênh) thì <b>cập nhật</b>, chưa có thì <b>thêm mới</b> (nguồn "Nhập từ file").
            Bấm <b>Kiểm tra</b> để xem trước từng dòng và lỗi, chưa ghi gì.</p>
        <div class="flex justify-end"><button class="p-btn-primary">Kiểm tra</button></div>
    </form>
    <div class="p-section">
        <div class="p-section-head"><p class="p-section-title">Chỉ nhập KOL đã đồng ý</p></div>
        <div class="px-5 py-4 text-[13px] space-y-2">
            <p>Cột <b>Ngày đồng ý</b> và <b>Hình thức đồng ý</b> bắt buộc — dòng thiếu bị loại. Không nhập dữ liệu chép / cào từ website, sàn KOL khác (vd mykol.vn): vi phạm điều khoản của họ và Nghị định 13/2023 về dữ liệu cá nhân.</p>
            <p>Cột bắt buộc: {{ collect($required)->map(fn ($k) => \App\Support\KolImport::title($columns[$k][0]))->implode(', ') }}.</p>
            <p class="text-muted">Tất cả cột: {{ collect($columns)->map(fn ($n) => \App\Support\KolImport::title($n[0]))->implode(' · ') }}</p>
            <p class="text-muted">Nền tảng: TikTok / Facebook / YouTube / Instagram / Shopee / Khác. Follower nhận 12000, 12k, 1.2m. Ngày dạng dd/mm/yyyy. Ngách cách nhau dấu phẩy.</p>
        </div>
    </div>
</div>
@endsection
