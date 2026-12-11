<?php

/** API試験で関連・無関係の業務データ一式を独立して作成・片付ける。 */

namespace Tests\Concerns;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait BuildsApiBusinessGraph
{
    /** 全業務8表を非空にするグラフを、指定接続だけで保存する。 */
    private function createBusinessGraph(?string $connection = null): array
    {
        $user = User::factory()->make();
        $user->setConnection($connection)->save();
        $genre = Genre::factory()->make();
        $genre->setConnection($connection)->save();
        $book = Book::factory()->make(['user_id' => $user->id]);
        $book->setConnection($connection)->save();
        $review = Review::factory()->make(['user_id' => $user->id, 'book_id' => $book->id, 'rating' => 2, 'comment' => '保存値比較用レビュー']);
        $review->setConnection($connection)->save();
        $book->genres()->attach($genre);
        $user->favoriteBooks()->attach($book);
        $user->likedReviews()->attach($review);
        $notificationId = (string) Str::uuid();
        DB::connection($connection)->table('notifications')->insert(['id' => $notificationId, 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => $user->id, 'data' => json_encode(['book_id' => $book->id, 'message' => '保存値比較用通知']), 'read_at' => null, 'created_at' => now(), 'updated_at' => now()]);

        return compact('user', 'genre', 'book', 'review', 'notificationId');
    }

    /** 非FK通知もfixtureのIDだけで除去し、別試験の保存値を変更しない。 */
    private function removeBusinessGraph(array $graph, ?string $connection = null): void
    {
        $db = DB::connection($connection);
        $db->table('notifications')->where('id', $graph['notificationId'])->delete();
        $db->table('personal_access_tokens')->where('tokenable_type', $graph['user']->getMorphClass())->where('tokenable_id', $graph['user']->id)->delete();
        $db->table('users')->where('id', $graph['user']->id)->delete();
        $db->table('genres')->where('id', $graph['genre']->id)->delete();
    }

    /** 各業務表に比較対象が存在することを明示する。 */
    private function assertBusinessTablesNotEmpty(array $snapshot): void
    {
        $this->assertCount(8, $snapshot);
        foreach ($snapshot as $table => $rows) {
            $this->assertNotEmpty(is_string($rows) ? json_decode($rows, true) : $rows, $table.'の比較元が空です。');
        }
    }
}
