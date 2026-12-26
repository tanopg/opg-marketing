<?php

use App\Http\Controllers\Portal\{AuthController, CompanySettingsController, ConnectorController, ContentHubController, CrudController,
    DashboardController, KolImportController, KolTiktokActionController, KolTiktokController, MarketingApiController, MarketingController, MediaController,
    SavedSearchController, TikTokSocialController};
use Illuminate\Support\Facades\Route;

/*
 * Cổng quản trị (/admin). Tham số {portal} luôn là "admin" — giữ lại vì khung màn CRUD (App\Portal) sinh link theo cổng.
 * Quyền: màn CRUD theo Permissions::ADMIN_RESOURCES (Registry kiểm), route khác theo Permissions::ADMIN_ROUTES (middleware admin.can).
 */
$portals = 'admin';

Route::get('/{portal}/login', [AuthController::class, 'form'])->where('portal', $portals)->name('portal.login');
Route::post('/{portal}/login', [AuthController::class, 'login'])->where('portal', $portals)->middleware('throttle:10,1');
Route::post('/{portal}/logout', [AuthController::class, 'logout'])->where('portal', $portals)->name('portal.logout');

// Đổi mật khẩu: không qua portal:admin vì tài khoản đang bị bắt đổi mật khẩu phải vào được
Route::middleware('auth')->group(function () use ($portals) {
    Route::get('/{portal}/password', [AuthController::class, 'passwordForm'])->where('portal', $portals)->name('portal.password');
    Route::post('/{portal}/password', [AuthController::class, 'updatePassword'])->where('portal', $portals)->middleware('throttle:10,1')->name('portal.password.update');
});

$admin = ['auth', 'portal:admin', 'admin.can'];

Route::get('/admin', DashboardController::class)->middleware($admin)->name('admin.dashboard');
Route::get('/admin/t/{table}/facet', [CrudController::class, 'tableFacet'])->middleware($admin)->name('admin.table.facet'); // lọc cột của danh sách viết riêng

Route::prefix('{portal}')->where(['portal' => $portals])->middleware(['auth', 'portal:admin'])->group(function () {
    Route::post('/notifications/read', [AuthController::class, 'readNotifications'])->name('portal.notifications.read');
    Route::get('/notifications', [AuthController::class, 'notifications'])->name('portal.notifications');
    Route::get('/notifications/{id}', [AuthController::class, 'openNotification'])->where('id', '[0-9a-f-]{36}')->name('portal.notifications.open');
    Route::post('/notifications/{id}/toggle', [AuthController::class, 'toggleNotification'])->where('id', '[0-9a-f-]{36}')->name('portal.notifications.toggle');
    Route::delete('/notifications/{id}', [AuthController::class, 'deleteNotification'])->where('id', '[0-9a-f-]{36}|read')->name('portal.notifications.delete');

    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->middleware('throttle:60,1')->name('portal.saved-searches.store');
    Route::delete('/saved-searches/{search}', [SavedSearchController::class, 'destroy'])->whereNumber('search')->name('portal.saved-searches.destroy');

    Route::controller(CrudController::class)->group(function () {
        Route::get('/m/{resource}', 'index')->name('portal.crud.index');
        Route::get('/m/{resource}/create', 'create')->name('portal.crud.create');
        Route::get('/m/{resource}/export', 'export')->name('portal.crud.export');
        Route::get('/m/{resource}/facet', 'facet')->name('portal.crud.facet');
        Route::get('/m/{resource}/{id}', 'show')->whereNumber('id')->name('portal.crud.show');
        Route::post('/m/{resource}', 'store')->name('portal.crud.store');
        Route::get('/m/{resource}/{id}/edit', 'edit')->whereNumber('id')->name('portal.crud.edit');
        Route::put('/m/{resource}/{id}', 'update')->whereNumber('id')->name('portal.crud.update');
        Route::delete('/m/{resource}/{id}', 'destroy')->whereNumber('id')->name('portal.crud.destroy');
        Route::post('/m/{resource}/{id}/{action}', 'action')->whereNumber('id')->name('portal.crud.action');
        Route::post('/m/{resource}/do/{action}', 'bulk')->name('portal.crud.bulk');
        Route::post('/m/{resource}/selected/{action}', 'selected')->name('portal.crud.selected');
    });
});

