<?php

namespace App\Support;

use App\Models\{KolDirectory, KolDirectoryContact, User};
use Illuminate\Support\Facades\DB;

/** Danh Bạ KOL: ghi lần liên hệ, không liên hệ nữa */
class KolDirectoryService
{
    /** Trạng thái KOL sau 1 lần liên hệ theo kết quả */
    private const OUTCOME_STATUS = ['talked' => 'contacted', 'no_answer' => 'contacted', 'follow_up' => 'contacted', 'interested' => 'interested', 'declined' => 'declined', 'do_not_contact' => 'do_not_contact'];

    public static function logContact(KolDirectory $k, ?User $by, array $d, ?int $storeId = null): KolDirectoryContact
    {
        return DB::transaction(function () use ($k, $by, $d, $storeId) {
            $at = ! empty($d['contacted_at']) ? \Illuminate\Support\Carbon::parse($d['contacted_at']) : now();
            $c = $k->contacts()->create(['user_id' => $by?->id, 'store_id' => $storeId, 'contacted_at' => $at, 'channel' => $d['channel'] ?? 'other',
                'outcome' => $d['outcome'] ?? 'talked', 'note' => $d['note'] ?? null]);
            $upd = ['last_contacted_at' => $k->last_contacted_at && $k->last_contacted_at->gt($at) ? $k->last_contacted_at : $at];
            $to = self::OUTCOME_STATUS[$c->outcome] ?? null;
            // đã hợp tác / không liên hệ nữa thì lần liên hệ không đổi trạng thái (trừ khi chính lần này là "không liên hệ nữa")
            if ($to && ($to === 'do_not_contact' || ! in_array($k->status, ['onboarded', 'do_not_contact'], true))) $upd['status'] = $to;
            $k->update($upd);

            return $c;
        });
    }

    public static function doNotContact(KolDirectory $k, User $by, ?string $reason): string
    {
        self::logContact($k, $by, ['channel' => 'other', 'outcome' => 'do_not_contact', 'note' => $reason ?: 'KOL yêu cầu không liên hệ nữa.']);

        return 'Đã chuyển sang "Không liên hệ nữa".';
    }

    public static function phone(?string $v): ?string
    {
        $d = preg_replace('/\D/', '', (string) $v);
        if (str_starts_with($d, '84') && strlen($d) >= 11) $d = '0'.substr($d, 2);

        return strlen($d) >= 9 && strlen($d) <= 11 ? $d : null;
    }
}
