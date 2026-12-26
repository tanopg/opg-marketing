<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Jobs\KolSyncJob;
use App\Models\Kol\{KolConversation, KolCreator, KolDeal, KolDealFile, KolGroup, KolInvitation, KolPartner, KolProduct, KolProposal, KolSample, KolShop};
use App\Support\Audit;
use App\Support\Kol\{KolActions, KolApi, KolApiException, KolRules, KolSync};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Booking KOL bước 2 : thao tác trên các màn Booking KOL (Quản trị: quyền aff.platform.manage; Seller: khu vực Creator mức sửa,
 * chỉ shop trong phạm vi). Ghi lên TikTok qua KolActions (chỉ shop đang chạy thật); deal / file hợp đồng / đối tác / nhóm / cấu hình là dữ liệu
 * hệ thống. Mọi thao tác có hộp xác nhận ở giao diện và ghi nhật ký (model Audited + Audit::log).
 */
class KolTiktokActionController extends Controller
{
    use KolScoped;

    private function done(string $msg)
    {
        return back()->with('status', $msg);
    }

    /** Chạy thao tác, lỗi nghiệp vụ / TikTok → thông báo đỏ */
    private function attempt(callable $fn, string $ok)
    {
        try {
            $r = $fn();
            if ($r instanceof \Symfony\Component\HttpFoundation\Response) return $r;

            return $this->done(is_string($r) && $r !== '' ? $r : $ok);
        } catch (InvalidArgumentException|KolApiException $e) {
            return back()->withInput()->with('error', $e instanceof KolApiException ? $e->userMessage : $e->getMessage());
        }
    }

    private function shopOf(int $id, bool $write = true): KolShop
    {
        return KolShop::findOrFail($id);
    }

    // ---------------------------------------------------------------- shop & cài đặt

