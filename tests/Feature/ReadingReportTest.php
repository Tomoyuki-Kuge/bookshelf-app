<?php

/** 本人の読書レポートの集計・順位・表示と現在値への追従を検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class ReadingReportTest extends TestCase
{
    use InteractsWithRenderedHtml;

    /** 専用testingを確認し、テスト自身のデータだけをトランザクションで戻す。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('testing', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(0, DB::table('reviews')->count());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    /** T-17-01：認証を要求し、外部の本人ID・期間入力を集計に採用しない。 */
    public function test_authentication_and_authenticated_reviewer_are_required(): void
    {
        $this->get('/reports')->assertRedirect(route('login'));
        $this->getJson('/reports')->assertUnauthorized();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreignBook = Book::factory()->for($other)->create();
        $ownBook = Book::factory()->for($user)->create();
        $this->reviews($user, $foreignBook, [2, 4]);
        $this->reviews($other, $foreignBook, [5, 5]);
        $this->reviews($other, $ownBook, [5]);
        $stats = $this->actingAs($user)->get('/reports?user_id='.$other->id.'&year=2099&month=1&from=2099-01-01&to=2099-01-02')->assertOk()['stats'];
        $this->assertSame(['total_reviews' => 2, 'books_read' => 1, 'average_rating' => 3.0], $stats['summary']);
        $this->assertSame([0, 1, 0, 1, 0], $stats['rating_distribution']->all());
        $this->assertSame([], $stats['top_rated_books']->all());
    }

    /** AC-17-01・03 / T-17-02・04：複数投稿は数え、ジャンルJOINの水増しを防ぐ。 */
    public function test_summary_distribution_and_each_genre_count_all_own_reviews_once(): void
    {
        $user = User::factory()->create();
        $a = Book::factory()->create(['title' => '複数ジャンルの本', 'author' => '固定著者']);
        $b = Book::factory()->create();
        $genres = Genre::factory()->count(2)->create();
        $a->genres()->attach($genres->modelKeys());
        $b->genres()->attach($genres[0]);
        $this->reviews($user, $a, [5, 4, 3]);
        $this->reviews($user, $b, [2, 1]);
        $this->reviews(User::factory()->create(), $a, [1, 1, 1]);
        $timestamps = ['created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00'];
        DB::table('favorites')->insert($timestamps + ['user_id' => $user->id, 'book_id' => $a->id]);
        DB::table('review_likes')->insert($timestamps + ['user_id' => $user->id, 'review_id' => $a->reviews()->first()->id]);
        DB::table('notifications')->insert($timestamps + ['id' => '12345678-1234-4234-8234-123456789012', 'type' => 'Tests\\ReportFixture', 'notifiable_type' => User::class, 'notifiable_id' => $user->id, 'data' => '{"message":"既存通知"}', 'read_at' => null]);
        $before = $this->snapshot();
        $response = $this->actingAs($user)->get('/reports')->assertOk()->assertViewIs('reports.index');
        $stats = $response['stats'];
        $this->assertSame(['total_reviews' => 5, 'books_read' => 2, 'average_rating' => 3.0], $stats['summary']);
        $this->assertInstanceOf(Collection::class, $stats['rating_distribution']);
        $this->assertSame([1, 1, 1, 1, 1], $stats['rating_distribution']->all());
        $this->assertSame([['id' => $a->id, 'title' => '複数ジャンルの本', 'author' => '固定著者', 'rating' => 4]], $stats['top_rated_books']->all());
        $this->assertSame([
            ['id' => $genres[1]->id, 'name' => $genres[1]->name, 'count' => 3, 'average_rating' => 4.0],
            ['id' => $genres[0]->id, 'name' => $genres[0]->name, 'count' => 5, 'average_rating' => 3.0],
        ], $stats['genre_ratings']->all());
        $this->assertSame($before, $this->snapshot());
        $this->assertCards($response, [$a->id], [$genres[1]->id, $genres[0]->id]);
        $response->assertSee('3.0')->assertSee('4.0')->assertSee('★★★★☆');
    }

    /** 0・1・5・6候補の境界で両リストの件数と連続キーを確認する。 */
    public static function candidateCounts(): array
    {
        return [[0], [1], [5], [6]];
    }

    /** AC-17-02・03 / T-17-03〜05：上限、同点ID順と0件時の表示・型を照合する。 */
    #[DataProvider('candidateCounts')]
    public function test_top_five_boundaries_and_zero_display(int $count): void
    {
        $user = User::factory()->create();
        $bookIds = $genreIds = [];
        for ($i = 0; $i < $count; $i++) {
            $book = Book::factory()->create();
            $genre = Genre::factory()->create();
            $book->genres()->attach($genre);
            $this->reviews($user, $book, [4]);
            $bookIds[] = $book->id;
            $genreIds[] = $genre->id;
        }
        $response = $this->actingAs($user)->get('/reports')->assertOk();
        $stats = $response['stats'];
        $this->assertSame($count, $stats['summary']['total_reviews']);
        $this->assertSame($count, $stats['summary']['books_read']);
        $this->assertSame([0, 0, 0, $count, 0], $stats['rating_distribution']->all());
        $this->assertSame([0, 1, 2, 3, 4], $stats['rating_distribution']->keys()->all());
        $this->assertSame(array_slice($bookIds, 0, 5), $stats['top_rated_books']->pluck('id')->all());
        $this->assertSame(array_slice($genreIds, 0, 5), $stats['genre_ratings']->pluck('id')->all());
        foreach (['top_rated_books', 'genre_ratings'] as $key) {
            $this->assertSame(array_keys(array_slice($bookIds, 0, 5)), $stats[$key]->keys()->all());
        }
        $this->assertCards($response, array_slice($bookIds, 0, 5), array_slice($genreIds, 0, 5));
        if ($count === 0) {
            $this->assertNull($stats['summary']['average_rating']);
            $response->assertSee('4星以上の書籍がありません')->assertSee('ジャンルが設定された書籍のレビューがありません');
            $xpath = $this->createDomXPath($response);
            $this->assertSame('-', trim($xpath->query('//div[contains(@class,"text-4xl") and contains(@class,"text-yellow-500")]')[0]->textContent));
            $this->assertCount(5, $xpath->query('//div[contains(@class,"h-5") and @style="width: 0%"]'));
        }
    }

    /** T-17-03・05：平均・件数・IDの優先順位と4.5の星を両TOP5で確認する。 */
    public function test_exact_mean_then_count_then_id_and_half_up_stars(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(7)->create();
        $genres = Genre::factory()->count(7)->create();
        $ratings = [[4, 5], [4, 5], [4, 4, 5, 5], [5], [4, 4, 4, 5], [4], [1, 5]];
        foreach ($books as $i => $book) {
            $book->genres()->attach($genres[$i]);
            $this->reviews($user, $book, $ratings[$i]);
        }
        $response = $this->actingAs($user)->get('/reports')->assertOk();
        $stats = $response['stats'];
        $positions = [3, 2, 0, 1, 4];
        $this->assertSame(array_map(fn ($i) => $books[$i]->id, $positions), $stats['top_rated_books']->pluck('id')->all());
        $this->assertSame(array_map(fn ($i) => $genres[$i]->id, $positions), $stats['genre_ratings']->pluck('id')->all());
        $this->assertSame([5, 5, 5, 5, 4], $stats['top_rated_books']->pluck('rating')->all());
        $this->assertSame([1, 4, 2, 2, 4], $stats['genre_ratings']->pluck('count')->all());
        $response->assertSee('4.5')->assertSee('4.3');
    }

    /** T-17-03：SQL AVGで同値となる差を5位・6位で比較し、4未満を除外する。 */
    public function test_mysql_rounded_average_never_selects_candidates_or_orders_them(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(7)->create();
        $genres = Genre::factory()->count(7)->create();
        foreach ($books as $i => $book) {
            $book->genres()->attach($genres[$i]);
            if ($i < 4) {
                $this->reviews($user, $book, [5]);
            } else {
                $this->reviews($user, $book, array_merge(array_fill(0, $i === 4 ? 25001 : 25000, 4), [$i === 6 ? 3 : 5]));
            }
        }
        $dbAverages = DB::table('reviews')->whereIn('book_id', [$books[4]->id, $books[5]->id, $books[6]->id])->selectRaw('AVG(rating) AS average')->groupBy('book_id')->pluck('average')->all();
        $this->assertSame(['4.0000', '4.0000', '4.0000'], $dbAverages);
        $stats = $this->actingAs($user)->get('/reports')->assertOk()['stats'];
        $this->assertSame([$books[0]->id, $books[1]->id, $books[2]->id, $books[3]->id, $books[5]->id], $stats['top_rated_books']->pluck('id')->all());
        $this->assertSame([$genres[0]->id, $genres[1]->id, $genres[2]->id, $genres[3]->id, $genres[5]->id], $stats['genre_ratings']->pluck('id')->all());
        // 上位候補を削除し、4未満の書籍が単独候補になっても対象外であることを確かめる。
        foreach ($books->take(6) as $book) {
            $book->delete();
        }
        $stats = $this->get('/reports')->assertOk()['stats'];
        $this->assertSame([], $stats['top_rated_books']->all());
        $this->assertSame([$genres[6]->id], $stats['genre_ratings']->pluck('id')->all());
        $this->assertSame(25001, $stats['genre_ratings'][0]['count']);
    }

    /** T-17-06：各変更直後の全集計領域へ、過去・未来を含む現在値を反映する。 */
    public function test_next_request_recalculates_after_source_changes_and_physical_deletion(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create(['title' => '変更前のタイトル', 'author' => '変更前の著者']);
        $genre = Genre::factory()->create(['name' => '変更前のジャンル']);
        $replacement = Genre::factory()->create(['name' => '差替ジャンル']);
        $book->genres()->attach($genre);
        $first = Review::factory()->for($user)->for($book)->create(['rating' => 4, 'created_at' => '2001-01-01 00:00:00']);
        $this->actingAs($user);
        $oldBook = ['id' => $book->id, 'title' => '変更前のタイトル', 'author' => '変更前の著者', 'rating' => 4];
        $oldGenre = ['id' => $genre->id, 'name' => '変更前のジャンル', 'count' => 1, 'average_rating' => 4.0];
        $this->assertReport([1, 1, 4.0], [0, 0, 0, 1, 0], [$oldBook], [$oldGenre]);

        $second = Review::factory()->for($user)->for($book)->create(['rating' => 5, 'created_at' => '2030-01-01 00:00:00']);
        $this->assertReport([2, 1, 4.5], [0, 0, 0, 1, 1], [array_replace($oldBook, ['rating' => 5])], [array_replace($oldGenre, ['count' => 2, 'average_rating' => 4.5])]);
        $first->update(['rating' => 1]);
        $this->assertReport([2, 1, 3.0], [1, 0, 0, 0, 1], [], [array_replace($oldGenre, ['count' => 2, 'average_rating' => 3.0])]);
        $first->delete();
        $this->assertReport([1, 1, 5.0], [0, 0, 0, 0, 1], [array_replace($oldBook, ['rating' => 5])], [array_replace($oldGenre, ['average_rating' => 5.0])]);

        $book->update(['title' => '現在のタイトル', 'author' => '現在の著者']);
        $genre->update(['name' => '現在のジャンル']);
        $currentBook = ['id' => $book->id, 'title' => '現在のタイトル', 'author' => '現在の著者', 'rating' => 5];
        $currentGenre = ['id' => $genre->id, 'name' => '現在のジャンル', 'count' => 1, 'average_rating' => 5.0];
        $this->assertReport([1, 1, 5.0], [0, 0, 0, 0, 1], [$currentBook], [$currentGenre]);
        $book->genres()->sync([$replacement->id]);
        $replacementGenre = ['id' => $replacement->id, 'name' => '差替ジャンル', 'count' => 1, 'average_rating' => 5.0];
        $this->assertReport([1, 1, 5.0], [0, 0, 0, 0, 1], [$currentBook], [$replacementGenre]);
        $second->delete();
        $this->assertReport([0, 0, null], [0, 0, 0, 0, 0], [], []);
        $this->reviews($user, $book, [5]);
        $this->assertReport([1, 1, 5.0], [0, 0, 0, 0, 1], [$currentBook], [$replacementGenre]);
        $this->delete(route('books.destroy', $book))->assertRedirect();
        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        $this->assertDatabaseMissing('reviews', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
        $this->assertReport([0, 0, null], [0, 0, 0, 0, 0], [], []);
    }

    /** AC-17-03 / T-17-01・05：他人の高評価があっても本人0件と利用者切替を保つ。 */
    public function test_zero_reviews_never_fall_back_to_another_user_after_switching_users(): void
    {
        $empty = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($empty)->create(['title' => '他人だけが評価した本', 'author' => '固定著者']);
        $genre = Genre::factory()->create(['name' => '他人だけの評価ジャンル']);
        $book->genres()->attach($genre);
        $this->reviews($other, $book, [4, 5]);
        $before = $this->snapshot();
        for ($i = 0; $i < 2; $i++) {
            $this->actingAs($other);
            $this->assertReport([2, 1, 4.5], [0, 0, 0, 1, 1], [
                ['id' => $book->id, 'title' => '他人だけが評価した本', 'author' => '固定著者', 'rating' => 5],
            ], [['id' => $genre->id, 'name' => '他人だけの評価ジャンル', 'count' => 2, 'average_rating' => 4.5]]);
            $this->actingAs($empty);
            $this->assertReport([0, 0, null], [0, 0, 0, 0, 0], [], []);
        }
        $this->assertSame($before, $this->snapshot());
    }

    /** AC-17-01〜03 / T-17-03・04・06：所属なしでも書籍の評価を失わない。 */
    public function test_genreless_books_stay_in_book_statistics_before_and_after_detaching_all_genres(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => 'ジャンルのない高評価本', 'author' => '固定著者']);
        $this->assertSame(0, $book->genres()->count());
        $this->reviews($user, $book, [4, 5]);
        $this->actingAs($user);
        $expectedBook = ['id' => $book->id, 'title' => 'ジャンルのない高評価本', 'author' => '固定著者', 'rating' => 5];
        $this->assertReport([2, 1, 4.5], [0, 0, 0, 1, 1], [$expectedBook], []);
        $genre = Genre::factory()->create(['name' => '一時的な所属']);
        $book->genres()->attach($genre);
        $this->assertReport([2, 1, 4.5], [0, 0, 0, 1, 1], [$expectedBook], [
            ['id' => $genre->id, 'name' => '一時的な所属', 'count' => 2, 'average_rating' => 4.5],
        ]);
        $book->genres()->detach();
        $this->assertSame(0, DB::table('book_genre')->where('book_id', $book->id)->count());
        $this->assertReport([2, 1, 4.5], [0, 0, 0, 1, 1], [$expectedBook], []);
    }

    /** AC-17-02・03 / T-17-06：対象書籍だけをWeb削除し、無関係値と6位の繰上げを保つ。 */
    public function test_web_book_deletion_preserves_unrelated_rows_and_promotes_sixth_candidates(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $books = Book::factory()->for($user)->count(6)->create();
        $genres = Genre::factory()->count(6)->create();
        $expectedBooks = $expectedGenres = [];
        foreach ($books as $i => $book) {
            $book->genres()->attach($genres[$i]);
            $this->reviews($user, $book, [4]);
            $expectedBooks[] = ['id' => $book->id, 'title' => $book->title, 'author' => $book->author, 'rating' => 4];
            $expectedGenres[] = ['id' => $genres[$i]->id, 'name' => $genres[$i]->name, 'count' => 1, 'average_rating' => 4.0];
        }
        $target = $books[0];
        $this->reviews($other, $target, [1]);
        $this->reviews($other, $books[5], [5]);
        $timestamps = ['created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00'];
        foreach ([$target, $books[5]] as $book) {
            DB::table('favorites')->insert($timestamps + ['user_id' => $other->id, 'book_id' => $book->id]);
            DB::table('review_likes')->insert($timestamps + ['user_id' => $other->id, 'review_id' => $book->reviews()->where('user_id', $user->id)->sole()->id]);
        }
        $this->actingAs($user);
        $this->assertReport([6, 6, 4.0], [0, 0, 0, 6, 0], array_slice($expectedBooks, 0, 5), array_slice($expectedGenres, 0, 5));
        $expectedRows = $this->snapshot();
        $deletedReviewIds = $target->reviews()->pluck('id')->all();
        foreach (['books', 'book_genre', 'reviews', 'favorites', 'review_likes'] as $table) {
            $expectedRows[$table] = array_values(array_filter($expectedRows[$table], fn ($row) => match ($table) {
                'books' => $row['id'] !== $target->id,
                'review_likes' => ! in_array($row['review_id'], $deletedReviewIds, true),
                default => $row['book_id'] !== $target->id,
            }));
        }
        $this->delete(route('books.destroy', $target))->assertRedirect();
        $this->assertDatabaseMissing('books', ['id' => $target->id]);
        $this->assertSame($expectedRows, $this->snapshot(), '対象書籍とCASCADE対象以外の保存値は日時を含めて保持する');
        $this->assertReport([5, 5, 4.0], [0, 0, 0, 5, 0], array_slice($expectedBooks, 1), array_slice($expectedGenres, 1));
    }

    /** 集約SELECTだけを読み取り、障害時は空レポートを返さず安全な500とする。 */
    public function test_read_only_aggregate_queries_and_safe_database_failure(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $book->genres()->attach($genre);
        $this->reviews($user, $book, [5]);
        $before = $this->snapshot();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            if (str_contains($query->sql, '`reviews`')) {
                $queries[] = $query->sql;
            }
        });
        $this->actingAs($user)->get('/reports')->assertOk();
        $this->assertCount(4, $queries);
        foreach ($queries as $sql) {
            $this->assertStringStartsWith('select ', $sql);
            $this->assertStringContainsString('COUNT(', $sql);
            $this->assertStringNotContainsString('select *', $sql);
            $this->assertStringNotContainsString('AVG(', $sql);
        }
        $this->assertSame($before, $this->snapshot());
        Log::spy();
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed) {
            if ($armed && str_contains($query->sql, 'SUM(rating) AS rating_sum')) {
                $armed = false;
                throw new QueryException('mysql', 'private-sql', ['private-input'], new \PDOException('failure'));
            }
        });
        $this->get('/reports')->assertStatus(500)->assertDontSee('private-sql')->assertDontSee('private-input')->assertDontSee('4星以上の書籍がありません');
        $this->assertFalse($armed);
        $this->assertSame($before, $this->snapshot());
        Log::shouldHaveReceived('error')->once()->with('アプリケーションで例外が発生しました。', \Mockery::on(fn ($context) => $context['route'] === 'reports' && $context['exception_type'] === QueryException::class));
    }

    /** 固定した期待値を各表示領域と厳密比較し、部分的な再集計漏れを検出する。 */
    private function assertReport(array $summary, array $distribution, array $books, array $genres): void
    {
        $stats = $this->get('/reports')->assertOk()['stats'];
        $this->assertSame(['total_reviews' => $summary[0], 'books_read' => $summary[1], 'average_rating' => $summary[2]], $stats['summary'], 'サマリー');
        $this->assertSame($distribution, $stats['rating_distribution']->all(), '評価分布');
        $this->assertSame($books, $stats['top_rated_books']->all(), '書籍TOP5');
        $this->assertSame($genres, $stats['genre_ratings']->all(), 'ジャンルTOP5の件数・平均');
    }

    /** レビューをまとめて投入し、大量データでも本人・日時を固定する。 */
    private function reviews(User $user, Book $book, array $ratings): void
    {
        foreach (array_chunk($ratings, 1000) as $chunk) {
            DB::table('reviews')->insert(array_map(fn ($rating) => ['user_id' => $user->id, 'book_id' => $book->id, 'rating' => $rating, 'comment' => '集計検証', 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00'], $chunk));
        }
    }

    /** 画面の各リストの詳細リンク・順位・表示件数を順番ごと照合する。 */
    private function assertCards($response, array $bookIds, array $genreIds): void
    {
        $xpath = $this->createDomXPath($response);
        foreach (['books' => $bookIds, 'genres' => $genreIds] as $resource => $ids) {
            $cards = $xpath->query('//main//a[starts-with(@href,"'.url('/'.$resource).'/")]');
            $this->assertCount(count($ids), $cards);
            foreach ($ids as $i => $id) {
                $this->assertSame(route($resource.'.show', $id), $cards[$i]->getAttribute('href'));
                $this->assertSame((string) ($i + 1), trim($xpath->query('./div[1]', $cards[$i])[0]->textContent));
            }
        }
    }

    /** 読取り前後で全業務表の保存列・日時・関連行を厳密に比較する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'notifications'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    }
}
