# Marketing & Booking KOL

Hệ thống quản trị nội bộ, tách từ một nền tảng lớn hơn, chỉ gồm 2 mảng:

- **Marketing**: Content Hub (thu thập bài social theo thương hiệu), Marketing (nội dung, duyệt, lịch, chiến dịch, link, hộp thư, kênh), Báo cáo Facebook / Instagram / TikTok, Media.
- **Booking KOL TikTok**: KOC, tìm KOC, deal, lời mời, mẫu, hội thoại, hiệu quả & Ads, SP affiliate, đối tác, gói deal, shop, danh bạ KOL.

Kèm phần nền: tài khoản, vai trò & phân quyền, công ty (key API mã hoá), gian hàng, thương hiệu, sản phẩm, kết nối, nhật ký hoạt động.

Laravel 13 · PHP ≥ 8.3 · PostgreSQL · Blade + Alpine + Tailwind 4 (Vite). Bản này **không kèm dữ liệu, key hay token**.

## Cài đặt

Cần PHP 8.3+ (pdo_pgsql, gd, intl, zip, mbstring), Composer, Node 20+, PostgreSQL.

```bash
composer install
npm install && npm run build
cp .env.example .env            # điền DB_*, APP_URL, SITE_*, ADMIN_EMAIL, ADMIN_PASSWORD
php artisan key:generate        # giữ kỹ APP_KEY: mất là không giải mã được key / token đã lưu
php artisan migrate --seed      # tạo bảng, vai trò, công ty gốc, 1 tài khoản quản trị
php artisan storage:link        # khi lưu file trên đĩa máy
```

Vào `APP_URL/admin`. Lần đăng nhập đầu hệ thống bắt đổi mật khẩu.

Chạy thật cần thêm 2 tiến trình nền (thiếu thì không đồng bộ):

```bash
php artisan queue:work --tries=1 --timeout=900
* * * * * php artisan schedule:run     # cron mỗi phút
```

Đổi `.env` ở production thì chạy lại `php artisan config:cache`. Đứng sau proxy (Caddy, Nginx, Cloudflare): đặt `TRUSTED_PROXIES`.

### Cài trong thư mục con (vd `https://domain/v2`)

Đặt trong `.env`: `APP_URL=https://domain/v2`, `SESSION_PATH=/v2`, `SESSION_COOKIE=<tên riêng>`, `SITE_LOGO` / `SITE_FAVICON` kèm `/v2`. Build bằng `ASSET_URL=/v2 npm run build`.
Web server cắt `/v2` khi tìm file tĩnh, và gửi `SCRIPT_NAME=/v2/index.php` cho PHP-FPM.

Chung tên miền với app khác mà chỉ lấy `/admin`: `APP_URL=https://domain`, `ASSET_URL=https://domain/v2` (file tĩnh + file tải lên phục vụ ở `/v2`),
`SESSION_PATH=/admin`. Web server đưa `/admin`, `/admin/*` vào `public/index.php` của app này. `/webhooks/*` khi đó thuộc app kia: webhook dùng `/v2/webhooks/…`.
Callback TikTok là `/admin/connectors/tiktok-social/callback/` nên app này tự nhận; khai đúng link đó làm redirect URL trên app TikTok.

## Khai báo dịch vụ

| Việc | Làm ở đâu |
|---|---|
| Dịch vụ marketing (Marketing, Content Hub) | Hệ thống › Kết Nối › khai `MARKETING_API_URL` trong `.env`, thêm Marketing (social), dán token API; Content Hub › Cài đặt: chọn project, thêm brand + hashtag |
| Facebook Page / Instagram | Kết Nối › Facebook Page, token có quyền đọc Page |
| Kênh TikTok | Kết Nối › Kênh TikTok, App ID + Secret, rồi thêm từng kênh |
| Soạn nháp AI (OpenAI / Anthropic) | Dữ liệu chung › Công Ty › Cấu hình › API key (công ty con dùng key công ty mẹ khi để trống) |

## Booking KOL TikTok

1. Tạo app trên TikTok Shop Partner Center (nhóm quyền Affiliate Seller), uỷ quyền shop để có access / refresh token. Việc uỷ quyền làm ở Partner Center, hệ thống này không có màn OAuth cho TikTok Shop.
2. Booking KOL › **Khai Báo Shop**: tạo shop với đúng `shop_id` TikTok.
3. Trên server, nạp khoá qua stdin (lưu mã hoá, không in giá trị):

   ```bash
   php artisan opg:kol-secrets-import < shops.json   # xong thì xoá shops.json
   ```

   ```json
   {"shops":[{"shop_id":"…","app_key":"…","app_secret":"…","service_id":"…","shop_cipher":"…",
     "tokens":{"accessToken":"…","accessExpiresAt":0,"refreshToken":"…","refreshExpiresAt":0},
     "ads_token":"","ads_app_id":"","ads_app_secret":""}]}
   ```

   `accessExpiresAt`, `refreshExpiresAt` là giây Unix.
4. Booking KOL › Shop TikTok: kiểm tra quyền app. Rồi bật chạy thật: `php artisan opg:kol-live {id}` (tắt: thêm `--off`).
5. Đăng ký webhook ở cùng màn. Địa chỉ nhận: `APP_URL/webhooks/kol-tiktok` (https công khai).

> **Một shop chỉ được chạy thật ở MỘT hệ thống.** Token TikTok đổi mới sau mỗi lần làm mới; hai nơi cùng giữ một token sẽ làm nhau mất kết nối. Nếu shop đang chạy ở hệ khác, tắt bên đó trước.

## Lịch chạy (`routes/console.php`)

| Lệnh | Nhịp |
|---|---|
| `opg:hub-tick` crawl Content Hub theo lịch | 10 phút |
| `opg:kol-sync messages · samples · tokens` | 30 phút |
| `opg:kol-sync products · samples_terminal · promotion · orders · ads` | hằng ngày 03:00–08:00 |
| `opg:connectors-sync social` số liệu Facebook / Instagram / TikTok | hằng ngày 06:15, 06:45 |
| `opg:marketing-spec` đặc tả API dịch vụ marketing (cần Node), dọn nhật ký | hằng ngày |

## Cấu trúc

- `app/Http/Controllers/Portal`: màn viết riêng (Kol*, Content*, Marketing*…). `app/Portal/Resources`: màn danh sách + form khai báo (khai ở `Registry`, menu ở `Menu`).
- `app/Support/{Kol,Hub,Marketing,Social}`: nghiệp vụ và gọi API ngoài. `app/Connectors`: các loại kết nối.
- `app/Auth/Permissions.php`: danh mục quyền, vai trò mặc định, route nào cần quyền gì (route chưa khai → chỉ quản trị cấp cao).
- `app/Support/Audit.php`: nhật ký hoạt động; model gắn trait `Audited` tự ghi thay đổi.
- `config/opg.php` nhận diện + giới hạn gọi API; `config/hub.php` bộ lọc bài và hashtag (danh sách từ khoá mặc định thiên về thời trang, sửa theo ngành).
