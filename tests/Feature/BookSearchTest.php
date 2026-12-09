<?php

/** 公開Web書籍一覧の検索・並び替え・GET入力境界とAPI回帰を検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class BookSearchTest extends TestCase
{
    use InteractsWithRenderedHtml;

    /** testing専用MySQLを確認し、各ケースを独立したトランザクションに限定する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('testing', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(0, Book::count(), '既存データを削除せず停止する。');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    /** AC-14-01・03 / T-14-01・03：除外行を混在させ、OR・ANDと全ページの実対象を検証する。 */
    public function test_combined_filter_precedes_pagination_and_preserves_get_form(): void
    {
        $genre = Genre::factory()->create(['name' => 'B']);
        $firstGenre = Genre::factory()->create(['name' => 'A']);
        $ids = [];
        $titleRanks = [7, 2, 12, 1, 9, 3, 13, 4, 10, 5, 11, 6, 8];
        foreach (range(1, 13) as $index) {
            Book::factory()->create(['title' => 'needle除外', 'author' => '対象外']);
            $book = Book::factory()->create(['title' => sprintf('T%02d ', $titleRanks[$index - 1]).($index % 2 ? 'needle本' : '別題'), 'author' => $index % 2 ? '著者' : 'NEEDLE著者', 'created_at' => '2026-01-01']);
            $book->genres()->attach([$genre->id, $firstGenre->id]);
            $ids[$index] = $book->id;
            $this->reviews($book, [$index % 5 + 1]);
            $excluded = Book::factory()->create(['title' => '不一致', 'author' => '不一致']);
            $excluded->genres()->attach($genre);
        }
        // 期待順はfixtureの番号を明記し、実装側のソートを期待値生成へ使わない。
        $orders = [
            'newest' => [13, 12, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1],
            'oldest' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13],
            'title' => [4, 2, 6, 8, 10, 12, 1, 13, 5, 9, 11, 3, 7],
            'rating' => [9, 4, 13, 8, 3, 12, 7, 2, 11, 6, 1, 10, 5],
        ];
        foreach ([false, true] as $member) {
            if ($member) {
                $this->actingAs(User::factory()->create());
            }
            foreach ($orders as $sort => $order) {
                $expected = array_map(fn ($index) => $ids[$index], $order);
                foreach ([1, 2] as $page) {
                    $response = $this->search(['keyword' => 'needle', 'genre' => $genre->id, 'sort' => $sort, 'page' => $page === 2 ? '0002' : '1', 'unknown' => 'secret']);
                    $pageIds = array_slice($expected, ($page - 1) * 10, 10);
                    $this->assertSame($pageIds, $response['books']->pluck('id')->all(), $sort.'の検索済みページID');
                    $this->assertSame(13, $response['books']->total(), $sort.'の検索済み総件数');
                    $this->assertSame(count($pageIds), $response['books']->count(), $sort.'のページ内件数');
                    $this->assertSame([$firstGenre->id, $genre->id], $response['genres']->modelKeys());
                    $xpath = $this->createDomXPath($response);
                    $cards = $xpath->query('//main//a[.//h3]');
                    $this->assertCount(count($pageIds), $cards);
                    foreach ($pageIds as $position => $id) {
                        $this->assertSame(route('books.show', $id), $cards[$position]->getAttribute('href'));
                    }
                    $this->assertSame('needle', $xpath->query('//input[@name="keyword"]')[0]->getAttribute('value'));
                    $this->assertSame((string) $genre->id, $xpath->query('//select[@name="genre"]/option[@selected]')[0]->getAttribute('value'));
                    $this->assertSame($sort, $xpath->query('//select[@name="sort"]/option[@selected]')[0]->getAttribute('value'));
                    $this->assertCount(0, $xpath->query('//form//input[@name="page"]'));
                    parse_str(parse_url($response['books']->url($page === 1 ? 2 : 1), PHP_URL_QUERY), $link);
                    $this->assertSame(['keyword' => 'needle', 'genre' => (string) $genre->id, 'sort' => $sort, 'page' => (string) ($page === 1 ? 2 : 1)], $link);
                    $response->assertSee('href="'.route('books.index').'"', false);
                }
            }
        }
        $this->assertSame(1, $this->search(['keyword' => 'needle', 'genre' => $genre->id])['books']->currentPage());
        $this->assertSame(39, $this->search([])['books']->total());
    }

    /** AC-14-02 / T-14-02：日時・タイトルの同値順をページ境界でも確認する。 */
    public function test_database_sorts_and_default_use_exact_page_order(): void
    {
        $books = Book::factory()->count(12)->create(['title' => 'MMM', 'created_at' => '2026-01-01']);
        $old = Book::factory()->create(['title' => 'ZZZ', 'created_at' => '2025-01-01']);
        $alphabeticFirst = Book::factory()->create(['title' => 'AAA', 'created_at' => '2027-01-01']);
        $newest = Book::factory()->create(['title' => 'CCC', 'created_at' => '2028-01-01']);
        $ids = $books->modelKeys();
        foreach (['newest' => [$newest->id, $alphabeticFirst->id, ...array_reverse($ids), $old->id], 'oldest' => [$old->id, ...$ids, $alphabeticFirst->id, $newest->id], 'title' => [$alphabeticFirst->id, $newest->id, ...array_reverse($ids), $old->id]] as $sort => $expected) {
            foreach ([1, 2] as $page) {
                $this->assertSame(array_slice($expected, ($page - 1) * 10, 10), $this->search(compact('sort', 'page'))['books']->pluck('id')->all());
            }
        }
        $this->assertSame([$newest->id, $alphabeticFirst->id, ...array_slice(array_reverse($ids), 0, 8)], $this->search([])['books']->pluck('id')->all());
    }

    /** T-14-02：DB平均の有限桁差、同平均の件数非優先、未評価末尾、再集計を検証する。 */
    public function test_rating_exact_order_pagination_and_recalculation(): void
    {
        $lower = Book::factory()->create();
        $higher = Book::factory()->create();
        $this->reviews($lower, [...array_fill(0, 201, 4), 5]);
        $this->reviews($higher, [...array_fill(0, 200, 4), 5]);
        $more = Book::factory()->create();
        $less = Book::factory()->create();
        $this->reviews($more, [3, 4, 5]);
        $this->reviews($less, [4]);
        $unrated = Book::factory()->count(2)->create();
        $top = Book::factory()->count(9)->create();
        foreach ($top as $book) {
            $this->reviews($book, [5]);
        }
        $expected = [...array_reverse($top->modelKeys()), $higher->id, $lower->id, $less->id, $more->id, ...array_reverse($unrated->modelKeys())];
        foreach ([1, 2] as $page) {
            $response = $this->search(['sort' => 'rating', 'page' => $page]);
            $this->assertSame(array_slice($expected, ($page - 1) * 10, 10), $response['books']->pluck('id')->all());
            $this->assertSame(15, $response['books']->total());
            foreach ($response['books'] as $book) {
                $this->assertTrue($book->relationLoaded('genres'));
                $this->assertSame($book->reviews_count === 0, $book->reviews_avg_rating === null);
            }
        }
        $response = $this->search(['sort' => 'rating', 'page' => 2]);
        $this->assertSame('4.0', number_format($response['books'][0]->reviews_avg_rating, 1));
        $less->reviews()->update(['rating' => 5]);
        $this->assertSame($less->id, $this->search(['sort' => 'rating'])['books'][9]->id);
        $less->reviews()->delete();
        $this->assertSame([...array_reverse($unrated->modelKeys()), $less->id], array_slice($this->search(['sort' => 'rating', 'page' => 2])['books']->pluck('id')->all(), -3));
    }

    /** T-14-02：rating分岐の各カードで平均・丸め表示・星・未評価の非表示を固定値と比較する。 */
    public function test_rating_cards_render_distinct_averages_stars_and_unrated_state(): void
    {
        $fixtures = [
            [[5], 5.0, '(5.0)', '★★★★★'],
            [[4, 5], 4.5, '(4.5)', '★★★★★'],
            [[4, 4, 5], 13 / 3, '(4.3)', '★★★★☆'],
            [[2, 3], 2.5, '(2.5)', '★★★☆☆'],
            [[1], 1.0, '(1.0)', '★☆☆☆☆'],
            [[], null, null, null],
        ];
        $expected = [];
        foreach ($fixtures as $index => [$ratings, $average, $display, $stars]) {
            $book = Book::factory()->create(['title' => '表示確認'.$index]);
            if ($ratings !== []) {
                $this->reviews($book, $ratings);
            }
            $expected[] = [$book->id, $average, $display, $stars];
        }
        $response = $this->search(['sort' => 'rating']);
        $xpath = $this->createDomXPath($response);
        $cards = $xpath->query('//main//a[.//h3]');
        $this->assertCount(count($expected), $cards);
        foreach ($expected as $index => [$id, $average, $display, $stars]) {
            $card = $cards[$index];
            $book = $response['books'][$index];
            $this->assertSame($id, $book->id);
            $this->assertSame(route('books.show', $id), $card->getAttribute('href'));
            $averageNodes = $xpath->query('.//span[contains(@class,"text-sm") and contains(@class,"ml-2")]', $card);
            $starNodes = $xpath->query('.//span[contains(@class,"text-yellow-500")]', $card);
            if ($average === null) {
                $this->assertNull($book->reviews_avg_rating);
                $this->assertCount(0, $averageNodes);
                $this->assertCount(0, $starNodes);
            } else {
                $this->assertEqualsWithDelta($average, $book->reviews_avg_rating, 0.000000000001);
                $this->assertCount(1, $averageNodes);
                $this->assertCount(1, $starNodes);
                $this->assertSame($display, trim($averageNodes[0]->textContent), 'ratingカードの平均表示');
                $this->assertSame($stars, preg_replace('/\\s+/u', '', $starNodes[0]->textContent), 'ratingカードの星表示');
            }
        }
    }

    /** T-14-04：分割・trim・ワイルドカード化・文字幅同一視を行わない検索を用意する。 */
    public static function literalKeywords(): array
    {
        return [
            [' AbC ', '前 AbC 後', '前AbC後'], ['a b', 'a b', 'a---b'], [' ', '空 白', '空白'],
            ['0', '数字0', '数字'], ['%_', '記号%_', '記号xy'], ['!%_\\', '記号!%_\\後', '記号!xy後'],
            ['abc', 'ABC', 'ＡＢＣ'], ['ｶﾅ', 'ｶﾅ', 'カナ'],
        ];
    }

    /** AC-14-01 / T-14-04：検索語とフォームの値をそのまま保持する。 */
    #[DataProvider('literalKeywords')]
    public function test_literal_keyword_comparison(string $keyword, string $matching, string $excluded): void
    {
        $book = Book::factory()->create(['title' => $matching, 'author' => '著者']);
        Book::factory()->create(['title' => $excluded, 'author' => '著者']);
        $response = $this->search(['keyword' => $keyword]);
        $this->assertSame([$book->id], $response['books']->pluck('id')->all());
        $this->assertSame($keyword, $this->createDomXPath($response)->query('//input[@name="keyword"]')[0]->getAttribute('value'));
    }

    /** T-14-04：保存列上限を超える検索語もエラーにせず、フォームへ復元する。 */
    public function test_keyword_over_255_characters_is_accepted(): void
    {
        Book::factory()->create(['title' => str_repeat('語', 255)]);
        $keyword = str_repeat('語', 256);
        $response = $this->search(compact('keyword'));
        $this->assertSame([], $response['books']->pluck('id')->all());
        $this->assertSame($keyword, $this->createDomXPath($response)->query('//input[@name="keyword"]')[0]->getAttribute('value'));
    }

    /** T-14-05：不正型とIDの形式・符号・範囲境界を網羅する。 */
    public static function invalidInputs(): array
    {
        $cases = [];
        foreach (['keyword', 'genre', 'sort'] as $key) {
            $cases[] = [[$key => ['x']]];
        }
        foreach (['abc', '0', '-1', '1.5', '+1', '１', '18446744073709551616', ' 1 '] as $genre) {
            $cases[] = [['genre' => $genre]];
        }

        return $cases;
    }

    /** T-14-05：400拒否時にも保存値を変えず、APIの422と区別する。 */
    #[DataProvider('invalidInputs')]
    public function test_invalid_queries_return_400_without_writes(array $input): void
    {
        // 関連先と無関係な一式を用意し、空表の比較だけで保存値保持を判定しない。
        foreach (range(1, 2) as $index) {
            $user = User::factory()->create();
            $book = Book::factory()->for($user)->create();
            $genre = Genre::factory()->create();
            $book->genres()->attach($genre);
            $review = Review::factory()->for($book)->for($user)->create();
            $user->favoriteBooks()->attach($book);
            $user->likedReviews()->attach($review);
            DB::table('notifications')->insert([
                'id' => sprintf('00000000-0000-4000-8000-%012d', $index),
                'type' => '保存値確認通知', 'notifiable_type' => User::class, 'notifiable_id' => $user->id,
                'data' => json_encode(['book_id' => $book->id, 'message' => '保存値確認'.$index]),
                'read_at' => $index === 1 ? null : '2026-01-02 00:00:00',
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-02 00:00:00',
            ]);
        }
        $before = $this->snapshot();
        foreach ($before as $table => $rows) {
            $this->assertNotEmpty($rows, $table.'の検証データ');
        }
        $this->get('/?'.http_build_query($input))->assertStatus(400);
        $this->assertSame($before, $this->snapshot(), '400拒否前後の関連・無関係を含む全8表の保存値');
    }

    /** T-14-05：ページ補正と整数上限、他条件保持を確認する。 */
    public function test_page_sort_and_genre_boundaries(): void
    {
        $genre = Genre::factory()->create();
        $book = Book::factory()->create(['title' => 'needle']);
        $book->genres()->attach($genre);
        foreach (['', '0', '-1', '1.2', '+1', '１', '9223372036854775808', ' 2 ', ['x']] as $page) {
            $response = $this->search(['keyword' => 'needle', 'genre' => '000'.$genre->id, 'sort' => 'latest', 'page' => $page]);
            $this->assertSame([$book->id], $response['books']->pluck('id')->all());
            $this->assertSame(1, $response['books']->currentPage());
            $this->assertSame('newest', $this->createDomXPath($response)->query('//select[@name="sort"]/option[@selected]')[0]->getAttribute('value'));
            $this->assertStringContainsString('sort=newest', $response['books']->url(2));
        }
        foreach ([' oldest ', 'unknown', ''] as $sort) {
            $response = $this->search(compact('sort'));
            $this->assertSame('newest', $this->createDomXPath($response)->query('//select[@name="sort"]/option[@selected]')[0]->getAttribute('value'));
        }
        foreach (['2', (string) PHP_INT_MAX] as $page) {
            foreach (['newest', 'rating'] as $sort) {
                $response = $this->search(compact('page', 'sort'));
                $this->assertSame((int) $page, $response['books']->currentPage());
                $this->assertSame([], $response['books']->pluck('id')->all());
                $this->assertSame(1, $response['books']->total());
            }
        }
        $this->assertSame([$book->id], $this->search(['page' => '0001'])['books']->pluck('id')->all());
        $this->assertSame([], $this->search(['genre' => '18446744073709551615'])['books']->pluck('id')->all());
        $this->assertSame([$book->id], $this->search(['keyword' => '', 'genre' => '', 'sort' => ''])['books']->pluck('id')->all());
    }

    /** T-14-04：連続するWeb/APIリクエストでAPIのtrim・上限・比較を保つ。 */
    public function test_web_trim_exception_does_not_change_api_or_other_web_routes(): void
    {
        $book = Book::factory()->create(['title' => 'ABC', 'author' => '著者']);
        $this->assertSame([], $this->search(['keyword' => ' ABC '])['books']->pluck('id')->all());
        $this->getJson('/api/v1/books?'.http_build_query(['keyword' => ' ABC ']))->assertOk()->assertJsonPath('data.0.id', $book->id);
        $this->assertSame([], $this->search(['keyword' => ' ABC '])['books']->pluck('id')->all());
        $this->getJson('/api/v1/books?'.http_build_query(['keyword' => str_repeat('x', 256)]))->assertUnprocessable()->assertJsonValidationErrors('keyword');
        $this->getJson('/api/v1/books?keyword=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/books?keyword=ＡＢＣ')->assertOk()->assertJsonCount(0, 'data');
        $this->get(route('books.show', $book).'?keyword=%20ABC%20')->assertOk();
        $this->assertSame('ABC', request('keyword'));
    }

    /** 全業務表と通知の全列を主キー順で再取得し、削除も属性変更も検知する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'notifications'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    }

    /** GETリクエストで正常描画を共通確認する。 */
    private function search(array $input)
    {
        return $this->get('/?'.http_build_query($input))->assertOk();
    }

    /** 評価データを利用者1人でまとめて準備する。 */
    private function reviews(Book $book, array $ratings): void
    {
        $user = User::factory()->create();
        DB::table('reviews')->insert(array_map(fn ($rating) => ['book_id' => $book->id, 'user_id' => $user->id, 'rating' => $rating, 'comment' => '評価順', 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'], $ratings));
    }
}
