{{-- trang quay về sau khi nối kênh trên dịch vụ marketing — báo tab Marketing gốc (BroadcastChannel / opener) tải lại danh sách kênh rồi đóng; không đóng được thì về tab Kênh kèm thông báo --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Nối kênh · Marketing</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #F5F8FC; color: #101828; }
        .box { max-width: 420px; margin: 16px; padding: 24px; border-radius: 16px; background: #fff; box-shadow: 0 8px 30px rgba(16,24,40,.08); text-align: center; }
        .ic { width: 44px; height: 44px; border-radius: 50%; display: inline-grid; place-items: center; font-size: 22px; margin-bottom: 8px; }
        .ok .ic { background: #ECFDF3; color: #16a34a; } .error .ic { background: #FEF3F2; color: #D92D20; }
        a { color: #1570EF; }
        @media (prefers-color-scheme: dark) { body { background: #0f1115; color: #e5e7eb; } .box { background: #171a21; box-shadow: none; } .ok .ic { background: rgba(22,163,74,.15); } .error .ic { background: rgba(217,45,32,.15); } a { color: #60a5fa; } }
    </style>
</head>
<body>
<div class="box {{ $type }}">
    <div class="ic">{{ $type === 'ok' ? '✓' : '!' }}</div>
    <p style="margin:0 0 6px;font-weight:600">{{ $msg }}</p>
    <p style="margin:0;font-size:13px;opacity:.7">Đang quay lại Marketing… <a href="{{ $back }}">Bấm đây nếu không tự chuyển</a></p>
</div>
<script>
(() => {
    const note = { m: @js($msg), t: @js($type === 'ok' ? 'ok' : 'error') };
    try { new BroadcastChannel('mkt-connect').postMessage(note); } catch (e) {}
    try { if (window.opener && window.opener !== window) window.opener.postMessage({ mktConnect: note }, location.origin); } catch (e) {}
    // tab do trang Marketing mở → đóng; không đóng được (mở tay / trình duyệt chặn) → về tab Kênh kèm thông báo
    try { if (window.opener) window.close(); } catch (e) {}
    setTimeout(() => { try { sessionStorage.setItem('mkt-toast', JSON.stringify(note)); } catch (e) {} location.replace(@js($back)); }, 600);
})();
</script>
</body>
</html>
