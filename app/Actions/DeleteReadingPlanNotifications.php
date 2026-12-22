<?php

/** 確保済み計画の受信者に属する関連通知だけを削除する。 */

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeleteReadingPlanNotifications
{
    /** 計画と受信者の対応を保ち、通知削除の問い合わせを一定件数にまとめる。 */
    public function execute(Collection $plans): void
    {
        $type = (new User)->getMorphClass();
        foreach ($plans->chunk(100) as $chunk) {
            DB::table('notifications')->where('notifiable_type', $type)
                ->where(function ($query) use ($chunk) {
                    foreach ($chunk as $plan) {
                        $query->orWhere(fn ($query) => $query->where('notifiable_id', $plan->user_id)
                            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.plan_id')) = ?", [(string) $plan->id]));
                    }
                })->delete();
        }
    }
}
