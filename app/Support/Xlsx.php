<?php

namespace App\Support;

use ZipArchive;

/** Ghi .xlsx tối giản (1 sheet, chuỗi inline, số) bằng ZipArchive — đủ cho file chi trả / bảng kê; tự viết, không thêm thư viện */
class Xlsx
{
    public static function make(array $rows, string $sheet = 'Sheet1'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.htmlspecialchars(mb_substr($sheet, 0, 31), ENT_XML1).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $xml = '';
        foreach (array_values($rows) as $r => $row) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $v) {
                $ref = self::col($c).($r + 1);
                $xml .= is_int($v) || is_float($v)
                    ? '<c r="'.$ref.'"><v>'.$v.'</v></c>'
                    : '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /**
     * Đọc sheet đầu của .xlsx hoặc .csv thành mảng dòng (mỗi dòng: mảng giá trị theo cột, rỗng → ''). Bỏ dòng trống.
     * xlsx: shared / inline strings, số; ô ngày (số serial) giữ nguyên số — dùng toDate() để đổi.
     */
    public static function read(string $path, ?string $ext = null): array
    {
        $ext = strtolower($ext ?? pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'csv' || $ext === 'txt') return self::readCsv($path);
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new \InvalidArgumentException('File không phải Excel (.xlsx) hợp lệ.');
        $shared = [];
        if (($ss = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $x = simplexml_load_string($ss, \SimpleXMLElement::class, LIBXML_NONET);
            foreach ($x->si as $si) {
                $t = isset($si->t) ? (string) $si->t : '';
                foreach ($si->r ?? [] as $r) $t .= (string) $r->t;
                $shared[] = $t;
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) throw new \InvalidArgumentException('Không tìm thấy sheet đầu tiên trong file.');
        $x = simplexml_load_string($sheet, \SimpleXMLElement::class, LIBXML_NONET);
        $rows = [];
        foreach ($x->sheetData->row as $row) {
            $out = [];
            foreach ($row->c as $c) {
                $idx = self::colIndex(preg_replace('/\d+/', '', (string) $c['r']));
                $t = (string) $c['t'];
                $v = match ($t) {
                    's' => $shared[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    'b' => (string) $c->v === '1' ? '1' : '0',
                    default => (string) $c->v,
                };
                $out[$idx] = trim($v);
            }
            if (! $out || implode('', $out) === '') continue;
            $max = max(array_keys($out));
            $rows[] = array_map(fn ($i) => $out[$i] ?? '', range(0, $max));
        }

        return $rows;
    }

    private static function readCsv(string $path): array
    {
        $rows = [];
        $fh = fopen($path, 'r');
        if (fread($fh, 3) !== "\xEF\xBB\xBF") rewind($fh); // bỏ BOM UTF-8 (Excel lưu CSV)
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $r = array_map(fn ($v) => trim((string) $v), $r);
            if (implode('', $r) !== '') $rows[] = $r;
        }
        fclose($fh);

        return $rows;
    }

    private static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) $n = $n * 26 + (ord($ch) - 64);

        return $n - 1;
    }

    /** Ô ngày: số serial Excel hoặc chuỗi d/m/Y, Y-m-d → Carbon | null */
    public static function toDate(?string $v): ?\Illuminate\Support\Carbon
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        if (is_numeric($v)) return \Illuminate\Support\Carbon::parse(\Illuminate\Support\Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round((float) $v * 86400))->format('Y-m-d H:i:s')); // serial theo lịch, không múi giờ
        foreach (['d/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $f) {
            try { $d = \Illuminate\Support\Carbon::createFromFormat($f, $v); if ($d && $d->format($f) === $v) return str_contains($f, 'H') ? $d : $d->startOfDay(); } catch (\Throwable) {}
        }

        return null;
    }

    /** Header dòng đầu → map tên cột chuẩn hoá (thường, bỏ dấu cách thừa) => chỉ số */
    public static function header(array $row): array
    {
        $out = [];
        foreach ($row as $i => $h) $out[mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $h)))] = $i;

        return $out;
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26).$s;

        return $s;
    }
}
