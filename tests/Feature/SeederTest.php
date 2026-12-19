<?php

/** 初期データの固定値・再実行・依存不足・途中失敗をtesting専用DBで検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\BookSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FavoriteSeeder;
use Database\Seeders\GenreSeeder;
use Database\Seeders\ReadingPlanSeeder;
use Database\Seeders\ReviewLikeSeeder;
use Database\Seeders\ReviewSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SeederTest extends TestCase
{
    private const USERS = [['山田太郎', 'yamada@example.com'], ['鈴木花子', 'suzuki@example.com'], ['田中一郎', 'tanaka@example.com'], ['佐藤美咲', 'sato@example.com'], ['高橋健太', 'takahashi@example.com']];

    private const BOOKS = [['吾輩は猫である', '夏目漱石', '9784101010014', '1905-01-01', ['小説'], '猫の視点を通して人間社会を描いた夏目漱石の小説。'], ['人を動かす', 'D・カーネギー', '9784422100524', '1936-10-01', ['ビジネス', '自己啓発'], '人との関わり方と信頼関係を築く考え方を紹介する一冊。'], ['リーダブルコード', 'Dustin Boswell', '9784873115658', '2012-06-23', ['技術書'], '読み手に意図が伝わるコードを書くための工夫を解説する技術書。'], ['7つの習慣', 'スティーブン・R・コヴィー', '9784863940246', '2013-08-30', ['ビジネス', '自己啓発'], '日々の行動と人間関係を見直すための七つの習慣を紹介する一冊。'], ['坊っちゃん', '夏目漱石', '9784101010021', '1906-04-01', ['小説'], '新任教師を主人公に、学校で起こる騒動を描いた夏目漱石の小説。'], ['サピエンス全史', 'ユヴァル・ノア・ハラリ', '9784309226712', '2016-09-08', ['歴史', '科学'], '人類の歩みを歴史と科学の観点からたどる一冊。'], ['Clean Code', 'Robert C. Martin', '9784048930598', '2017-12-18', ['技術書'], '保守しやすいコードの考え方と実践例を紹介する技術書。'], ['嫌われる勇気', '岸見一郎・古賀史健', '9784478025819', '2013-12-13', ['自己啓発'], '対話形式でアドラー心理学の考え方を紹介する一冊。'], ['火花', '又吉直樹', '9784163902302', '2015-03-11', ['小説'], 'お笑いの世界で生きる若者の交流と葛藤を描いた小説。'], ['FACTFULNESS', 'ハンス・ロスリング', '9784822289607', '2019-01-11', ['ビジネス', '科学'], 'データをもとに世界を捉えるための考え方を紹介する一冊。'], ['コンテナ物語', 'マルク・レビンソン', '9784822251468', '2007-01-18', ['ビジネス', '歴史'], 'コンテナ輸送が物流と世界経済にもたらした変化をたどる一冊。']];

    private const COMMENTS = [
        5 => ['素晴らしい本でした！', '人生が変わりました。', '何度も読み返しています。'],
        4 => ['とても参考になりました。', '読みやすくておすすめです。', '期待通りの内容でした。'],
        3 => ['普通でした。', '可もなく不可もなく。', '期待したほどではなかった。'],
        2 => ['少し期待外れでした。', '内容が薄い印象。', 'もう少し深掘りしてほしかった。'],
        1 => ['残念ながら合いませんでした。', '期待と違いました。'],
    ];

    private const TABLES = ['users', 'genres', 'books', 'book_genre', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications', 'personal_access_tokens'];

    /** 空のtesting専用DBを確認し、各テストの投入をロールバックする。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $this->assertSame('testing', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        foreach (self::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.'に既存行があるため削除せず停止します。');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () {
            Carbon::setTestNow();
            DB::rollBack();
        });
        Carbon::setTestNow(Carbon::parse('2026-12-18 16:00:00', 'UTC'));
        $this->withoutVite();
    }

    /** 拒否・再実行の前後を全保存値で比較する。 */
    private function snapshot(): array
    {
        $rows = [];
        foreach (self::TABLES as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $rows;
    }

    /** 指定利用者・指定書籍を主キーではなく自然キーで取得する。 */
    private function references(): array
    {
        $users = [];
        foreach (self::USERS as $index => [$name, $email]) {
            $users[chr(65 + $index)] = User::where('email', $email)->firstOrFail();
        }
        $books = [];
        foreach (self::BOOKS as $index => $data) {
            $books[$index + 1] = Book::where('isbn', $data[2])->firstOrFail();
        }

        return [$users, $books];
    }

    /** T-20-02・04：今回分だけで本ごとの配分・本文・いいね全組を照合する。 */
    private function assertReviewBatch(array $ids, bool $withLikes = true): void
    {
        [$users, $books] = $this->references();
        $this->assertGreaterThanOrEqual(22, count($ids));
        $this->assertLessThanOrEqual(44, count($ids));
        $this->assertCount(count($ids), array_unique($ids));
        $reviews = Review::with('likedByUsers')->whereIn('id', $ids)->get()->keyBy('id');
        $this->assertCount(count($ids), $reviews);
        foreach ($books as $book) {
            $group = $reviews->where('book_id', $book->id);
            $this->assertGreaterThanOrEqual(2, $group->count());
            $this->assertLessThanOrEqual(4, $group->count());
            $this->assertCount($group->count(), $group->pluck('user_id')->unique()->all());
        }
        $userIds = array_map(fn ($user) => $user->id, $users);
        foreach ($ids as $index => $id) {
            $review = $reviews[$id];
            $this->assertContains($review->user_id, $userIds);
            $this->assertContains($review->book_id, array_map(fn ($book) => $book->id, $books));
            $this->assertIsInt($review->rating);
            $this->assertGreaterThanOrEqual(1, $review->rating);
            $this->assertLessThanOrEqual(5, $review->rating);
            $this->assertContains($review->comment, self::COMMENTS[$review->rating]);
            $others = array_values(array_filter($userIds, fn ($id) => $id !== $review->user_id));
            $this->assertEqualsCanonicalizing($withLikes ? array_slice($others, 0, $index % 4) : [], $review->likedByUsers->pluck('id')->all());
        }
    }

    /** T-20-01・02：独立プロセスで制御した抽選結果が実保存値へ反映される。 */
    public function test_controlled_draws_are_saved_for_owners_authors_counts_ratings_and_comments(): void
    {
        $before = $this->snapshot();
        $connection = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, base_path('tests/Support/SeederRandomProcess.php')], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => 'testing',
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
            'DB_URL' => '', 'DATABASE_URL' => '',
        ], null, 20);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
        $actual = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $expectedBooks = [];
        $expectedReviews = [];
        foreach (self::BOOKS as $index => $book) {
            $expectedBooks[] = ['isbn' => $book[2], 'owner_email' => 'random-owner@example.com'];
            $authors = $index % 2 === 0 ? ['sato@example.com', 'takahashi@example.com'] : ['suzuki@example.com', 'tanaka@example.com', 'sato@example.com', 'takahashi@example.com'];
            foreach ($authors as $position => $email) {
                $expectedReviews[] = ['isbn' => $book[2], 'email' => $email, 'rating' => $position % 2 === 0 ? 1 : 5];
            }
        }
        $this->assertSame($expectedBooks, $actual['books'], '制御した所有者の抽選結果が保存されていません。');
        $this->assertSame($expectedReviews, array_map(fn ($review) => array_diff_key($review, ['comment' => true]), $actual['reviews']), '制御した件数・投稿者・評価が保存されていません。');
        foreach ($actual['reviews'] as $index => $review) {
            $this->assertContains($review['comment'], self::COMMENTS[$expectedReviews[$index]['rating']]);
        }
        $this->assertSame($before, $this->snapshot(), '子プロセスの投入が残っています。');
    }

    /** T-20-01〜05：単独責務・依存順と固定書籍等の維持を確認する。 */
    public function test_initial_seeders_only_write_owned_tables_and_match_all_samples(): void
    {
        $ownership = [UserSeeder::class => ['users'], GenreSeeder::class => ['genres'], BookSeeder::class => ['books', 'book_genre'], ReviewSeeder::class => ['reviews'], FavoriteSeeder::class => ['favorites'], ReviewLikeSeeder::class => ['review_likes'], ReadingPlanSeeder::class => ['reading_plans']];
        $reviewIds = [];
        foreach ($ownership as $class => $owned) {
            $before = $this->snapshot();
            if ($class === ReviewSeeder::class) {
                $reviewIds = (new ReviewSeeder)->run();
            } elseif ($class === ReviewLikeSeeder::class) {
                (new ReviewLikeSeeder)->run($reviewIds);
            } else {
                $this->seed($class);
            }
            $after = $this->snapshot();
            foreach (array_diff(self::TABLES, $owned) as $table) {
                $this->assertSame($before[$table], $after[$table], $class.'が担当外の'.$table.'を変更');
            }
        }
        $beforeRetry = $this->snapshot();
        Carbon::setTestNow(Carbon::now()->addHour());
        (new ReviewLikeSeeder)->run($reviewIds);
        $this->assertSame($beforeRetry, $this->snapshot());
        $this->assertSame([5, 10, 11, 16, 19, 6], array_map(fn ($table) => DB::table($table)->count(), ['users', 'genres', 'books', 'book_genre', 'favorites', 'reading_plans']));
        $this->assertSame(['小説', 'ビジネス', '技術書', '自己啓発', 'エッセイ', '歴史', '科学', '芸術', '料理', '旅行'], Genre::orderBy('id')->pluck('name')->all());
        [$users, $books] = $this->references();
        foreach (self::USERS as [$name, $email]) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertSame($name, $user->name);
            $this->assertNotSame('password', $user->password);
            $this->assertTrue(Hash::check('password', $user->password));
        }
        foreach (self::BOOKS as $index => [$title, $author, $isbn, $date, $genres, $description]) {
            $book = $books[$index + 1];
            $this->assertSame([$title, $author, $isbn, $date, $description, 'https://placehold.co/200x300/e2e8f0/475569?text='.($index + 1)], [$book->title, $book->author, $book->isbn, $book->getRawOriginal('published_date'), $book->description, $book->image_url]);
            $this->assertContains($book->user_id, array_map(fn ($user) => $user->id, $users));
            $this->assertEqualsCanonicalizing($genres, $book->genres()->pluck('name')->all());
        }
        $this->assertReviewBatch($reviewIds);
        $favorites = ['A' => [1, 3, 6], 'B' => [2, 4, 8, 10], 'C' => [1, 3, 6, 9, 11], 'D' => [4, 5, 7], 'E' => [2, 7, 9, 11]];
        foreach ($favorites as $letter => $numbers) {
            $this->assertEqualsCanonicalizing(array_map(fn ($number) => $books[$number]->id, $numbers), $users[$letter]->favoriteBooks()->pluck('books.id')->all());
        }
    }

    /** AC-20-01の自動確認：実CLI投入の11冊を全ページで確認する。 */
    public function test_database_seeder_supports_cli_and_the_eleven_books_paginate_ten_and_one(): void
    {
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertExitCode(0);
        $this->assertReviewBatch(Review::orderBy('id')->pluck('id')->all());
        $this->assertSame(6, ReadingPlan::count());
        $shown = [];
        foreach ([1 => 10, 2 => 1] as $page => $count) {
            $response = $this->get('/?page='.$page)->assertOk();
            $paginator = $response->viewData('books');
            $this->assertSame(11, $paginator->total());
            $this->assertSame($count, $paginator->count());
            foreach ($paginator as $book) {
                $response->assertSee($book->title);
                $shown[] = $book->isbn;
                $detail = $this->get(route('books.show', $book))->assertOk();
                $detail->assertSee($book->title);
                $reviews = $detail->viewData('book')->reviews;
                $this->assertEqualsCanonicalizing($book->reviews()->pluck('id')->all(), $reviews->pluck('id')->all());
                foreach ($reviews as $review) {
                    $detail->assertSee($review->comment);
                }
            }
        }
        $this->assertEqualsCanonicalizing(array_column(self::BOOKS, 2), $shown);
        $this->assertSame(count($shown), count(array_unique($shown)));
    }

    /** T-3-15：5名の共通パスワードと認証の回帰を確認する。 */
    public function test_all_five_seeded_users_can_log_in(): void
    {
        $this->seed(DatabaseSeeder::class);
        foreach (self::USERS as [$name, $email]) {
            $this->post('/login', ['email' => $email, 'password' => 'password'])->assertRedirect('/');
            $this->assertAuthenticatedAs(User::where('email', $email)->firstOrFail());
            $this->get('/')->assertOk()->assertSee($name);
            $this->post('/logout')->assertRedirect('/login');
            $this->assertGuest();
        }
    }

    /** T-20-01・06：既存値・所有者を保持し、ジャンル集合だけを再同期する。 */
    public function test_existing_values_are_preserved_and_book_genres_are_resynchronized(): void
    {
        $first = User::factory()->create(['email' => 'first@example.com', 'name' => '既存利用者']);
        $yamada = User::factory()->create(['email' => 'yamada@example.com', 'name' => '変更済み山田', 'password' => 'existing-password']);
        $userBefore = $yamada->fresh()->getAttributes();
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        foreach (Book::all() as $book) {
            $this->assertContains($book->user_id, User::pluck('id')->all());
        }
        $book = Book::where('isbn', self::BOOKS[0][2])->firstOrFail();
        $book->update(['user_id' => $first->id, 'title' => '編集済み', 'author' => '既存著者', 'published_date' => '2000-02-03', 'image_url' => null, 'description' => '編集済み説明']);
        $bookBefore = $book->fresh()->getAttributes();
        $book->genres()->sync(Genre::whereIn('name', ['科学', '芸術'])->pluck('id')->all());
        $before = $this->snapshot();
        Carbon::setTestNow(Carbon::now()->addHour());
        $this->seed([UserSeeder::class, GenreSeeder::class]);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($userBefore, $yamada->fresh()->getAttributes());
        Carbon::setTestNow(Carbon::now()->addHour());
        $this->seed(BookSeeder::class);
        $this->assertSame($bookBefore, $book->fresh()->getAttributes());
        $this->assertSame($before['books'], $this->snapshot()['books']);
        $this->assertSame(['小説'], $book->genres()->pluck('name')->all());
        $this->assertSame(6, User::count());
        $this->assertSame(10, Genre::count());
        $this->assertSame(11, Book::count());
    }

    /** T-20-01：Book単独は指定メール以外の利用者も準備済み候補として扱う。 */
    public function test_book_seeder_can_use_a_non_sample_user_collection(): void
    {
        $user = User::factory()->create(['id' => 700, 'email' => 'owner@example.com']);
        $this->seed([GenreSeeder::class, BookSeeder::class]);
        $this->assertSame([$user->id], Book::pluck('user_id')->unique()->values()->all());
    }

    /** T-20-06：通常投稿と過去投入分の全保存値を保ち、今回分だけを追加する。 */
    public function test_reseeding_adds_reviews_preserves_existing_pairs_and_ignores_other_reviews(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$users, $books] = $this->references();
        $other = Review::create(['book_id' => $books[1]->id, 'user_id' => $users['A']->id, 'rating' => 1, 'comment' => '通常の別レビュー']);
        $users['A']->favoriteBooks()->attach($books[11]);
        $firstReview = Review::orderBy('id')->firstOrFail();
        $firstReview->likedByUsers()->attach(array_map(fn ($user) => $user->id, $users));
        $other->likedByUsers()->attach($users['A']);
        $sample = Review::orderBy('id')->skip(1)->firstOrFail();
        $similar = Review::create(['book_id' => $sample->book_id, 'user_id' => $sample->user_id, 'rating' => $sample->rating, 'comment' => $sample->comment.' ']);
        $identical = Review::create(['book_id' => $sample->book_id, 'user_id' => $sample->user_id, 'rating' => $sample->rating, 'comment' => $sample->comment]);
        $existingIdentical = Review::create(['book_id' => $sample->book_id, 'user_id' => $sample->user_id, 'rating' => $sample->rating, 'comment' => $sample->comment]);
        $existingIdentical->likedByUsers()->attach($users['E']);
        $sample->likedByUsers()->detach();
        $users['A']->notifications()->create(['id' => '71a40000-0000-4000-8000-000000000001', 'type' => 'SeederTest', 'data' => ['title' => '保持する通知', 'body' => 'Seeder対象外'], 'read_at' => null]);
        $users['B']->createToken('Seeder再実行で保持するトークン');
        $before = $this->snapshot();
        $this->assertNotEmpty($before['notifications']);
        $this->assertNotEmpty($before['personal_access_tokens']);
        Carbon::setTestNow(Carbon::now()->addHour());
        $this->seed(FavoriteSeeder::class);
        $this->assertSame($before, $this->snapshot());
        Carbon::setTestNow(Carbon::now()->addHour());
        $this->seed(DatabaseSeeder::class);
        $after = $this->snapshot();
        foreach (['users', 'genres', 'books', 'book_genre', 'favorites', 'notifications', 'personal_access_tokens'] as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
        foreach (['reviews', 'reading_plans'] as $table) {
            $ids = array_column($before[$table], 'id');
            $this->assertSame($before[$table], array_values(array_filter($after[$table], fn ($row) => in_array($row['id'], $ids, true))));
        }
        $beforeReviewIds = array_column($before['reviews'], 'id');
        $this->assertSame($before['review_likes'], array_values(array_filter($after['review_likes'], fn ($row) => in_array($row['review_id'], $beforeReviewIds, true))));
        $newIds = Review::whereNotIn('id', $beforeReviewIds)->orderBy('id')->pluck('id')->all();
        $this->assertReviewBatch($newIds);
        $this->assertCount(count($before['reading_plans']) + 6, $after['reading_plans']);
        $this->assertSame([$users['A']->id], $other->likedByUsers()->pluck('users.id')->all());
        $this->assertSame(0, $similar->likedByUsers()->count());
        $this->assertSame(0, $identical->likedByUsers()->count());
        $this->assertSame([$users['E']->id], $existingIdentical->likedByUsers()->pluck('users.id')->all());
    }

    /** T-20-04・06：今回の乱数結果と完全一致する通常投稿も対象へ混ぜず、実採番IDを渡す。 */
    public function test_current_sample_matches_remain_outside_explicit_targets_even_when_they_consume_ids(): void
    {
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        [$users] = $this->references();
        $normalReviews = [];
        $normalLikes = [];
        $original = Review::getEventDispatcher();
        Review::setEventDispatcher(clone $original);
        Review::creating(function ($review) use (&$normalReviews, &$normalLikes, $users) {
            // 実際のサンプル作成より先にIDを使う、通常投稿相当の別行を用意する。
            $timestamp = Carbon::now()->toDateTimeString();
            $id = DB::table('reviews')->insertGetId(array_merge($review->getAttributes(), ['created_at' => $timestamp, 'updated_at' => $timestamp]));
            $normalReviews[] = (array) DB::table('reviews')->find($id);
            if (count($normalReviews) % 2 === 0) {
                $likeId = DB::table('review_likes')->insertGetId(['user_id' => $users['E']->id, 'review_id' => $id, 'created_at' => $timestamp, 'updated_at' => $timestamp]);
                $normalLikes[] = (array) DB::table('review_likes')->find($likeId);
            }
        });
        try {
            $this->seed(DatabaseSeeder::class);
        } finally {
            Review::setEventDispatcher($original);
        }
        $normalIds = array_column($normalReviews, 'id');
        $this->assertNotEmpty($normalIds);
        $this->assertSame($normalReviews, DB::table('reviews')->whereIn('id', $normalIds)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame($normalLikes, DB::table('review_likes')->whereIn('review_id', $normalIds)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $actualIds = Review::whereNotIn('id', $normalIds)->orderBy('id')->pluck('id')->all();
        $this->assertCount(count($normalIds), $actualIds);
        $this->assertReviewBatch($actualIds);
        foreach ($actualIds as $index => $id) {
            $actual = (array) DB::table('reviews')->find($id);
            unset($actual['id']);
            $normal = $normalReviews[$index];
            unset($normal['id']);
            $this->assertSame($normal, $actual);
        }
    }

    /** 日本時間の日付・年越しを明示する独立期待値を返す。 */
    public static function planDates(): array
    {
        return [
            'tokyo-ahead' => ['2026-12-18 16:00:00', ['2026-12-22', '2026-12-19', '2026-12-16', '2026-12-26', '2026-12-09', '2026-12-24'], '2026-12-13 15:00:00'],
            'new-year' => ['2026-12-31 15:30:00', ['2027-01-04', '2027-01-01', '2026-12-29', '2027-01-08', '2026-12-22', '2027-01-06'], '2026-12-26 15:00:00'],
        ];
    }

    /**
     * AC-20-02・03／T-20-03・07：自然キー、Tokyo日付・UTC完了日時と本人範囲を確認する。
     *
     * @dataProvider planDates
     */
    public function test_reading_plans_follow_tokyo_dates_and_preserve_six_scenarios(string $now, array $dates, string $completed): void
    {
        Carbon::setTestNow(Carbon::parse($now, 'UTC'));
        $outside = User::factory()->create(['id' => 801, 'email' => 'outside@example.com']);
        Book::factory()->create(['id' => 901, 'user_id' => $outside->id]);
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        [$users, $books] = $this->references();
        $users['A']->update(['name' => '名前を変更した利用者']);
        Book::query()->update(['user_id' => $users['A']->id]);
        User::whereIn('id', [$users['C']->id, $users['D']->id, $users['E']->id])->delete();
        Book::whereIn('isbn', array_column(array_slice(self::BOOKS, 6), 2))->delete();
        $before = $this->snapshot();
        $this->seed(ReadingPlanSeeder::class);
        $plans = ReadingPlan::orderBy('id')->get();
        $this->assertCount(6, $plans);
        foreach ($plans as $index => $plan) {
            $this->assertSame([$users[$index === 5 ? 'B' : 'A']->id, $books[$index + 1]->id, $dates[$index], $index === 4 ? 'completed' : 'in_progress', $index === 4 ? $completed : null], [$plan->user_id, $plan->book_id, $plan->getRawOriginal('target_date'), $plan->getRawOriginal('status'), $plan->getRawOriginal('completed_at')]);
        }
        $this->assertCount(6, $plans->pluck('book_id')->unique()->all());
        $this->assertGreaterThan(6, $plans->first()->book_id);
        $after = $this->snapshot();
        foreach (array_diff(self::TABLES, ['reading_plans']) as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
        $this->actingAs($users['A'])->get(route('reading-plans.index'))->assertOk()->assertViewHas('readingPlans', fn ($shown) => $shown->count() === 5);
        $this->get(route('reading-plans.edit', $plans[5]))->assertForbidden();
        $this->actingAs($users['B'])->get(route('reading-plans.index'))->assertOk()->assertViewHas('readingPlans', fn ($shown) => $shown->count() === 1);
        $this->assertSame($after, $this->snapshot());
        Carbon::setTestNow(Carbon::now()->addHour());
        $this->seed(ReadingPlanSeeder::class);
        $this->assertSame(12, ReadingPlan::count());
        $this->assertSame($after['reading_plans'], DB::table('reading_plans')->whereIn('id', $plans->pluck('id'))->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
    }

    /** T-20-03：実行途中の年越しがあっても実行開始時の基準日を全件で共有する。 */
    public function test_reading_plan_date_is_captured_once_before_the_first_write(): void
    {
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-31 14:59:59', 'UTC'));
        $this->observeQueries(function ($event) {
            if (str_starts_with(strtolower($event->sql), 'insert into `reading_plans`')) {
                Carbon::setTestNow(Carbon::parse('2026-12-31 15:00:01', 'UTC'));
            }
        }, fn () => $this->seed(ReadingPlanSeeder::class));
        $this->assertSame(['2027-01-03', '2026-12-31', '2026-12-28', '2027-01-07', '2026-12-21', '2027-01-05'], ReadingPlan::orderBy('id')->get()->map(fn ($plan) => $plan->getRawOriginal('target_date'))->all());
        $this->assertSame('2026-12-25 15:00:00', ReadingPlan::orderBy('id')->skip(4)->firstOrFail()->getRawOriginal('completed_at'));
    }

    /** 依存不足と準備するSeederを返す。 */
    public static function missingDependencies(): array
    {
        $base = [UserSeeder::class, GenreSeeder::class, BookSeeder::class];

        return [
            'book-user' => [BookSeeder::class, [], '利用者', null],
            'book-last-genre' => [BookSeeder::class, $base, '旅行', 'genre'],
            'review-users' => [ReviewSeeder::class, [], '利用者', null],
            'review-last-user' => [ReviewSeeder::class, $base, '利用者 takahashi@example.com', 'user'],
            'review-last-book' => [ReviewSeeder::class, $base, '9784822251468', 'book'],
            'favorite-users' => [FavoriteSeeder::class, [], '利用者', null],
            'favorite-last-user' => [FavoriteSeeder::class, $base, '利用者 takahashi@example.com', 'user'],
            'favorite-last-book' => [FavoriteSeeder::class, $base, '9784822251468', 'book'],
            'like-unassigned-empty' => [ReviewLikeSeeder::class, [], '対象ID', null],
            'like-unassigned-existing' => [ReviewLikeSeeder::class, [DatabaseSeeder::class], '対象ID', null],
            'like-last-user' => [ReviewLikeSeeder::class, [DatabaseSeeder::class], '利用者 takahashi@example.com', 'user'],
            'like-last-book' => [ReviewLikeSeeder::class, [DatabaseSeeder::class], '9784822251468', 'book'],
            'like-last-review' => [ReviewLikeSeeder::class, [DatabaseSeeder::class], '今回作成したレビュー行', 'review'],
            'plan-users' => [ReadingPlanSeeder::class, [], '利用者 yamada@example.com', null],
            'plan-last-user' => [ReadingPlanSeeder::class, $base, '利用者 suzuki@example.com', 'plan-user'],
            'plan-last-book' => [ReadingPlanSeeder::class, $base, '9784309226712', 'plan-book'],
        ];
    }

    /**
     * T-20-05：最後の依存不足も書込み前に拒否し、自動補完しない。
     *
     * @dataProvider missingDependencies
     */
    public function test_missing_dependencies_are_rejected_before_any_write(string $class, array $prepare, string $reason, ?string $missing): void
    {
        $this->seed($prepare);
        $reviewIds = $class === ReviewLikeSeeder::class && $missing !== null ? Review::orderBy('id')->pluck('id')->all() : [];
        if ($missing === 'genre') {
            Genre::where('name', '旅行')->delete();
        } elseif (in_array($missing, ['book', 'plan-book'], true)) {
            Book::where('isbn', $missing === 'book' ? '9784822251468' : '9784309226712')->delete();
        } elseif ($missing === 'review') {
            Review::orderByDesc('id')->firstOrFail()->delete();
        } elseif (in_array($missing, ['user', 'plan-user'], true)) {
            $owner = User::where('email', 'yamada@example.com')->firstOrFail();
            Book::query()->update(['user_id' => $owner->id]);
            User::where('email', $missing === 'user' ? 'takahashi@example.com' : 'suzuki@example.com')->firstOrFail()->delete();
            $this->assertSame(11, Book::count());
        }
        $before = $this->snapshot();
        $writes = 0;
        $this->observeQueries(function ($event) use (&$writes) {
            if (preg_match('/^(insert|update|delete) /i', $event->sql)) {
                $writes++;
            }
        }, function () use ($class, $reason, $reviewIds) {
            try {
                if ($class === ReviewLikeSeeder::class && $reviewIds !== []) {
                    (new ReviewLikeSeeder)->run($reviewIds);
                } else {
                    $this->seed($class);
                }
                $this->fail('依存不足なのに成功しました。');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString($class, $exception->getMessage());
                $this->assertStringContainsString('不足', $exception->getMessage());
                $this->assertStringContainsString($reason, $exception->getMessage());
            }
        });
        $this->assertSame(0, $writes);
        $this->assertSame($before, $this->snapshot());
    }

    /** T-20-04：固定32件に依存せず、明示した対象一覧の順番だけでいいねを割り当てる。 */
    public function test_like_seeder_accepts_variable_explicit_targets_in_the_given_order(): void
    {
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        $createdIds = (new ReviewSeeder)->run();
        $ids = [$createdIds[count($createdIds) - 1], $createdIds[0]];
        [$users] = $this->references();
        $before = $this->snapshot();
        (new ReviewLikeSeeder)->run($ids);
        $first = Review::findOrFail($ids[0]);
        $second = Review::findOrFail($ids[1]);
        $this->assertSame(0, $first->likedByUsers()->count());
        $otherUserIds = array_values(array_filter(array_map(fn ($user) => $user->id, $users), fn ($id) => $id !== $second->user_id));
        $this->assertSame([$otherUserIds[0]], $second->likedByUsers()->pluck('users.id')->all());
        $this->assertSame(1, DB::table('review_likes')->count());
        $after = $this->snapshot();
        foreach (array_diff(self::TABLES, ['review_likes']) as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
        Carbon::setTestNow(Carbon::now()->addHour());
        (new ReviewLikeSeeder)->run($ids);
        $this->assertSame($after, $this->snapshot());
    }

    /** T-20-05：先送りID・消失・重複・対象外投稿者書籍を一部書込み前に拒否する。 */
    public function test_explicit_targets_are_checked_completely_before_likes_are_written(): void
    {
        $this->seed([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
        $seeder = new ReviewLikeSeeder;
        $outsideUser = User::factory()->create();
        $outsideBook = Book::factory()->create(['user_id' => $outsideUser->id]);
        foreach (['future', 'deleted', 'duplicate', 'outside-user', 'outside-book'] as $scenario) {
            $ids = $scenario === 'future' ? [PHP_INT_MAX] : (new ReviewSeeder)->run();
            if ($scenario === 'deleted') {
                Review::findOrFail(end($ids))->delete();
            } elseif ($scenario === 'duplicate') {
                $ids[] = $ids[0];
            } elseif ($scenario === 'outside-user') {
                Review::findOrFail(end($ids))->update(['user_id' => $outsideUser->id]);
            } elseif ($scenario === 'outside-book') {
                Review::findOrFail(end($ids))->update(['book_id' => $outsideBook->id]);
            }
            $before = $this->snapshot();
            $writes = 0;
            $this->observeQueries(function ($event) use (&$writes) {
                if (preg_match('/^(insert|update|delete) /i', $event->sql)) {
                    $writes++;
                }
            }, function () use ($seeder, $ids) {
                try {
                    $seeder->run($ids);
                    $this->fail('無効な対象IDで成功しました。');
                } catch (RuntimeException $exception) {
                    $this->assertStringContainsString('今回作成したレビュー', $exception->getMessage());
                }
            });
            $this->assertSame(0, $writes);
            $this->assertSame($before, $this->snapshot());
            try {
                $seeder->run();
                $this->fail('前回の対象が再利用されました。');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('対象ID', $exception->getMessage());
            }
            $this->assertSame($before, $this->snapshot());
        }
        $beforeIds = Review::pluck('id')->all();
        $this->seed(DatabaseSeeder::class);
        $this->assertReviewBatch(Review::whereNotIn('id', $beforeIds)->orderBy('id')->pluck('id')->all());
        $this->assertSame(0, DB::table('review_likes')->whereIn('review_id', $beforeIds)->count());
    }

    /** クエリ監視を対象操作内に限定し、次のテストへ持ち越さない。 */
    private function observeQueries(callable $listener, callable $operation): void
    {
        $connection = DB::connection();
        $original = $connection->getEventDispatcher();
        $connection->setEventDispatcher(clone $original);
        DB::listen($listener);
        try {
            $operation();
        } finally {
            $connection->setEventDispatcher($original);
        }
    }

    /** 全体と各Seeder単独の途中失敗を返す。 */
    public static function failedSeeders(): array
    {
        return array_map(fn ($class) => [$class], [UserSeeder::class, GenreSeeder::class, BookSeeder::class, ReviewSeeder::class, FavoriteSeeder::class, ReviewLikeSeeder::class, ReadingPlanSeeder::class, DatabaseSeeder::class]);
    }

    /**
     * T-20-05：SQL実行後の障害で全体／個別の保存値と既存関連を復元する。
     *
     * @dataProvider failedSeeders
     */
    public function test_partial_failures_roll_back_the_whole_invocation(string $class): void
    {
        $this->seed(DatabaseSeeder::class);
        [$users, $books] = $this->references();
        $table = match ($class) {
            UserSeeder::class => 'users', GenreSeeder::class => 'genres', BookSeeder::class => 'books',
            ReviewSeeder::class => 'reviews', FavoriteSeeder::class => 'favorites',
            ReadingPlanSeeder::class, DatabaseSeeder::class => 'reading_plans', default => 'review_likes',
        };
        if ($class === UserSeeder::class || $class === DatabaseSeeder::class) {
            Book::query()->update(['user_id' => $users['A']->id]);
            $users['D']->delete();
            $users['E']->delete();
        }
        if ($class === GenreSeeder::class) {
            Genre::whereIn('name', ['エッセイ', '芸術', '料理', '旅行'])->delete();
        }
        if ($class === BookSeeder::class) {
            $books[10]->delete();
            $books[11]->delete();
        }
        if ($class === BookSeeder::class || $class === DatabaseSeeder::class) {
            $books[1]->update(['title' => '保持する既存値']);
            $books[1]->genres()->sync(Genre::where('name', '芸術')->pluck('id')->all());
        }
        if ($class === FavoriteSeeder::class) {
            DB::table('favorites')->delete();
            $users['A']->favoriteBooks()->attach($books[11]);
        }
        if ($class === ReviewLikeSeeder::class || $class === DatabaseSeeder::class) {
            DB::table('review_likes')->delete();
            Review::orderBy('id')->firstOrFail()->likedByUsers()->attach($users['A']);
        }
        $reviewIds = $class === ReviewLikeSeeder::class ? (new ReviewSeeder)->run() : [];
        $before = $this->snapshot();
        $writes = 0;
        $this->observeQueries(function ($event) use ($table, $before, &$writes) {
            if (str_starts_with(strtolower($event->sql), 'insert into `'.$table.'`') && ++$writes === 2) {
                $this->assertSame(count($before[$table]) + 2, DB::table($table)->count());
                throw new RuntimeException('テスト用の途中障害');
            }
        }, function () use ($class, $reviewIds) {
            try {
                if ($class === ReviewLikeSeeder::class) {
                    (new ReviewLikeSeeder)->run($reviewIds);
                } else {
                    $this->seed($class);
                }
                $this->fail('途中障害が呼び出し元へ返りませんでした。');
            } catch (RuntimeException $exception) {
                $this->assertSame('テスト用の途中障害', $exception->getMessage());
            }
        });
        $this->assertSame(2, $writes);
        $this->assertSame($before, $this->snapshot());
        if (in_array($class, [ReviewSeeder::class, ReviewLikeSeeder::class, ReadingPlanSeeder::class, DatabaseSeeder::class], true)) {
            try {
                $this->seed(ReviewLikeSeeder::class);
                $this->fail('失敗した実行の対象が持ち越されました。');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('対象ID', $exception->getMessage());
            }
            $this->assertSame($before, $this->snapshot());
            $this->seed(DatabaseSeeder::class);
            $after = $this->snapshot();
            foreach (['reviews', 'reading_plans'] as $table) {
                $previousIds = array_column($before[$table], 'id');
                $this->assertSame($before[$table], array_values(array_filter($after[$table], fn ($row) => in_array($row['id'], $previousIds, true))));
            }
            $previousIds = array_column($before['reviews'], 'id');
            $this->assertSame($before['review_likes'], array_values(array_filter($after['review_likes'], fn ($row) => in_array($row['review_id'], $previousIds, true))));
            $this->assertReviewBatch(Review::whereNotIn('id', $previousIds)->orderBy('id')->pluck('id')->all());
            $this->assertCount(count($before['reading_plans']) + 6, $after['reading_plans']);
        }
    }
}
