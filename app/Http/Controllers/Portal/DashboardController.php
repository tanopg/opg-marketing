<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\{Connector, KolDirectory, SocialDaily, SocialPost};
use App\Models\Hub\HubPost;
use App\Models\Kol\{KolContentStat, KolConversation, KolCreator, KolDeal, KolEvent, KolSample, KolShop};
use App\Support\DashboardStats;
use Illuminate\Http\Request;

/** Trang chủ: số chính của Marketing và Booking KOL theo kỳ + việc cần làm. Tài khoản chỉ thấy phần mình có quyền. */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $u = $request->user();
        [$from, $to, $preset] = DashboardStats::range($request);
        $len = (int) $from->diffInDays($to) + 1;
        [$pf, $pt] = [$from->copy()->subDays($len), $from->copy()->subSecond()];
        $delta = fn ($now, $prev) => $prev > 0 ? round(($now - $prev) / $prev * 100, 1) : ($now > 0 ? null : 0.0);
        $n = fn ($v) => number_format((float) $v, 0, ',', '.');
        $sections = $todos = [];

        if ($u->can('marketing.manage')) {
            // cột ngày (date): so bằng chuỗi Y-m-d
            $sum = fn (string $col, $a, $b) => (int) SocialDaily::whereBetween('date', [$a->toDateString(), $b->toDateString()])->sum($col);
            $count = fn ($q, string $col, $a, $b) => $q->whereBetween($col, [$a, $b])->count();
            $views = [$sum('views', $from, $to), $sum('views', $pf, $pt)];
            $eng = [$sum('engagement', $from, $to), $sum('engagement', $pf, $pt)];
            $posts = [$count(SocialPost::query(), 'posted_at', $from, $to), $count(SocialPost::query(), 'posted_at', $pf, $pt)];
            $sections['Marketing'] = [
                ['Lượt xem kênh', $n($views[0]), '#1070B6', 'chart', $delta(...$views), route('admin.mkt', ['tab' => 'report'])],
                ['Tương tác', $n($eng[0]), '#7c3aed', 'users', $delta(...$eng), route('admin.mkt', ['tab' => 'report'])],
                ['Bài đã đăng', $n($posts[0]), '#0891b2', 'image', $delta(...$posts), route('admin.mkt')],
            ];
        }
        if ($u->can('kol.manage')) {
            $stat = fn (string $col, $a, $b) => (int) KolContentStat::whereBetween('day', [$a->toDateString(), $b->toDateString()])->sum($col);
            $gmv = [$stat('gmv', $from, $to), $stat('gmv', $pf, $pt)];
            $orders = [$stat('orders', $from, $to), $stat('orders', $pf, $pt)];
            $com = [$stat('commission', $from, $to), $stat('commission', $pf, $pt)];
            $deals = [KolDeal::whereBetween('created_at', [$from, $to])->count(), KolDeal::whereBetween('created_at', [$pf, $pt])->count()];
            $sections['Booking KOL TikTok'] = [
                ['GMV affiliate', vnd($gmv[0]), '#16a34a', 'money', $delta(...$gmv), route('admin.kolb.performance')],
                ['Đơn affiliate', $n($orders[0]), '#2563eb', 'box', $delta(...$orders), route('admin.kolb.performance')],
                ['Hoa hồng', vnd($com[0]), '#ca8a04', 'tag', $delta(...$com), route('admin.kolb.performance')],
                ['Deal mới', $n($deals[0]), '#db2777', 'gift', $delta(...$deals), route('admin.kolb.deals')],
            ];
            $todos[] = ['label' => 'hội thoại KOC cần trả lời', 'count' => KolConversation::where('needs_reply', true)->where('archived', false)->count(), 'href' => route('admin.kolb.inbox'), 'color' => '#db2777', 'icon' => 'chat', 'cta' => 'Trả lời'];
            $todos[] = ['label' => 'mẫu TikTok chờ duyệt', 'count' => KolSample::where('status', 'PENDING')->count(), 'href' => route('admin.kolb.samples'), 'color' => '#2563eb', 'icon' => 'box', 'cta' => 'Duyệt'];
            $todos[] = ['label' => 'deal quá hạn', 'count' => KolDeal::whereIn('stage', KolDeal::OPEN)->where('due_date', '<', now())->count(), 'href' => route('admin.kolb.deals'), 'color' => '#ca8a04', 'icon' => 'gift'];
            $todos[] = ['label' => 'lỗi đồng bộ TikTok trong 24 giờ', 'count' => KolEvent::whereIn('kind', KolEvent::ERRORS)->where('created_at', '>=', now()->subDay())->count(), 'href' => route('admin.kolb'), 'color' => '#dc2626', 'icon' => 'link'];
        }
        if ($u->can('connectors.manage')) {
            $todos[] = ['label' => 'kết nối đang lỗi', 'count' => Connector::where('status', 'error')->count(), 'href' => route('admin.connectors.index'), 'color' => '#dc2626', 'icon' => 'link'];
        }

        return view('portal.dashboard', compact('from', 'to', 'preset', 'sections', 'todos') + ['totals' => array_filter([
            'Bài trong Content Hub' => $u->can('marketing.manage') ? HubPost::count() : null,
            'Shop TikTok' => $u->can('kol.manage') ? KolShop::count() : null, 'KOC đang theo dõi' => $u->can('kol.manage') ? KolCreator::count() : null,
            'KOL trong danh bạ' => $u->can('kol.manage') ? KolDirectory::count() : null,
        ], fn ($v) => $v !== null)]);
    }
}
