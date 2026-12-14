<?php

/** 書籍ロックの後に全員分の計画を確保し、関連通知を削除する。 */

namespace App\Actions;

use App\Models\Book;
use App\Models\ReadingPlan;

class DeleteBookReadingPlans
{
    /** 確保した対象へ承認済みの保存・削除処理を適用する。 */
    public function execute(Book $book): void
    {
        $plans = ReadingPlan::where('book_id', $book->id)->orderBy('id')->lockForUpdate()->get();
        app(DeleteReadingPlanNotifications::class)->execute($plans);
        $book->delete();
    }
}
