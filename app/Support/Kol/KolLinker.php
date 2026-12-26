<?php

namespace App\Support\Kol;

use App\Models\KolDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Booking KOL: ghép dữ liệu nội bộ — chạy sau mỗi lần đồng bộ, chạy lại được:
 * - KOC ↔ Danh bạ KOL (handle tiktok:<username>), chỉ điền chỗ còn trống
 * - lời mời / deal / mẫu / hội thoại ↔ KOC; mẫu ↔ SP affiliate (luôn tính lại)
 */
class KolLinker
{
    public static function run(): array
    {
        $n = ['creators_directory' => 0];
        foreach (DB::table('kol_creators')->whereNull('kol_directory_id')->whereNotNull('username')->get(['id', 'username']) as $k) {
            $dir = KolDirectory::where('handles', 'like', '%,'.KolDirectory::handleKey('tiktok', $k->username).',%')->value('id');
            if ($dir) { DB::table('kol_creators')->where('id', $k->id)->update(['kol_directory_id' => $dir]); $n['creators_directory']++; }
        }

        // Liên kết nội bộ kol_* theo (shop, open id TikTok) / (shop, id SP TikTok)
        foreach (['kol_invitations', 'kol_deals', 'kol_samples', 'kol_conversations'] as $t) {
            DB::statement("update $t set kol_creator_id = c.id from kol_creators c where c.kol_shop_id = $t.kol_shop_id and c.creator_user_id = $t.creator_user_id
                and ($t.kol_creator_id is null or $t.kol_creator_id <> c.id)");
        }
        // hội thoại chưa có open id: khớp username
        DB::statement('update kol_conversations set kol_creator_id = c.id from kol_creators c where kol_conversations.kol_creator_id is null and kol_conversations.username is not null
            and c.kol_shop_id = kol_conversations.kol_shop_id and lower(c.username) = lower(kol_conversations.username)');
        DB::statement('update kol_samples set kol_product_id = p.id from kol_products p where p.kol_shop_id = kol_samples.kol_shop_id and p.tiktok_product_id = kol_samples.tiktok_product_id
            and (kol_samples.kol_product_id is null or kol_samples.kol_product_id <> p.id)');

        return $n;
    }
}
