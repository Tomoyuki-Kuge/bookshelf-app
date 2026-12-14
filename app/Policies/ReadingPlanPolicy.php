<?php

/** 本人だけに計画操作を許可し、完了後の変更を拒否する。 */

namespace App\Policies;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use App\Models\User;

class ReadingPlanPolicy
{
    /** 本人かつ未完了の計画に変更を許可する。 */
    public function update(User $user, ReadingPlan $readingPlan): bool
    {
        return $this->delete($user, $readingPlan) && $readingPlan->status !== ReadingPlanStatus::Completed;
    }

    /** 全状態で本人の計画だけ削除を許可する。 */
    public function delete(User $user, ReadingPlan $readingPlan): bool
    {
        return $user->id === $readingPlan->user_id;
    }
}