// Công ty: API key riêng (mã hoá) + AI soạn tin
Route::prefix('admin/companies/{company}')->name('admin.')->middleware($admin)->controller(CompanySettingsController::class)->group(function () {
    Route::get('/settings', 'show')->name('company-settings');
    Route::post('/settings', 'save')->name('company-settings.save');
    Route::post('/api-keys', 'apiKey')->middleware('throttle:20,1')->name('company-api-key');
});

// Kết nối: Marketing (social), Facebook / Instagram (Meta), kênh TikTok
Route::prefix('admin/connectors')->name('admin.connectors.')->middleware($admin)->controller(ConnectorController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{connector}', 'show')->whereNumber('connector')->name('show');
    Route::put('/{connector}', 'update')->name('update');
    Route::post('/{connector}/test', 'test')->name('test');
    Route::post('/{connector}/sync', 'sync')->name('sync');
    Route::post('/{connector}/toggle', 'toggle')->name('toggle');
    Route::delete('/{connector}', 'destroy')->name('destroy');
});
// Kênh TikTok (Accounts API): thêm / bỏ kênh; callback khai trên app TikTok phải kết thúc "/", nằm trong /admin để nhận được cookie phiên khi SESSION_PATH=/admin
Route::prefix('admin/connectors/{connector}/tiktok')->name('admin.connectors.tiktok.')->middleware($admin)->controller(TikTokSocialController::class)->group(function () {
    Route::get('/add', 'authorize')->name('add');
    Route::delete('/{openId}', 'remove')->name('remove');
});
Route::get('/admin/connectors/tiktok-social/callback', [TikTokSocialController::class, 'callback'])->middleware('auth')->name('connectors.tiktok-social.callback');

