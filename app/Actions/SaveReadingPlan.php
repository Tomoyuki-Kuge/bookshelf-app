<?php

/** 利用者・書籍・計画の排他後に現在状態を再確認して保存する。 */

namespace App\Actions;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveReadingPlan
{
    /** 確保した対象へ承認済みの保存・削除処理を適用する。 */
    public function execute(User $user, string $operation, array $input = [], ?ReadingPlan $plan = null): void
    {
        if (! in_array($operation, ['create', 'update', 'complete', 'delete'], true)) {
            throw new \InvalidArgumentException('未対応の読書計画操作です。');
        }
        DB::transaction(function () use ($user, $operation, $input, $plan) {
            // 同一本人の作成・再開を直列化し、書籍削除との順序も確定する。
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $book = Book::whereKey($plan?->book_id ?? $input['book_id'])->lockForUpdate()->first();
            if (! $book && ! $plan) {
                throw ValidationException::withMessages(['book_id' => '選択された書籍は存在しません。']);
            }
            $current = $plan ? ReadingPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail() : new ReadingPlan;
            if ($plan) {
                Gate::forUser($user)->authorize($operation === 'delete' ? 'delete' : 'update', $current);
            }
            if ($operation === 'delete') {
                app(DeleteReadingPlanNotifications::class)->execute(collect([$current]));
                $current->delete();

                return;
            }
            if ($operation === 'complete') {
                $current->status = ReadingPlanStatus::Completed;
                $current->completed_at = now('UTC');
            } else {
                if ($input['target_date'] < now('Asia/Tokyo')->format('Y-m-d')) {
                    throw ValidationException::withMessages(['target_date' => '期日は今日以降の日付を指定してください。']);
                }
                // 期日経過だけでは進行中の重複対象から外さない。
                $duplicate = ReadingPlan::where('user_id', $user->id)->where('book_id', $book->id)->where('status', ReadingPlanStatus::InProgress)->when($plan, fn ($query) => $query->where('id', '<>', $plan->id))->orderBy('id')->lockForUpdate()->first();
                if ($duplicate) {
                    throw ValidationException::withMessages([$plan ? 'target_date' : 'book_id' => 'この書籍は既に進行中の読書計画が存在します。']);
                }
                if (! $plan) {
                    $current->user_id = $user->id;
                    $current->book_id = $book->id;
                }
                $current->target_date = $input['target_date'];
                $current->status = ReadingPlanStatus::InProgress;
            }
            $current->save();
        });
    }
}
