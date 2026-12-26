<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Kol\{KolAdsLive, KolAdsSpend, KolContentStat, KolConversation, KolCreator, KolCreatorStat, KolDeal, KolEvent, KolGroup, KolInvitation, KolMessage, KolPackage, KolPartner, KolProduct, KolProposal, KolSample, KolShop};
use App\Portal\ListTable;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Booking KOL (TikTok Shop Affiliate) — các màn xem: tổng quan / việc cần làm, KOC, deal, lời mời, mẫu TikTok, hội thoại IM, hiệu quả & Ads,
 * SP affiliate, đối tác & nhóm, gói deal mẫu, shop & nhật ký. Thao tác thật với TikTok ở KolTiktokActionController. Quyền kol.manage.
 */
class KolTiktokController extends Controller
{
    use KolScoped;

    private function common(Request $r): array
    {
        return ['shops' => KolShop::options(), 'shop' => $this->shop($r), 'importedAt' => KolShop::max('imported_at'), 'pr' => $this->pr(),
            'liveShops' => KolShop::where('live', true)->pluck('id')->all(), 'canManage' => true];
    }

    // ---------------------------------------------------------------- tổng quan

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $w = fn ($q) => $q->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        $lastDay = $w(KolContentStat::query())->max('day');
        $from = $lastDay ? \Illuminate\Support\Carbon::parse($lastDay)->subDays(29)->toDateString() : null;
        $perf = $lastDay ? $w(KolContentStat::query())->where('day', '>=', $from)->selectRaw('coalesce(sum(orders),0) o, coalesce(sum(gmv),0) g, coalesce(sum(commission),0) c')->first() : null;
        $lastAds = $w(KolAdsSpend::query())->max('day');
        $ads = $lastAds ? $w(KolAdsSpend::query())->where('day', '>=', \Illuminate\Support\Carbon::parse($lastAds)->subDays(29)->toDateString())
            ->selectRaw('coalesce(sum(cost),0) cost, coalesce(sum(gross_revenue),0) rev')->first() : null;

