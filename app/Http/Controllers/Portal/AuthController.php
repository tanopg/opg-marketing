<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public const ROLE = ['admin' => 'admin'];

    public function form(string $portal)
    {
        if (($u = auth()->user()) && $u->role === self::ROLE[$portal]) return redirect('/'.$portal);

        return view('portal.login', ['portal' => $portal]);
    }

    public function login(Request $request, string $portal)
    {
        $data = $request->validate(['login' => 'required|string|max:190', 'password' => 'required|string']);
        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $user = User::where($field, $data['login'])->first();
        if (! $user || $user->role !== self::ROLE[$portal] || ! Auth::attempt([$field => $data['login'], 'password' => $data['password']], $request->boolean('remember'))) {
            return back()->withInput($request->only('login'))->withErrors(['login' => 'Thông tin đăng nhập không đúng hoặc tài khoản không thuộc cổng này.']);
        }
        if (! $user->is_active) {
            Auth::logout();

            return back()->withInput($request->only('login'))->withErrors(['login' => 'Tài khoản đã ngừng hoạt động.']);
        }
        $request->session()->regenerate();

        return redirect()->intended('/'.$portal);
    }

    /** Đổi mật khẩu (bắt buộc khi đang dùng mật khẩu tạm): ≥ 8 ký tự, có chữ, số và ký tự đặc biệt @$!%*#?& */
    public function passwordForm(string $portal)
    {
        return view('portal.password', ['portal' => $portal, 'forced' => (bool) auth()->user()->must_change_password]);
    }

    public function updatePassword(Request $request, string $portal)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', 'min:8', 'max:64', 'regex:/[A-Za-z]/', 'regex:/\d/', 'regex:/[@$!%*#?&]/', 'different:current_password'],
        ], ['password.regex' => 'Mật khẩu phải có chữ, số và ký tự đặc biệt (@$!%*#?&).', 'current_password.current_password' => 'Mật khẩu hiện tại không đúng.', 'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.']);
        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false, 'password_changed_at' => now()])->save();
        $request->session()->regenerate();

        return redirect('/'.$portal)->with('status', 'Đã đổi mật khẩu.');
    }

    public function logout(Request $request, string $portal)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login', $portal);
    }

    /** Tất cả thông báo của tôi: lọc chưa đọc, phân trang chung; bấm 1 dòng = đánh dấu đã đọc rồi mở link */
    public function notifications(Request $request, string $portal)
    {
        $cats = \App\Support\NoticeCategory::LABELS;
        $cat = isset($cats[$request->query('cat')]) ? $request->query('cat') : null; // lọc theo loại (data.category, 15/12)
        $byCat = fn ($w, $c) => $w->where('data', 'like', '%"category":"'.$c.'"%');
        $q = auth()->user()->notifications()->when($request->query('f') === 'unread', fn ($w) => $w->whereNull('read_at'))
            ->when($request->query('f') === 'read', fn ($w) => $w->whereNotNull('read_at'))
            ->when($cat, fn ($w) => $byCat($w, $cat))
            ->when($request->filled('q'), fn ($w) => $w->where('data', 'like', '%'.$request->query('q').'%'));
        $counts = collect($cats)->map(fn ($l, $c) => $byCat(auth()->user()->notifications(), $c)->count())->filter();

        return view('portal.notifications', ['portal' => $portal, 'items' => $q->latest()->paginate(\App\Support\PerPage::get())->withQueryString(), 'cat' => $cat, 'counts' => $counts,
            'unread' => auth()->user()->unreadNotifications()->count(), 'total' => auth()->user()->notifications()->count(), 'readCount' => auth()->user()->readNotifications()->count()]);
    }

    public function openNotification(string $portal, string $id)
    {
        $n = auth()->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = $n->data['url'] ?? null;

        $same = $url && (preg_match('#^/(?!/)#', $url) || parse_url($url, PHP_URL_HOST) === request()->getHost()); // chỉ mở link trong site

        return $same ? redirect($url) : redirect()->route('portal.notifications', $portal);
    }

    public function readNotifications(string $portal)
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /** Đánh dấu đã đọc / chưa đọc 1 thông báo mà không mở */
    public function toggleNotification(string $portal, string $id)
    {
        $n = auth()->user()->notifications()->findOrFail($id);
        $n->read_at ? $n->markAsUnread() : $n->markAsRead();

        return back();
    }

    /** Xoá 1 thông báo của mình, hoặc mọi thông báo đã đọc (id = read) — có nhật ký */
    public function deleteNotification(string $portal, string $id)
    {
        $u = auth()->user();
        if ($id === 'read') {
            $n = $u->readNotifications()->delete();
            if ($n) \App\Support\Audit::log('Xoá '.$n.' thông báo đã đọc', $u, [], ['notifications' => $n]);

            return back()->with('status', 'Đã xoá '.$n.' thông báo đã đọc.');
        }
        $n = $u->notifications()->findOrFail($id);
        \App\Support\Audit::log('Xoá thông báo: '.\Illuminate\Support\Str::limit((string) ($n->data['title'] ?? ''), 120), $u, ['notification' => $n->data['title'] ?? null], []);
        $n->delete();

        return back()->with('status', 'Đã xoá thông báo.');
    }
}
