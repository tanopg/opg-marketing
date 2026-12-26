<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PortalSavedSearch;
use App\Portal\SearchBar;
use Illuminate\Http\Request;

/** "Yêu thích" của thanh tìm kiếm danh sách : lưu / xoá tìm kiếm theo người dùng + màn; trả lại danh sách yêu thích */
class SavedSearchController extends Controller
{
    public function store(Request $request, string $portal)
    {
        $data = $request->validate(['list_key' => ['required', 'string', 'max:120', 'regex:/^'.$portal.'\/[A-Za-z0-9_\-\/.]+$/'], 'name' => 'required|string|max:120',
            'query' => 'nullable|string|max:4000', 'is_default' => 'boolean', 'is_shared' => 'boolean']);
        $u = $request->user();
        $shared = ($data['is_shared'] ?? false) && SearchBar::canShare($data['list_key']);
        $query = collect(explode('&', (string) ($data['query'] ?? '')))->reject(fn ($p) => $p === '' || preg_match('/^(page|nf)=/', $p))->implode('&');
        if ($data['is_default'] ?? false) { // mỗi người 1 mặc định / màn (chia sẻ: 1 mặc định chung)
            PortalSavedSearch::where('portal', $portal)->where('list_key', $data['list_key'])->where('is_default', true)
                ->where(fn ($w) => $shared ? $w->where('is_shared', true) : $w->where('user_id', $u->id)->where('is_shared', false))->get()->each->update(['is_default' => false]);
        }
        PortalSavedSearch::updateOrCreate(['user_id' => $u->id, 'portal' => $portal, 'list_key' => $data['list_key'], 'name' => $data['name']],
            ['query' => $query, 'is_default' => (bool) ($data['is_default'] ?? false), 'is_shared' => $shared]);

        return response()->json(SearchBar::favorites($data['list_key']));
    }

    public function destroy(Request $request, string $portal, PortalSavedSearch $search)
    {
        $u = $request->user();
        abort_unless($search->portal === $portal && ($search->user_id === $u->id || $search->is_shared && SearchBar::canShare($search->list_key)), 403);
        $key = $search->list_key;
        $search->delete();

        return response()->json(SearchBar::favorites($key));
    }
}