        return view('portal.kolb.index', $this->common($r) + [
            'kpi' => [
                'creators' => $w(KolCreator::query())->count(), 'saved' => $w(KolCreator::query())->whereNotNull('saved_at')->count(),
                'deals_open' => $w(KolDeal::query())->whereIn('stage', KolDeal::OPEN)->count(), 'invitations' => $w(KolInvitation::query())->where('status', 'sent')->count(),
                'samples_open' => $w(KolSample::query())->whereIn('status', KolSample::OPEN)->count(), 'needs_reply' => $w(KolConversation::query())->where('needs_reply', true)->where('archived', false)->count(),
                'unread' => (int) $w(KolConversation::query())->sum('unread'), 'products' => $w(KolProduct::query())->count(),
            ],
            'perf' => $perf, 'perfFrom' => $from, 'perfTo' => $lastDay, 'ads' => $ads, 'adsTo' => $lastAds,
            'stages' => $w(KolDeal::query())->selectRaw('stage, count(*) n, coalesce(sum(cast_amount),0) cast')->groupBy('stage')->get()->keyBy('stage'),
            'sampleStatus' => $w(KolSample::query())->selectRaw('status, count(*) n')->groupBy('status')->orderByDesc('n')->pluck('n', 'status'),
            'inviteStatus' => $w(KolInvitation::query())->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'todoSamples' => $w(KolSample::with('product', 'creator'))->whereIn('status', KolSample::OPEN)->latest('updated_at')->limit(10)->get(),
            'todoConvs' => $w(KolConversation::with('creator'))->where('archived', false)->where(fn ($q) => $q->where('needs_reply', true)->orWhere('unread', '>', 0)->orWhere('escalated', true))
                ->latest('last_message_at')->limit(10)->get(),
            'dueDeals' => $w(KolDeal::with('creator'))->whereIn('stage', KolDeal::OPEN)->whereNotNull('due_date')->orderBy('due_date')->limit(10)->get(),
            'eventErrors' => $w(KolEvent::query())->whereIn('kind', KolEvent::ERRORS)->latest()->limit(8)->get(),
        ]);
    }

    // ---------------------------------------------------------------- KOC

    public function creators(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolCreator::with('shop.store', 'directory', 'partner')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(nickname) like ?', [$term])->orWhereRaw('lower(username) like ?', [$term])->orWhere('creator_user_id', trim((string) $r->query('q'))));
        }
        if ($g = $r->integer('group')) $q->whereJsonContains('group_ids', $g);
        if ($r->query('saved') === '1') $q->whereNotNull('saved_at');
        if ($p = $r->integer('partner')) $q->where('kol_partner_id', $p);
        $table = ListTable::make($this->pr(), 'kol-creators');
        $table->apply($q, $r, fn ($q) => $q->orderByDesc('gmv30d'));
        $creators = $q->withCount(['deals', 'samples', 'invitations'])->paginate(PerPage::get())->withQueryString();

        return view('portal.kolb.creators', $this->common($r) + ['creators' => $creators, 'table' => $table,
            'groups' => KolGroup::when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->orderBy('name')->pluck('name', 'id'),
            'partners' => KolPartner::when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->orderBy('name')->pluck('name', 'id')]);
    }

    public function creator(Request $r, KolCreator $creator)
    {
        $creator->load('shop.store', 'directory', 'partner');
        $tab = in_array($r->query('tab'), ['deals', 'invitations', 'samples', 'conversations', 'performance'], true) ? $r->query('tab') : 'profile';
        $content = $creator->username ? KolContentStat::where('kol_content_stats.kol_shop_id', $creator->kol_shop_id)->whereRaw('lower(kol_content_stats.creator_username) = ?', [mb_strtolower($creator->username)]) : null;
        $data = ['creator' => $creator, 'tab' => $tab,
            'counts' => ['deals' => $creator->deals()->count(), 'invitations' => $creator->invitations()->count(), 'samples' => $creator->samples()->count(),
                'conversations' => $creator->conversations()->count(), 'performance' => $content ? (clone $content)->distinct()->count('content_id') : 0],
            'perf' => $content ? (clone $content)->selectRaw('coalesce(sum(orders),0) o, coalesce(sum(gmv),0) g, coalesce(sum(commission),0) c, min(day) d1, max(day) d2')->first() : null,
            'stats' => KolCreatorStat::where('kol_shop_id', $creator->kol_shop_id)->where('creator_user_id', $creator->creator_user_id)->orderByDesc('end_day')->limit(30)->get(),
            // KOC này ở shop khác (cùng open id)
            'others' => KolCreator::with('shop.store')->where('creator_user_id', $creator->creator_user_id)->whereKeyNot($creator->id)->get(),
            'shopProducts' => KolProduct::where('kol_shop_id', $creator->kol_shop_id)->where('on_sale', true)->orderBy('name')->get(),
            'shopGroups' => KolGroup::where('kol_shop_id', $creator->kol_shop_id)->orderBy('name')->pluck('name', 'id'),
            'shopPartners' => KolPartner::where('kol_shop_id', $creator->kol_shop_id)->orderBy('name')->pluck('name', 'id'),
        ];
        $data += match ($tab) {
            'deals' => ['deals' => $creator->deals()->with('package')->latest()->get()],
            'invitations' => ['invitations' => $creator->invitations()->latest()->get(), 'productNames' => KolProduct::where('kol_shop_id', $creator->kol_shop_id)->pluck('name', 'tiktok_product_id')],
            'samples' => ['samples' => $creator->samples()->with('product.product')->latest()->get()],
            'conversations' => ['conversations' => $creator->conversations()->latest('last_message_at')->get()],
            'performance' => ['contents' => $content ? self::contentRows((clone $content))->orderByDesc('gmv')->paginate(PerPage::get())->withQueryString() : null],
            default => [],
        };

        return view('portal.kolb.creator', $this->common($r) + $data);
    }

    // ---------------------------------------------------------------- deal

    public function deals(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolDeal::with('creator', 'shop.store', 'package')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(title) like ?', [$term])->orWhereHas('creator', fn ($c) => $c->whereRaw('lower(nickname) like ?', [$term])->orWhereRaw('lower(username) like ?', [$term])));
        }
        if ($r->query('open') === '1') $q->whereIn('stage', KolDeal::OPEN);
        $table = ListTable::make($this->pr(), 'kol-deals');
        $table->apply($q, $r, fn ($q) => $q->latest());

        return view('portal.kolb.deals', $this->common($r) + ['deals' => $q->paginate(PerPage::get())->withQueryString(), 'table' => $table]);
    }

    public function deal(Request $r, KolDeal $deal)
    {
        $deal->load('creator', 'shop.store', 'invitation', 'package', 'files');
        $events = KolEvent::where('kol_shop_id', $deal->kol_shop_id)->where(fn ($q) => $q->where('ref', $deal->legacy_id)->orWhereRaw('cast(data as text) like ?', ['%'.$deal->legacy_id.'%']))->orderBy('created_at')->get();

        return view('portal.kolb.deal', $this->common($r) + ['deal' => $deal, 'events' => $events,
            'products' => KolProduct::with('product')->where('kol_shop_id', $deal->kol_shop_id)->whereIn('tiktok_product_id', (array) $deal->product_ids ?: ['-'])->get(),
            'samples' => KolSample::with('product')->where(fn ($q) => $q->where('kol_deal_id', $deal->id)->when($deal->kol_invitation_id, fn ($x) => $x->orWhere('kol_invitation_id', $deal->kol_invitation_id)))->get(),
            'proposals' => KolProposal::where('kol_deal_id', $deal->id)->latest()->get()]);
    }

    // ---------------------------------------------------------------- lời mời, mẫu, SP

    public function invitations(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolInvitation::with('creator', 'shop.store')->withCount('deals')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$term])->orWhereHas('creator', fn ($c) => $c->whereRaw('lower(nickname) like ?', [$term])->orWhereRaw('lower(username) like ?', [$term])));
        }
        $table = ListTable::make($this->pr(), 'kol-invitations');
        $table->apply($q, $r, fn ($q) => $q->latest());

        return view('portal.kolb.invitations', $this->common($r) + ['invitations' => $q->paginate(PerPage::get())->withQueryString(), 'table' => $table,
            'productNames' => KolProduct::pluck('name', 'tiktok_product_id')]);
    }

    public function samples(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolSample::with('creator', 'product.product', 'shop.store', 'deal')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->where('application_id', trim((string) $r->query('q')))->orWhereRaw('lower(cast(tracking as text)) like ?', [$term]));
        }
        if ($r->query('open') === '1') $q->whereIn('status', KolSample::OPEN);
        if ($p = $r->integer('product')) $q->where('kol_product_id', $p);
        $table = ListTable::make($this->pr(), 'kol-samples');
        $table->apply($q, $r, fn ($q) => $q->latest());

        return view('portal.kolb.samples', $this->common($r) + ['samples' => $q->paginate(PerPage::get())->withQueryString(), 'table' => $table,
            'product' => ($p ?? null) ? KolProduct::find($p) : null]);
    }

    public function products(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolProduct::with('product', 'shop.store')->withCount('samples')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$term])->orWhere('tiktok_product_id', trim((string) $r->query('q'))));
        }
        $table = ListTable::make($this->pr(), 'kol-products');
        $table->apply($q, $r, fn ($q) => $q->orderByDesc('samples_count')->orderBy('name'));

        return view('portal.kolb.products', $this->common($r) + ['products' => $q->paginate(PerPage::get())->withQueryString(), 'table' => $table]);
    }

    // ---------------------------------------------------------------- hội thoại

    public function inbox(Request $r)
    {
        $shop = $this->shop($r);
        $q = KolConversation::with('creator', 'shop.store')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop));
        if ($r->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $r->query('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(username) like ?', [$term])->orWhereRaw('lower(last_message_preview) like ?', [$term])
                ->orWhereHas('creator', fn ($c) => $c->whereRaw('lower(nickname) like ?', [$term])));
        }
        match ($r->query('f')) {
            'reply' => $q->where('needs_reply', true), 'unread' => $q->where('unread', '>', 0), 'escalated' => $q->where('escalated', true),
            'starred' => $q->where('starred', true), 'archived' => $q->where('archived', true), default => null,
        };
        $convs = $q->orderByRaw('case when last_message_at is null then 1 else 0 end')->orderByDesc('last_message_at')->paginate(PerPage::get())->withQueryString();
        $current = $r->integer('c') ? KolConversation::with('creator', 'shop')->find($r->integer('c')) : $convs->first();
        $messages = $current ? $current->messages()->get() : collect();
        $products = $current ? KolProduct::where('kol_shop_id', $current->kol_shop_id)
            ->whereIn('tiktok_product_id', $messages->map(fn ($m) => $m->content['product_id'] ?? null)->filter()->unique()->values()->all() ?: ['-'])->get()->keyBy('tiktok_product_id') : collect();

        return view('portal.kolb.inbox', $this->common($r) + ['convs' => $convs, 'current' => $current, 'messages' => $messages, 'products' => $products]);
    }

    // ---------------------------------------------------------------- hiệu quả & ads

    /** Đơn affiliate gộp theo nội dung + chi phí ads cùng nội dung (GMV Max video / LIVE) */
    private static function contentRows($q)
    {
        $ads = 'select a.kol_shop_id, a.content_id, sum(a.cost) cost, sum(a.gross_revenue) rev from kol_ads_spend a where a.content_id <> \'\' group by a.kol_shop_id, a.content_id';

        return $q->leftJoin(DB::raw("($ads) ads"), fn ($j) => $j->on('ads.kol_shop_id', '=', 'kol_content_stats.kol_shop_id')->on('ads.content_id', '=', 'kol_content_stats.content_id'))
            ->selectRaw('kol_content_stats.kol_shop_id, kol_content_stats.content_id, max(kol_content_stats.content_type) content_type, max(kol_content_stats.creator_username) creator_username,
                min(kol_content_stats.day) first_day, max(kol_content_stats.day) last_day, sum(kol_content_stats.orders) orders, sum(kol_content_stats.gmv) gmv,
                sum(kol_content_stats.commission) commission, sum(kol_content_stats.ads_commission) ads_commission, max(coalesce(ads.cost, 0)) ads_cost, max(coalesce(ads.rev, 0)) ads_rev')
            ->groupBy('kol_content_stats.kol_shop_id', 'kol_content_stats.content_id');
    }

    public function performance(Request $r)
    {
        $shop = $this->shop($r);
        $view = in_array($r->query('view'), ['content', 'creators', 'programs', 'ads', 'lives'], true) ? $r->query('view') : 'content';
        $from = $r->date('from')?->toDateString();
        $to = $r->date('to')?->toDateString();
        $range = fn ($q, string $col = 'day') => $q->when($shop, fn ($x) => $x->where($q->getModel()->getTable().'.kol_shop_id', $shop))
            ->when($from, fn ($x) => $x->where($col, '>=', $from))->when($to, fn ($x) => $x->where($col, '<=', $to));
        $sum = $range(KolContentStat::query())->selectRaw('coalesce(sum(orders),0) o, coalesce(sum(gmv),0) g, coalesce(sum(commission),0) c, coalesce(sum(ads_commission),0) ac, min(day) d1, max(day) d2')->first();
        $adsSum = $range(KolAdsSpend::query())->selectRaw('coalesce(sum(cost),0) cost, coalesce(sum(gross_revenue),0) rev, coalesce(sum(orders),0) o, min(day) d1, max(day) d2')->first();
        $per = PerPage::get();
        $sort = $r->query('sort');
        $dir = $r->query('dir') === 'asc' ? 'asc' : 'desc';
        $rows = match ($view) {
            'content' => self::contentRows($range(KolContentStat::query(), 'kol_content_stats.day'))->when($r->filled('type'), fn ($x) => $x->where('kol_content_stats.content_type', $r->query('type')))
                ->orderBy(in_array($sort, ['orders', 'gmv', 'commission', 'ads_cost', 'last_day'], true) ? $sort : 'gmv', $dir)->paginate($per)->withQueryString(),
            'creators' => $range(KolContentStat::query())->selectRaw("kol_shop_id, creator_username, count(distinct nullif(content_id, '')) contents, sum(orders) orders, sum(gmv) gmv, sum(commission) commission, max(day) last_day")
                ->groupBy('kol_shop_id', 'creator_username')->orderBy(in_array($sort, ['orders', 'gmv', 'commission', 'contents', 'last_day'], true) ? $sort : 'gmv', $dir)->paginate($per)->withQueryString(),
            'programs' => $range(KolContentStat::query())->selectRaw('kol_shop_id, program_type, program_id, count(distinct creator_username) creators, sum(orders) orders, sum(gmv) gmv, sum(commission) commission, min(day) first_day, max(day) last_day')
                ->groupBy('kol_shop_id', 'program_type', 'program_id')->orderBy(in_array($sort, ['orders', 'gmv', 'commission', 'creators'], true) ? $sort : 'gmv', $dir)->paginate($per)->withQueryString(),
            'ads' => $range(KolAdsSpend::query())->selectRaw("day, sum(cost) cost, sum(gross_revenue) rev, sum(orders) orders, sum(case when kind = 'item' then cost else 0 end) cost_item,
                sum(case when kind = 'room' then cost else 0 end) cost_room, sum(case when kind = 'product_card' then cost else 0 end) cost_card, sum(case when kind = 'ad' then cost else 0 end) cost_ad, count(distinct nullif(content_id, '')) contents")
                ->groupBy('day')->orderBy(in_array($sort, ['cost', 'rev', 'orders', 'day'], true) ? $sort : 'day', $sort ? $dir : 'desc')->paginate($per)->withQueryString(),
            'lives' => KolAdsLive::query()->when($shop, fn ($x) => $x->where('kol_ads_lives.kol_shop_id', $shop))
                ->when($from, fn ($x) => $x->where('launched_at', '>=', $from))->when($to, fn ($x) => $x->where('launched_at', '<=', $to.' 23:59:59'))
                ->leftJoin(DB::raw("(select kol_shop_id, content_id, sum(cost) cost, sum(gross_revenue) rev, sum(orders) orders from kol_ads_spend where kind = 'room' group by kol_shop_id, content_id) s"),
                    fn ($j) => $j->on('s.kol_shop_id', '=', 'kol_ads_lives.kol_shop_id')->on('s.content_id', '=', 'kol_ads_lives.room_id'))
                ->select('kol_ads_lives.*', DB::raw('coalesce(s.cost, 0) cost'), DB::raw('coalesce(s.rev, 0) rev'), DB::raw('coalesce(s.orders, 0) orders'))
                ->orderBy(in_array($sort, ['cost', 'rev', 'orders', 'launched_at'], true) ? $sort : 'launched_at', $sort ? $dir : 'desc')->paginate($per)->withQueryString(),
        };
        $creatorIds = in_array($view, ['content', 'creators'], true)
            ? KolCreator::whereIn(DB::raw('lower(username)'), collect($rows->items())->map(fn ($x) => mb_strtolower((string) $x->creator_username))->unique()->values()->all() ?: ['-'])
                ->get(['id', 'kol_shop_id', 'username', 'nickname', 'avatar_url'])->keyBy(fn ($c) => $c->kol_shop_id.'|'.mb_strtolower((string) $c->username))
            : collect();

        return view('portal.kolb.performance', $this->common($r) + ['view' => $view, 'rows' => $rows, 'sum' => $sum, 'adsSum' => $adsSum, 'creatorIds' => $creatorIds, 'from' => $from, 'to' => $to]);
    }

    // ---------------------------------------------------------------- đối tác, gói, shop

    public function partners(Request $r)
    {
        $shop = $this->shop($r);
        $partners = KolPartner::with('shop.store')->withCount('creators')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->orderBy('name')->get();
        $groups = KolGroup::with('shop.store')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->orderBy('name')->get();
        // GMV theo chiến dịch TAP của đối tác (đơn affiliate thuộc campaign id của đối tác)
        $gmv = [];
        foreach ($partners as $p) {
            $ids = array_values(array_filter((array) $p->campaign_ids));
            $gmv[$p->id] = $ids ? KolContentStat::where('kol_shop_id', $p->kol_shop_id)->where('program_type', 'campaign')->whereIn('program_id', $ids)
                ->selectRaw('coalesce(sum(orders),0) o, coalesce(sum(gmv),0) g, coalesce(sum(commission),0) c')->first() : null;
        }

        return view('portal.kolb.partners', $this->common($r) + ['partners' => $partners, 'groups' => $groups, 'gmv' => $gmv]);
    }

    public function packages(Request $r)
    {
        $shop = $this->shop($r);

        return view('portal.kolb.packages', $this->common($r) + [
            'packages' => KolPackage::with('shop.store')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->orderBy('kol_shop_id')->orderBy('position')->get(),
            'dealCounts' => KolDeal::whereNotNull('kol_package_id')->selectRaw('kol_package_id, count(*) n')->groupBy('kol_package_id')->pluck('n', 'kol_package_id'),
        ]);
    }

    public function shops(Request $r)
    {
        $shop = $this->shop($r);
        $events = KolEvent::with('shop.store')->when($shop, fn ($x) => $x->where('kol_shop_id', $shop))->when($r->filled('kind'), fn ($x) => $x->where('kind', $r->query('kind')))
            ->when($r->query('errors') === '1', fn ($x) => $x->whereIn('kind', KolEvent::ERRORS))->latest()->paginate(PerPage::get())->withQueryString();

        return view('portal.kolb.shops', $this->common($r) + [
            'list' => KolShop::with('connector', 'store', 'company')->withCount('creators')->orderByRaw('coalesce(position, 0)')->orderBy('id')->get(),
            'events' => $events, 'kinds' => KolEvent::selectRaw('kind, count(*) n')->groupBy('kind')->orderByDesc('n')->pluck('n', 'kind'),
        ]);
    }
}