Route::prefix('admin/kol-import')->name('admin.kol-import')->middleware($admin)->controller(KolImportController::class)->group(function () {
    Route::get('/', 'show');
    Route::post('/', 'preview')->name('.preview');
    Route::get('/template', 'template')->name('.template');
    Route::post('/{token}/write', 'write')->where('token', '[A-Za-z0-9]{24}')->name('.write');
});
// Media — toàn bộ file trên kho lưu trữ
Route::prefix('admin/media')->name('admin.media')->middleware($admin)->controller(MediaController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/upload', 'upload')->name('.upload');
    Route::post('/delete', 'delete')->name('.delete');
});
// Booking KOL (TikTok Shop Affiliate): xem dữ liệu + thao tác thật lên TikTok
Route::prefix('admin/kol-tiktok')->name('admin.kolb')->middleware($admin)->controller(KolTiktokController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/creators', 'creators')->name('.creators');
    Route::get('/creators/{creator}', 'creator')->name('.creator');
    Route::get('/deals', 'deals')->name('.deals');
    Route::get('/deals/{deal}', 'deal')->name('.deal');
    Route::get('/invitations', 'invitations')->name('.invitations');
    Route::get('/samples', 'samples')->name('.samples');
    Route::get('/inbox', 'inbox')->name('.inbox');
    Route::get('/performance', 'performance')->name('.performance');
    Route::get('/products', 'products')->name('.products');
    Route::get('/partners', 'partners')->name('.partners');
    Route::get('/packages', 'packages')->name('.packages');
    Route::get('/shops', 'shops')->name('.shops');
});
Route::prefix('admin/kol-tiktok')->name('admin.kolb')->middleware($admin)->controller(KolTiktokActionController::class)->group(function () {
    Route::get('/find', 'find')->middleware('throttle:30,1')->name('.find');
    Route::post('/find/save', 'saveFound')->name('.find.save');
    Route::post('/shops/{shop}/settings', 'settings')->name('.settings');
    Route::post('/shops/{shop}/scopes', 'scopes')->middleware('throttle:10,1')->name('.scopes');
    Route::post('/shops/{shop}/sync', 'sync')->middleware('throttle:20,1')->name('.sync');
    Route::post('/shops/{shop}/webhooks', 'webhooks')->middleware('throttle:5,1')->name('.webhooks');
    Route::post('/creators/{creator}/eligibility', 'eligibility')->middleware('throttle:20,1')->name('.eligibility');
    Route::post('/creators/{creator}/message', 'message')->middleware('throttle:30,1')->name('.message');
    Route::post('/creators/{creator}/invite', 'invite')->middleware('throttle:20,1')->name('.invite');
    Route::post('/creators/{creator}/assign', 'assign')->name('.assign');
    Route::post('/creators/{creator}/deals', 'createDeal')->name('.deals.create');
    Route::post('/conversations/{conversation}/send', 'send')->middleware('throttle:60,1')->name('.send');
    Route::post('/conversations/{conversation}/draft', 'draft')->middleware('throttle:20,1')->name('.draft');
    Route::post('/conversations/{conversation}/read', 'read')->name('.read');
    Route::post('/conversations/{conversation}/status', 'status')->name('.status');
    Route::post('/samples/{sample}/review', 'review')->middleware('throttle:60,1')->name('.review');
    Route::post('/invitations/{invitation}/reconcile', 'reconcile')->name('.reconcile');
    Route::post('/invitations/{invitation}/remove', 'removeInvitation')->name('.invitation.remove');
    Route::post('/deals/{deal}', 'updateDeal')->name('.deals.update');
    Route::post('/deals/{deal}/files', 'uploadFile')->name('.files.store');
    Route::get('/files/{file}', 'downloadFile')->name('.files.show');
    Route::post('/files/{file}/delete', 'deleteFile')->name('.files.delete');
    Route::post('/proposals/{proposal}/decide', 'decide')->name('.proposals.decide');
    Route::post('/products/{product}', 'product')->name('.products.update');
    Route::post('/partners/{partner?}', 'savePartner')->name('.partners.save');
    Route::post('/partners/{partner}/delete', 'deletePartner')->name('.partners.delete');
    Route::post('/groups/{group?}', 'saveGroup')->name('.groups.save');
    Route::post('/groups/{group}/delete', 'deleteGroup')->name('.groups.delete');
});
// Content Hub — bài social về brand, crawl qua social listening
Route::prefix('admin/marketing/content-hub')->name('admin.hub')->middleware($admin)->controller(ContentHubController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/listening/{view?}', 'listening')->middleware('throttle:60,1')->name('.listening');
    Route::get('/saved', 'saved')->name('.saved');
    Route::get('/analytics', 'analytics')->name('.analytics');
    Route::post('/posts/{post}/save', 'toggleSave')->name('.save');
    Route::post('/posts/{post}/hide', 'hide')->name('.hide');
    Route::get('/settings', 'settings')->name('.settings');
    Route::post('/settings', 'saveSettings')->name('.settings.save');
    Route::post('/brands/{brand?}', 'saveBrand')->name('.brand');
    Route::post('/sync', 'sync')->middleware('throttle:10,1')->name('.sync');
    Route::get('/runs/{run}', 'run')->name('.run');
    Route::post('/refilter', 'refilter')->name('.refilter');
    Route::post('/images', 'images')->name('.images');
});
// Marketing — số liệu marketing của tổ chức trên dịch vụ marketing + đẩy SP thành bài nháp / link theo dõi
Route::prefix('admin')->name('admin.')->middleware($admin)->controller(MarketingController::class)->group(function () {
    Route::get('/marketing/social', 'index')->name('mkt');
    // module Marketing đầy đủ — đọc JSON cho ngăn kéo (x) + mọi thao tác ghi (do), có nhật ký
    Route::get('/marketing/social/x/{what}', 'fetch')->middleware('throttle:240,1')->name('mkt.x');
    Route::post('/marketing/social/do/{action}', 'act')->middleware('throttle:120,1')->name('mkt.do');
    Route::get('/marketing/social/open', 'open')->middleware('throttle:600,1')->name('mkt.open'); // chuyển tiếp trang / ảnh của dịch vụ
    Route::get('/marketing/social/connected', 'connected')->middleware('throttle:30,1')->name('mkt.connected'); // quay về sau khi nối kênh
});
// mọi API dịch vụ marketing đã mở (sinh từ đặc tả OpenAPI)
Route::prefix('admin')->name('admin.')->middleware($admin)->controller(MarketingApiController::class)->group(function () {
    Route::get('/marketing/social/api', 'index')->name('mkt.api');
    Route::get('/marketing/social/api/{op}', 'show')->middleware('throttle:60,1')->name('mkt.api.show');
    Route::post('/marketing/social/api/{op}', 'run')->middleware('throttle:30,1')->name('mkt.api.run');
});
