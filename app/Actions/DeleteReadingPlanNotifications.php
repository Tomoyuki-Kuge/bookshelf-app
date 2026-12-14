<?php

/** 確保済み計画の受信者に属する関連通知だけを削除する。 */

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeleteReadingPlanNotifications
{
    /** 確保した対象へ承認済みの保存・削除処理を適用する。 */
    public function execute(Collection $plans): void
    {
        $type = (new User)->getMorphClass();
        foreach ($plans as $plan) {
            DB::table('notifications')->where('notifiable_type', $type)->where('notifiable_id', $plan->user_id)
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.plan_id')) = ?", [(string) $plan->id])->delete();
        }
    }
}
