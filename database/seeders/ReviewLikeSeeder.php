<?php

/** 初期データのReviewLikeSeederの責務を実行する。 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReviewLikeSeeder extends Seeder
{
    /** 今回の実行から渡されたレビューへ、投稿者以外の固定組を追加する。 */
    public function run(array $reviewIds = []): void
    {
        DB::transaction(function () use ($reviewIds) {
            SeedReferences::require($reviewIds !== [], self::class, '今回作成したレビューの対象ID');
            [$users, $books] = SeedReferences::usersAndBooks(self::class);
            $sampleReviews = SeedReferences::reviewsForIds(self::class, $reviewIds, $users, $books);
            foreach ($sampleReviews as $index => [$reviewAuthorKey, $review]) {
                $eligibleLikers = array_filter($users, fn ($userKey) => $userKey !== $reviewAuthorKey, ARRAY_FILTER_USE_KEY);
                $likerUserIds = array_map(fn ($user) => $user->id, array_slice(array_values($eligibleLikers), 0, $index % 4));
                $review->likedByUsers()->syncWithoutDetaching($likerUserIds);
            }
        });
    }
}
