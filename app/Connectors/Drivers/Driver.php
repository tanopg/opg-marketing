<?php

namespace App\Connectors\Drivers;

use App\Models\Connector;

/**
 * Driver 1 loại kết nối . Khai báo kiểu xác thực, ô khoá, ô cài đặt, các luồng đồng bộ — màn Kết nối dựng form từ đây
 * (kiểu manifest của Saleor / Medusa provider). Thêm hệ thống mới = thêm driver, không đổi lõi.
 */
abstract class Driver
{
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function description(): string;

    /** erp | marketplace */
    abstract public function group(): string;

    /** keys = shop nhập khoá; oauth = shop bấm uỷ quyền bằng app của sàn */
    public function auth(): string { return 'keys'; }

    /** App key cấp sàn đã có chưa (driver OAuth) */
    public function available(): bool { return true; }

    /** @return list<array{key:string, label:string, type?:string, secret?:bool, help?:string, required?:bool}> */
    public function credentialFields(): array { return []; }

    /** @return list<array{key:string, label:string, options?:array|callable, default?:mixed, help?:string, type?:string}> */
    public function settingFields(): array { return []; }

    /** Luồng đồng bộ: key => nhãn */
    public function streams(): array { return []; }

    /** Luồng chỉ chạy khi bấm riêng, không nằm trong nút "Tất cả" (ghi lên hệ thống ngoài / lượt dài) */
    public function manualStreams(): array { return []; }

    /** Gọi thử → câu báo thành công; lỗi thì ném exception */
    abstract public function test(Connector $c): string;

    /** Chạy 1 luồng → thống kê */
    abstract public function sync(Connector $c, string $stream): array;

    /** Màu nhãn */
    public function color(): string { return 'p-tag-blue'; }
}
