<?php

/** 評価別コメントを使い、各書籍へ投稿者が重複しないサンプルレビューを追加する。 */

namespace Database\Seeders;

use App\Models\Review;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReviewSeeder extends Seeder
{
    public const COMMENTS = [
        5 => ['素晴らしい本でした！', '人生が変わりました。', '何度も読み返しています。'],
        4 => ['とても参考になりました。', '読みやすくておすすめです。', '期待通りの内容でした。'],
        3 => ['普通でした。', '可もなく不可もなく。', '期待したほどではなかった。'],
        2 => ['少し期待外れでした。', '内容が薄い印象。', 'もう少し深掘りしてほしかった。'],
        1 => ['残念ながら合いませんでした。', '期待と違いました。'],
    ];

    /**
     * 既存レビューを保ち、今回作成できた対象IDだけを返す。
     *
     * @return list<int>
     */
    public function run(): array
    {
        return DB::transaction(function () {
            [$users, $books] = SeedReferences::usersAndBooks(self::class);
            $users = collect(array_values($users));
            $reviewIds = [];
            foreach ($books as $book) {
                $reviewCount = rand(2, 4);
                foreach ($users->random($reviewCount) as $user) {
                    $rating = rand(1, 5);
                    $comments = self::COMMENTS[$rating];
                    $reviewIds[] = Review::create([
                        'user_id' => $user->id, 'book_id' => $book->id, 'rating' => $rating,
                        'comment' => $comments[array_rand($comments)],
                    ])->id;
                }
            }

            return $reviewIds;
        });
    }
}