    public function settings(Request $r, KolShop $shop)
    {
        $this->shopOf($shop->id);
        $d = $r->validate(['usd_vnd_rate' => 'nullable|integer|min:1000|max:100000', 'deal_policy' => 'nullable|string|max:5000', 'sensitive_words' => 'nullable|string|max:3000',
            'contact_email' => 'nullable|email|max:120', 'contact_phone' => 'nullable|string|max:30', 'guardrails' => 'array', 'guardrails.*' => 'nullable|integer|min:0|max:100000',
            'scoring' => 'array', 'scoring.*' => 'nullable|integer|min:0|max:100']);
        $shop->update(['usd_vnd_rate' => $d['usd_vnd_rate'] ?? null, 'deal_policy' => $d['deal_policy'] ?? null,
            'sensitive_words' => array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) ($d['sensitive_words'] ?? ''))))),
            'seller_contact' => array_filter(['email' => $d['contact_email'] ?? null, 'phone_number' => $d['contact_phone'] ?? null]),
            'guardrails' => array_intersect_key(array_map('intval', array_filter((array) ($d['guardrails'] ?? []), 'is_numeric')), KolRules::GUARDRAILS) ?: null,
            'scoring' => array_intersect_key(array_map('intval', array_filter((array) ($d['scoring'] ?? []), 'is_numeric')), KolRules::SCORING) ?: null]);

        return $this->done('Đã lưu cài đặt Booking KOL của '.$shop->label());
    }

    public function scopes(KolShop $shop)
    {
        $this->shopOf($shop->id);
        $res = KolApi::checkScopes($shop);
        Audit::log('Booking KOL: kiểm tra quyền app TikTok của '.$shop->label(), $shop, props: $res);

        return $this->done('Kiểm tra quyền: '.collect($res)->map(fn ($v, $k) => (KolApi::SCOPE_LABELS[$k] ?? $k).' '.['ok' => 'được', 'missing' => 'thiếu quyền', 'error' => 'lỗi'][$v])->join(' · '));
    }

    public function sync(Request $r, KolShop $shop)
    {
        $this->shopOf($shop->id);
        $task = (string) $r->input('task');
        abort_unless(isset(KolSync::TASKS[$task]) && $task !== 'tokens', 422);
        if (! $shop->hasCredentials()) return back()->with('error', 'Shop chưa có khoá / token TikTok');
        KolSyncJob::dispatch($shop->id, $task, ! $shop->live);
        Audit::log('Booking KOL: đồng bộ ngay "'.KolSync::TASKS[$task].'" cho '.$shop->label(), $shop);

        return $this->done('Đã xếp đồng bộ "'.KolSync::TASKS[$task].'" — kết quả hiện ở Shop & nhật ký sau ít phút');
    }

    public function webhooks(KolShop $shop)
    {

        return $this->attempt(function () use ($shop) {
            if (! $shop->live) throw new InvalidArgumentException('Chỉ đăng ký webhook khi shop đang chạy thật');
            $res = KolSync::registerWebhooks($shop);
            Audit::log('Booking KOL: đăng ký webhook TikTok cho '.$shop->label(), $shop, props: $res);

            return 'Webhook: '.count($res['registered']).' chủ đề đã đăng ký'.($res['conflicts'] ? ', '.count($res['conflicts']).' đang thuộc địa chỉ khác (không đè)' : '');
        }, '');
    }

    // ---------------------------------------------------------------- tìm KOC

    public function find(Request $r)
    {
        $shopId = $this->shop($r) ?? KolShop::where('live', true)->value('id') ?? KolShop::value('id');
        if (! $shopId) return redirect()->route('portal.crud.index', ['admin', 'kol-shops'])->with('error', 'Chưa có shop TikTok — khai báo shop trước rồi mới tìm KOC');
        $shop = $this->shopOf((int) $shopId, false);
        $res = null;
        $error = null;
        $filters = array_filter($r->only(KolActions::SEARCH_KEYS), fn ($v) => $v !== null && $v !== '' && $v !== []);
        if (array_diff_key($filters, array_flip(['gender_pct', 'engagement_type', 'video_type', 'live_type'])) || $r->filled('page_token')) {
            try {
                $res = KolActions::search($shop, $filters, $r->query('page_token'), $r->query('search_key'));
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        return view('portal.kolb.find', ['shops' => KolShop::options(), 'shop' => $shop->id, 'current' => $shop, 'importedAt' => KolShop::max('imported_at'),
            'pr' => $this->pr(), 'liveShops' => KolShop::where('live', true)->pluck('id')->all(), 'res' => $res, 'error' => $error, 'filters' => $filters,
            'adv' => KolActions::advancedFilters($shop), 'cats' => KolActions::creatorCategories($shop),
            'groups' => KolGroup::where('kol_shop_id', $shop->id)->orderBy('name')->pluck('name', 'id')]);
    }

    public function saveFound(Request $r)
    {
        $shop = $this->shopOf($r->integer('shop'));
        $d = $r->validate(['ids' => 'required|array|max:50', 'ids.*' => 'string|max:80', 'group' => 'nullable|integer', 'new_group' => 'nullable|string|max:100']);
        $group = ! empty($d['new_group']) ? KolGroup::firstOrCreate(['kol_shop_id' => $shop->id, 'name' => trim($d['new_group'])])->id
            : (! empty($d['group']) ? KolGroup::where('kol_shop_id', $shop->id)->whereKey($d['group'])->value('id') : null);
        $n = KolActions::saveFound($shop, $d['ids'], $group);

        return $this->done("Đã lưu $n KOC vào ".$shop->label());
    }

    // ---------------------------------------------------------------- KOC

    public function eligibility(KolCreator $creator)
    {
        $this->shopOf($creator->kol_shop_id, false);

        return $this->attempt(fn () => 'Đủ điều kiện mời: '.(['ok' => 'có', 'blocked' => 'không'][KolActions::eligibility($creator->shop, [$creator->creator_user_id])[$creator->creator_user_id] ?? ''] ?? 'TikTok không trả lời'), '');
    }

    public function message(Request $r, KolCreator $creator)
    {
        $this->shopOf($creator->kol_shop_id);
        $d = $r->validate(['text' => 'required|string|max:2000']);

        return $this->attempt(function () use ($creator, $d) {
            $conv = KolActions::open($creator->shop, $creator);
            KolActions::send($conv, 'TEXT', $d['text']);

            return redirect()->route($this->pr().'.kolb.inbox', ['shop' => $creator->kol_shop_id, 'c' => $conv->id])->with('status', 'Đã gửi tin cho KOC');
        }, '');
    }

    public function invite(Request $r, KolCreator $creator)
    {
        $this->shopOf($creator->kol_shop_id);
        $d = $r->validate(['name' => 'required|string|max:100', 'expires' => 'required|date', 'products' => 'required|array', 'products.*' => 'nullable|numeric|min:1|max:80',
            'free_sample' => 'nullable|boolean', 'sample_exempt' => 'nullable|boolean', 'message' => 'nullable|string|max:500',
            'deal.type' => 'nullable|in:video,live', 'deal.title' => 'nullable|string|max:255', 'deal.videos' => 'nullable|integer|min:0|max:1000', 'deal.sessions' => 'nullable|integer|min:0|max:1000',
            'deal.hours' => 'nullable|numeric|min:0|max:24', 'deal.cast' => 'nullable|integer|min:0', 'deal.due' => 'nullable|date']);

        return $this->attempt(function () use ($creator, $d) {
            $inv = KolActions::invite($creator, $d);

            return 'Đã gửi lời mời "'.$inv->name.'"'.($inv->error ? ' — '.$inv->error : '');
        }, '');
    }

    public function assign(Request $r, KolCreator $creator)
    {
        $this->shopOf($creator->kol_shop_id);
        $d = $r->validate(['partner' => 'nullable|integer', 'groups' => 'nullable|array', 'groups.*' => 'integer', 'saved' => 'nullable|boolean']);
        $creator->update(['kol_partner_id' => ! empty($d['partner']) ? KolPartner::where('kol_shop_id', $creator->kol_shop_id)->whereKey($d['partner'])->value('id') : null,
            'group_ids' => KolGroup::where('kol_shop_id', $creator->kol_shop_id)->whereIn('id', (array) ($d['groups'] ?? []))->pluck('id')->all(),
            'saved_at' => ! empty($d['saved']) ? ($creator->saved_at ?? now()) : null]);

        return $this->done('Đã lưu đối tác / nhóm của KOC');
    }

    // ---------------------------------------------------------------- hội thoại

    private function conv(KolConversation $c): KolConversation
    {
        $this->shopOf($c->kol_shop_id);

        return $c->load('shop');
    }

    public function send(Request $r, KolConversation $conversation)
    {
        $c = $this->conv($conversation);
        $d = $r->validate(['type' => 'required|in:TEXT,PRODUCT_CARD,TARGET_COLLABORATION_CARD', 'value' => 'required|string|max:2000']);

        return $this->attempt(fn () => KolActions::send($c, $d['type'], $d['value']) ? 'Đã gửi' : '', 'Đã gửi');
    }

    public function draft(KolConversation $conversation)
    {
        $c = $this->conv($conversation);
        try {
            $draft = KolActions::aiDraft($c);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('kol_draft', $draft)->with('status', 'AI đã soạn nháp — đọc, sửa rồi bấm Gửi (chưa gửi gì)');
    }

    public function read(KolConversation $conversation)
    {
        $c = $this->conv($conversation);

        return $this->attempt(fn () => KolActions::markRead($c), 'Đã đánh dấu đã đọc trên TikTok');
    }

    public function status(Request $r, KolConversation $conversation)
    {
        $c = $this->conv($conversation);
        $set = collect($r->only('starred', 'archived', 'ai_enabled', 'escalated'))->map(fn ($v) => (bool) $v)->all();

        return $this->attempt(fn () => KolActions::setStatus($c, $set), 'Đã cập nhật hội thoại');
    }

    // ---------------------------------------------------------------- mẫu, lời mời

    public function review(Request $r, KolSample $sample)
    {
        $this->shopOf($sample->kol_shop_id);
        $d = $r->validate(['decision' => 'required|in:APPROVE,REJECT', 'reason' => 'nullable|in:'.implode(',', array_keys(KolRules::SAMPLE_REJECT_REASONS))]);

        return $this->attempt(fn () => KolActions::reviewSample($sample->load('shop'), $d['decision'], $d['reason'] ?? null), $d['decision'] === 'APPROVE' ? 'Đã duyệt yêu cầu mẫu' : 'Đã từ chối yêu cầu mẫu');
    }

    public function reconcile(KolInvitation $invitation)
    {
        $this->shopOf($invitation->kol_shop_id);

        return $this->attempt(fn () => 'Đối soát: '.(KolInvitation::STATUSES[KolActions::reconcile($invitation->load('shop'))->status] ?? ''), '');
    }

    public function removeInvitation(KolInvitation $invitation)
    {
        $this->shopOf($invitation->kol_shop_id);

        return $this->attempt(fn () => KolActions::removeInvitation($invitation->load('shop')), 'Đã gỡ lời mời trên TikTok');
    }

    // ---------------------------------------------------------------- deal

    private function dealData(Request $r): array
    {
        $d = $r->validate(['title' => 'required|string|max:255', 'type' => 'required|in:video,live', 'stage' => 'nullable|in:'.implode(',', KolRules::DEAL_STAGES),
            'start_date' => 'nullable|date', 'due_date' => 'nullable|date', 'cast_amount' => 'nullable|integer|min:0', 'videos' => 'nullable|integer|min:0|max:1000',
            'sessions' => 'nullable|integer|min:0|max:1000', 'hours' => 'nullable|numeric|min:0|max:24', 'delivered' => 'nullable|integer|min:0|max:10000',
            'payment_status' => 'nullable|in:'.implode(',', array_keys(KolDeal::PAYMENT)), 'paid_amount' => 'nullable|integer|min:0', 'note' => 'nullable|string|max:5000',
            'product_ids' => 'nullable|array', 'product_ids.*' => 'string|max:32']);

        return ['title' => $d['title'], 'type' => $d['type'], 'start_date' => $d['start_date'] ?? null, 'due_date' => $d['due_date'] ?? null, 'cast_amount' => $d['cast_amount'] ?? null,
            'commitment' => $d['type'] === 'live' ? ['sessions' => (int) ($d['sessions'] ?? 0), 'hoursPerSession' => (float) ($d['hours'] ?? 0)] : ['videos' => (int) ($d['videos'] ?? 0)],
            'payment' => ['status' => $d['payment_status'] ?? 'unpaid', 'paidAmount' => (int) ($d['paid_amount'] ?? 0)], 'note' => $d['note'] ?? null]
            + (isset($d['stage']) ? ['stage' => $d['stage']] : []) + (isset($d['product_ids']) ? ['product_ids' => array_values($d['product_ids'])] : [])
            + (array_key_exists('delivered', $d) && $d['delivered'] !== null ? ['delivered' => (int) $d['delivered']] : []);
    }

    public function createDeal(Request $r, KolCreator $creator)
    {
        $this->shopOf($creator->kol_shop_id);
        $deal = KolDeal::create($this->dealData($r) + ['kol_shop_id' => $creator->kol_shop_id, 'creator_user_id' => $creator->creator_user_id, 'kol_creator_id' => $creator->id, 'stage' => $r->input('stage', 'proposed')]);

        return redirect()->route($this->pr().'.kolb.deal', $deal)->with('status', 'Đã tạo deal');
    }

    public function updateDeal(Request $r, KolDeal $deal)
    {
        $this->shopOf($deal->kol_shop_id);
        $data = $this->dealData($r);
        if (isset($data['delivered']) && $data['delivered'] !== $deal->delivered) $data['delivered_manual'] = true;
        $old = $deal->stage;
        $deal->update($data); // Audited: ghi cũ → mới từng trường (giai đoạn, cát-xê, thanh toán…)
        if (isset($data['stage']) && $data['stage'] !== $old) Audit::log('Booking KOL: deal "'.$deal->title.'" đổi giai đoạn', $deal, ['stage' => KolDeal::STAGES[$old] ?? $old], ['stage' => KolDeal::STAGES[$deal->stage] ?? $deal->stage], 'status');

        return $this->done('Đã lưu deal');
    }

    public function uploadFile(Request $r, KolDeal $deal)
    {
        $this->shopOf($deal->kol_shop_id);
        $r->validate(['file' => 'required|file|max:20480|mimes:pdf,png,jpg,jpeg,webp,doc,docx']);
        $f = $r->file('file');
        $path = $f->storeAs('kol-deals/'.$deal->id, Str::uuid().'.'.strtolower($f->getClientOriginalExtension() ?: 'bin'), 'local'); // kho riêng tư (opg-private)
        if (! $path) return back()->with('error', 'Không lưu được file');
        KolDealFile::create(['kol_shop_id' => $deal->kol_shop_id, 'kol_deal_id' => $deal->id, 'name' => mb_substr($f->getClientOriginalName(), 0, 255), 'path' => $path,
            'mime_type' => $f->getMimeType(), 'size' => $f->getSize(), 'uploaded_by' => (string) $r->user()->id]);

        return $this->done('Đã tải file lên deal');
    }

    public function downloadFile(KolDealFile $file)
    {
        abort_unless($file->path && Storage::disk('local')->exists($file->path), 404, 'File không còn trong kho');

        return Storage::disk('local')->download($file->path, $file->name);
    }

    public function deleteFile(KolDealFile $file)
    {
        $this->shopOf($file->kol_shop_id);
        if ($file->path) Storage::disk('local')->delete($file->path);
        $file->delete();

        return $this->done('Đã xoá file');
    }

    public function decide(Request $r, KolProposal $proposal)
    {
        $this->shopOf($proposal->kol_shop_id);
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|string|max:1000']);
        if ($proposal->status !== 'pending') return back()->with('error', 'Đề xuất đã được xử lý');
        $proposal->update(['status' => $d['decision'], 'note' => $d['note'] ?? $proposal->note, 'decided_by' => (string) $r->user()->id, 'decided_at' => now()]);

        return $this->done($d['decision'] === 'approved' ? 'Đã duyệt đề xuất'.($proposal->kind === 'commission' ? ' — đổi mức hoa hồng trên TikTok bằng lời mời mới / Seller Center' : '') : 'Đã từ chối đề xuất');
    }

    // ---------------------------------------------------------------- SP, đối tác, nhóm

    public function product(Request $r, KolProduct $product)
    {
        $this->shopOf($product->kol_shop_id);
        $d = $r->validate(['default_rate' => 'nullable|numeric|min:0|max:80', 'min_rate' => 'nullable|numeric|min:0|max:80', 'max_rate' => 'nullable|numeric|min:0|max:80', 'sample_cost' => 'nullable|integer|min:0', 'product_code' => 'nullable|string|max:64|exists:products,code'],
            ['product_code.exists' => 'Không có sản phẩm mã này trong Dữ liệu chung › Sản Phẩm']);
        $rate = fn ($v) => $v === null || $v === '' ? null : (int) round((float) $v * 100);
        [$def, $min, $max] = [$rate($d['default_rate'] ?? null), $rate($d['min_rate'] ?? null), $rate($d['max_rate'] ?? null)];
        if ($min !== null && $max !== null && $min > $max) return back()->with('error', 'Sàn hoa hồng không được lớn hơn trần');
        if ($def !== null && (($min !== null && $def < $min) || ($max !== null && $def > $max))) return back()->with('error', 'Hoa hồng mặc định phải nằm trong khoảng sàn và trần');
        $product->update(['default_rate' => $def, 'min_rate' => $min, 'max_rate' => $max, 'sample_cost' => $d['sample_cost'] ?? null,
            'product_id' => ! empty($d['product_code']) ? \App\Models\Product::where('code', $d['product_code'])->value('id') : null]);

        return $this->done('Đã lưu hoa hồng / giá vốn mẫu của SP');
    }

    public function savePartner(Request $r, ?KolPartner $partner = null)
    {
        $d = $r->validate(['shop' => 'required|integer', 'name' => 'required|string|max:255', 'kind' => 'required|in:agency,mcn', 'fee_type' => 'required|in:none,gmv_percent,per_deal,monthly',
            'fee_value' => 'nullable|numeric|min:0', 'contact' => 'nullable|string|max:255', 'note' => 'nullable|string|max:3000', 'mcn_names' => 'nullable|string|max:1000', 'campaign_ids' => 'nullable|string|max:2000']);
        $shop = $this->shopOf($partner?->kol_shop_id ?? (int) $d['shop']);
        $list = fn ($s) => array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) $s))));
        $data = ['name' => $d['name'], 'kind' => $d['kind'], 'fee_type' => $d['fee_type'], 'fee_value' => $d['fee_value'] === null ? null : (int) round($d['fee_type'] === 'gmv_percent' ? $d['fee_value'] * 100 : $d['fee_value']),
            'contact' => $d['contact'] ?? null, 'note' => $d['note'] ?? null, 'mcn_names' => $list($d['mcn_names'] ?? ''), 'campaign_ids' => $list($d['campaign_ids'] ?? '')];
        $partner ? $partner->update($data) : KolPartner::create($data + ['kol_shop_id' => $shop->id]);

        return $this->done('Đã lưu đối tác');
    }

    public function deletePartner(KolPartner $partner)
    {
        $this->shopOf($partner->kol_shop_id);
        $partner->delete();

        return $this->done('Đã xoá đối tác');
    }

    public function saveGroup(Request $r, ?KolGroup $group = null)
    {
        $d = $r->validate(['shop' => 'required|integer', 'name' => 'required|string|max:100', 'note' => 'nullable|string|max:1000']);
        $shop = $this->shopOf($group?->kol_shop_id ?? (int) $d['shop']);
        $group ? $group->update(['name' => $d['name'], 'note' => $d['note'] ?? null]) : KolGroup::create(['kol_shop_id' => $shop->id, 'name' => $d['name'], 'note' => $d['note'] ?? null]);

        return $this->done('Đã lưu nhóm KOC');
    }

    public function deleteGroup(KolGroup $group)
    {
        $this->shopOf($group->kol_shop_id);
        KolCreator::whereJsonContains('group_ids', $group->id)->get()->each(fn ($c) => $c->update(['group_ids' => array_values(array_diff((array) $c->group_ids, [$group->id]))]));
        $group->delete();

        return $this->done('Đã xoá nhóm KOC');
    }
}
