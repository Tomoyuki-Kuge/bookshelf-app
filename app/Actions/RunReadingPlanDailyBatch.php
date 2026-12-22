<?php

/** 業務日を固定し、期限切れ更新の完了後に読書計画通知を作成する。 */

namespace App\Actions;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunReadingPlanDailyBatch
{
    /** 各計画を独立して確定し、最初の障害で後続処理を止める。 */
    public function execute(): bool
    {
        $day = Carbon::today('Asia/Tokyo');
        $date = $day->format('Y-m-d');
        $dates = [$day->copy()->addDays(3)->format('Y-m-d') => 'three_days_before', $date => 'on_due_date', $day->copy()->subDays(3)->format('Y-m-d') => 'three_days_after'];
        $phase = 'expire';
        $planId = null;
        try {
            foreach (['expire', 'notify'] as $phase) {
                $planId = null;
                $candidates = ReadingPlan::query();
                if ($phase === 'expire') {
                    $candidates->where('status', ReadingPlanStatus::InProgress)->where('target_date', '<', $date);
                } else {
                    $candidates->whereIn('status', [ReadingPlanStatus::InProgress, ReadingPlanStatus::Expired])->whereIn('target_date', array_keys($dates));
                }
                foreach ($candidates->select(['id', 'book_id'])->lazyById() as $candidate) {
                    $planId = $candidate->id;
                    DB::transaction(function () use ($candidate, $phase, $date, $dates) {
                        // Web操作・書籍削除と同じ書籍→計画順で、待機後の現在値を読む。
                        $book = Book::whereKey($candidate->book_id)->lockForUpdate()->first();
                        $plan = ReadingPlan::whereKey($candidate->id)->lockForUpdate()->first();
                        if (! $book || ! $plan) {
                            return;
                        }
                        $targetDate = $plan->target_date->format('Y-m-d');
                        if ($phase === 'expire') {
                            if ($plan->status === ReadingPlanStatus::InProgress && $targetDate < $date) {
                                $plan->status = ReadingPlanStatus::Expired;
                                $plan->save();
                            }

                            return;
                        }
                        $timing = $dates[$targetDate] ?? null;
                        $expectedStatus = $timing === 'three_days_after' ? ReadingPlanStatus::Expired : ReadingPlanStatus::InProgress;
                        if (! $timing || $plan->status !== $expectedStatus) {
                            return;
                        }
                        $user = $plan->user;
                        // 計画ロックで並行通知を直列化し、既読も含む現在読み取りで確認する。
                        $sent = $user->notifications()->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.plan_id')) = ?", [(string) $plan->id])
                            ->where('data->target_date', $targetDate)->where('data->timing', $timing)->lockForUpdate()->first();
                        if (! $sent) {
                            $user->notify(new ReadingPlanReminder($plan->id, $book->title, $targetDate, $timing));
                        }
                    });
                }
            }

            return true;
        } catch (Throwable $exception) {
            Log::channel('daily')->error('読書計画の日次処理に失敗しました。', ['phase' => $phase, 'plan_id' => $planId, 'exception_class' => $exception::class]);

            return false;
        }
    }
}
