<?php

/** ISBN取得と任意項目保存の境界・外部障害・公開API互換性を検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class BookIsbnTest extends TestCase
{
    use InteractsWithRenderedHtml;

    /** testing専用DBで各変更を取り消し、実通信を禁止する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        Http::preventStrayRequests();
        $this->withoutVite();
    }

    /** 有効な手入力を独立して作成する。 */
    private function input(): array
    {
        return ['title' => '手入力の書籍', 'author' => '著者', 'genres' => [Genre::factory()->create()->id]];
    }

    /** 全業務表を取得前後で比較する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'notifications'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    /** 関連・無関係な2組で業務8表を非空にし、削除・更新の副作用も検知する。 */
    private function graph(): array
    {
        $graphs = [];
        foreach ([1, 2] as $number) {
            $owner = User::factory()->create();
            $book = Book::factory()->for($owner)->create(['description' => '保持する説明'.$number, 'image_url' => 'https://example.com/keep'.$number.'.jpg'])->fresh();
            $genres = Genre::factory()->count(2)->create();
            $book->genres()->attach($genres->modelKeys());
            $review = Review::factory()->for($owner)->for($book)->create();
            $owner->favoriteBooks()->attach($book);
            $owner->likedReviews()->attach($review);
            DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'Tests\\FixtureNotification', 'notifiable_type' => User::class, 'notifiable_id' => $owner->id, 'data' => json_encode(['book_id' => $book->id, 'message' => '保持する通知'.$number]), 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']);
            $graphs[] = [$owner, $book, $genres];
        }
        foreach (array_keys($this->snapshot()) as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table);
        }

        return $graphs[0];
    }

    /** 許可された書籍本体・紐付け以外の全保存値を比較する。 */
    private function unrelatedSnapshot(int $bookId): array
    {
        return collect(array_keys($this->snapshot()))->mapWithKeys(function ($table) use ($bookId) {
            $query = DB::table($table);
            if ($table === 'books') {
                $query->where('id', '!=', $bookId);
            } elseif ($table === 'book_genre') {
                $query->where('book_id', '!=', $bookId);
            }

            return [$table => $query->orderBy('id')->get()->toJson()];
        })->all();
    }

    /** T-15-01〜03/08：片方のみ任意となる12通りを登録・更新で検証する。 */
    public static function singleOptionalInputs(): array
    {
        $cases = [];
        foreach (['isbn', 'published_date'] as $field) {
            foreach (['omitted', '', null] as $value) {
                foreach (['POST', 'PUT'] as $method) {
                    $cases[] = [$field, $value, $method];
                }
            }
        }

        return $cases;
    }

    /** 他方の値・全書籍列・所有者・日時・ジャンル置換・対象外データを厳密比較する。 */
    #[DataProvider('singleOptionalInputs')]
    public function test_single_optional_field_preserves_other_values_and_genre_set(string $field, mixed $value, string $method): void
    {
        [$owner, $book, $oldGenres] = $this->graph();
        $this->assertNotNull($book->isbn);
        $this->assertNotNull($book->published_date);
        $newGenre = Genre::factory()->create();
        $genreIds = [$oldGenres[1]->id, $newGenre->id];
        sort($genreIds);
        $this->travelTo(now()->setDate(2030, 6, 7)->setTime(8, 9, 10));
        $input = $book->only(['title', 'author', 'isbn', 'description', 'image_url']);
        $input['published_date'] = $book->getRawOriginal('published_date');
        // 登録ISBNは既存行と重複させず、有効な他方の値として固定する。
        if ($method === 'POST') {
            $input['isbn'] = '0123456789012';
        }
        if ($value === 'omitted') {
            unset($input[$field]);
        } else {
            $input[$field] = $value;
        }
        $input['genres'] = $genreIds;
        $input['user_id'] = User::factory()->create()->id;
        $before = $this->snapshot();
        $expected = $book->getRawOriginal();
        $this->actingAs($owner)->call($method, '/books'.($method === 'PUT' ? '/'.$book->id : ''), $input)->assertSessionHasNoErrors()->assertRedirect();
        $saved = $method === 'POST' ? Book::orderByDesc('id')->firstOrFail() : $book->fresh();
        if ($method === 'POST') {
            $expected['id'] = $saved->id;
            $expected['created_at'] = '2030-06-07 08:09:10';
            $expected['isbn'] = '0123456789012';
        }
        $expected[$field] = null;
        $expected['updated_at'] = '2030-06-07 08:09:10';
        $actual = $saved->getRawOriginal();
        ksort($actual);
        ksort($expected);
        $this->assertSame($expected, $actual);
        $this->assertSame($genreIds, DB::table('book_genre')->where('book_id', $saved->id)->orderBy('genre_id')->pluck('genre_id')->all());
        // 許可変更以外は8表の全列を保持する。登録では元書籍も比較対象に残す。
        $expectedUnrelated = $before;
        foreach (['books', 'book_genre'] as $table) {
            $rows = json_decode($before[$table], true);
            $expectedUnrelated[$table] = json_encode(array_values(array_filter($rows, fn ($row) => $method === 'POST' || ($table === 'books' ? $row['id'] : $row['book_id']) !== $saved->id)));
        }
        $this->assertSame($expectedUnrelated, $this->unrelatedSnapshot($saved->id));
    }

    /** T-15-01/03/07・AC-15-01/02：省略・空欄・NULLを複数登録し、更新で消去できる。 */
    public function test_optional_web_values_save_null_without_current_date_and_allow_repeated_posts(): void
    {
        $user = User::factory()->create();
        $input = $this->input();
        $this->actingAs($user);
        foreach ([[], ['isbn' => '', 'published_date' => ''], ['isbn' => null, 'published_date' => null]] as $optional) {
            $this->post('/books', $input + $optional + ['user_id' => User::factory()->create()->id])->assertSessionHasNoErrors();
        }
        $this->assertSame(3, Book::count());
        foreach (Book::all() as $book) {
            $this->assertSame($user->id, $book->user_id);
            $this->assertNull($book->isbn);
            $this->assertNull($book->published_date);
            $this->get('/books/'.$book->id)->assertOk()->assertSee('未登録');
            $this->getJson('/api/v1/books/'.$book->id)->assertJsonPath('data.isbn', null)->assertJsonPath('data.published_date', null);
        }
        $book = Book::factory()->for($user)->create();
        $this->put('/books/'.$book->id, $input + ['isbn' => '', 'published_date' => ''])->assertSessionHasNoErrors();
        $this->assertNull($book->fresh()->getRawOriginal('published_date'));
        $edit = $this->get('/books/'.$book->id.'/edit')->assertOk();
        foreach (['isbn', 'published_date'] as $field) {
            $this->assertSame('', $this->createDomXPath($edit)->query('//input[@name="'.$field.'"]')->item(0)->getAttribute('value'));
        }
        $this->post('/books', array_replace($input, ['isbn' => '', 'published_date' => '', 'title' => str_repeat('あ', 256)]))->assertSessionHasErrors('title');
    }

    /** T-15-04：APIの必須を省略・null・空文字でも維持し、保存値を変えない。 */
    public function test_public_api_still_requires_both_optional_web_fields(): void
    {
        [, $book] = $this->graph();
        $this->withToken(User::findOrFail($book->user_id)->createToken('optional-regression')->plainTextToken);
        $input = $this->input() + ['user_id' => $book->user_id, 'isbn' => '0123456789012', 'published_date' => '2024-02-29'];
        foreach (['isbn', 'published_date'] as $field) {
            foreach (['omitted', null, ''] as $value) {
                $payload = $input;
                if ($value === 'omitted') {
                    unset($payload[$field]);
                } else {
                    $payload[$field] = $value;
                }
                foreach (['POST', 'PUT'] as $method) {
                    $before = $this->snapshot();
                    $this->json($method, '/api/v1/books'.($method === 'PUT' ? '/'.$book->id : ''), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
                    $this->assertSame($before, $this->snapshot());
                }
            }
        }
    }

    /** T-15-05・AC-15-03：先頭候補・著者・説明・画像・完全日付と送信条件を確認する。 */
    public function test_lookup_uses_first_candidate_and_never_saves(): void
    {
        [$owner] = $this->graph();
        $this->actingAs($owner);
        Book::factory()->create(['isbn' => '0123456789012']);
        config(['services.google_books.key' => 'test-only-key']);
        $info = ['title' => '外部書籍', 'authors' => ['著者A', '著者B'], 'publishedDate' => '2024-02-29', 'description' => '<p>説明 &amp; 本文</p>', 'imageLinks' => ['thumbnail' => 'https://example.com/large.jpg', 'smallThumbnail' => 'https://example.com/small.jpg']];
        Http::fake(function ($request, $options) use ($info) {
            $this->assertSame(3, $options['connect_timeout']);
            $this->assertSame(10, $options['timeout']);

            return Http::response(['items' => [['volumeInfo' => $info], ['volumeInfo' => ['title' => '後候補']]], 'totalItems' => 2]);
        });
        $before = $this->snapshot();
        $this->get('/books/isbn/0123456789012?isbn=9999999999999')->assertOk()->assertExactJson(['title' => '外部書籍', 'author' => '著者A、著者B', 'description' => '説明 & 本文', 'published_date' => '2024-02-29', 'image_url' => 'https://example.com/large.jpg']);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://www.googleapis.com/books/v1/volumes?') && $request['q'] === 'isbn:0123456789012' && $request['key'] === 'test-only-key');
        Http::assertSentCount(1);
        $this->assertSame($before, $this->snapshot());
    }

    /** T-15-06：認証を先行し、400の桁数と文字種を区別する。 */
    public function test_authentication_and_route_validation_do_not_call_google(): void
    {
        [$owner] = $this->graph();
        foreach (['bad', '0123456789012'] as $isbn) {
            $before = $this->snapshot();
            $this->get('/books/isbn/'.$isbn)->assertUnauthorized()->assertExactJson(['error' => 'ログインの有効期限が切れました。再度ログインしてください。']);
            $this->assertSame($before, $this->snapshot());
        }
        $this->get('/books/create')->assertRedirect('/login');
        $this->getJson('/books/create')->assertUnauthorized()->assertJsonMissingPath('error');
        $this->actingAs($owner);
        foreach (['123', '12345678901234'] as $isbn) {
            $before = $this->snapshot();
            $this->get('/books/isbn/'.$isbn)->assertStatus(400)->assertExactJson(['error' => 'ISBNは13桁で入力してください。']);
            $this->assertSame($before, $this->snapshot());
        }
        foreach (['123456789012a', '１２３４５６７８９０１２３', '123-567890123'] as $isbn) {
            $before = $this->snapshot();
            $this->get('/books/isbn/'.urlencode($isbn))->assertStatus(400)->assertExactJson(['error' => 'ISBNは半角数字で入力してください。']);
            $this->assertSame($before, $this->snapshot());
        }
        Http::assertNothingSent();
    }

    /** T-15-05/06：キー未設定は送信せず、欠落候補も空欄として通常保存へ渡せる。 */
    public function test_lookup_without_key_and_manual_confirmation_save(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        config(['services.google_books.key' => null]);
        Http::fake(['*' => Http::response(['items' => [['volumeInfo' => ['title' => '取得タイトル', 'authors' => ['取得著者'], 'publishedDate' => '2024-02-29']]]])]);
        $result = $this->getJson('/books/isbn/0123456789012')->assertOk()->json();
        $this->assertNull($result['image_url']);
        Http::assertSent(fn ($request) => ! isset($request['key']));
        $this->post('/books', array_replace($this->input(), $result, ['isbn' => '0123456789012', 'title' => '確認して修正']))->assertSessionHasNoErrors();
        $saved = Book::sole();
        $this->assertSame('確認して修正', $saved->title);
        $this->assertSame('取得著者', $saved->author);
        $this->assertSame('2024-02-29', $saved->getRawOriginal('published_date'));
        $this->assertSame($user->id, $saved->user_id);
    }

    public static function partialDates(): array
    {
        return [['missing'], [null], ['2024'], ['2024-02'], ['2023-02-29'], ['2024-02-30'], ['2024-2-01'], ['0000-01-01'], ['2024-02-29']];
    }

    /** T-15-06：欠落は空欄、部分日付や無効日はnullで他項目を返す。 */
    #[DataProvider('partialDates')]
    public function test_missing_fields_and_partial_dates(mixed $date): void
    {
        $this->actingAs(User::factory()->create());
        $info = ['title' => '取得タイトル', 'authors' => ['取得著者A', '取得著者B'], 'description' => '<p>取得説明 &amp; 本文</p>', 'imageLinks' => ['thumbnail' => 'ftp://example.com/a', 'smallThumbnail' => 'http://example.com/b']];
        if ($date !== 'missing') {
            $info['publishedDate'] = $date;
        }
        Http::fake(['*' => Http::response(['items' => [['volumeInfo' => $info]]])]);
        $this->getJson('/books/isbn/0123456789012')->assertOk()->assertExactJson(['title' => '取得タイトル', 'author' => '取得著者A、取得著者B', 'description' => '取得説明 & 本文', 'image_url' => 'http://example.com/b', 'published_date' => $date === '2024-02-29' ? $date : null]);
    }

    /** JSONの空オブジェクトと空配列を区別する応答例を返す。 */
    public static function rawStructures(): array
    {
        return [
            ['{"items":{}}', 500],
            ['{"items":{},"totalItems":0}', 500],
            ['{"items":[{"volumeInfo":[]}]}', 500],
            ['{"items":[{"volumeInfo":["invalid"]}]}', 500],
            ['{"items":[]}', 404],
            ['{"totalItems":0}', 404],
            ['{"items":[{"volumeInfo":{}}]}', 200],
        ];
    }

    /** T-15-05/06：正当な欠落オブジェクト・該当なしと構造不正を混同しない。 */
    #[DataProvider('rawStructures')]
    public function test_raw_json_structure_preserves_object_and_array_distinction(string $json, int $status): void
    {
        [$owner] = $this->graph();
        $this->actingAs($owner);
        Http::fake(['*' => Http::response($json, 200, ['Content-Type' => 'application/json'])]);
        $before = $this->snapshot();
        $response = $this->getJson('/books/isbn/0123456789012')->assertStatus($status);
        if ($status === 200) {
            $response->assertExactJson(['title' => '', 'author' => '', 'description' => '', 'image_url' => null, 'published_date' => null]);
        } else {
            $response->assertExactJson(['error' => $status === 404 ? '書籍が見つかりませんでした。' : '書籍情報を取得できませんでした。手入力するか、時間をおいて再度お試しください。']);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public static function failures(): array
    {
        return [
            'empty' => [['totalItems' => 0], 200, 404],
            'empty list' => [['items' => []], 200, 404],
            'json' => ['not-json', 200, 500],
            'missing structure' => [['unexpected' => true], 200, 500],
            'items scalar' => [['items' => 'bad'], 200, 500],
            'missing info' => [['items' => [[]]], 200, 500],
            'info scalar' => [['items' => [['volumeInfo' => 'bad']]], 200, 500],
            'http' => [['secret' => 'never-forward'], 503, 500],
            'forbidden' => [['error' => ['errors' => [['reason' => 'accessNotConfigured']]]], 403, 500],
            'quota' => [['error' => ['errors' => [['reason' => 'quotaExceeded']]]], 403, 429],
            'rate' => [['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], 403, 429],
            'resource exhausted' => [['error' => ['status' => 'RESOURCE_EXHAUSTED']], 403, 429],
            '429' => [[], 429, 429],
            'connection' => [null, 0, 500],
        ];
    }

    /** T-15-05/06・AC-15-04：障害分類とDB不変を確認し、手動登録・更新へ進める。 */
    #[DataProvider('failures')]
    public function test_external_failures_allow_manual_save(mixed $body, int $externalStatus, int $status): void
    {
        [$user, $book] = $this->graph();
        $input = $this->input();
        $this->actingAs($user);
        $attempts = 0;
        Http::fake(function () use (&$attempts, $externalStatus, $body) {
            $attempts++;

            return $externalStatus === 0 ? throw new ConnectionException('secret') : Http::response($body, $externalStatus);
        });
        $before = $this->snapshot();
        $message = match ($status) {
            404 => '書籍が見つかりませんでした。',
            429 => '取得回数の上限に達しました。時間をおいて再度お試しください。',
            default => '書籍情報を取得できませんでした。手入力するか、時間をおいて再度お試しください。',
        };
        $this->getJson('/books/isbn/0123456789012')->assertStatus($status)->assertExactJson(['error' => $message]);
        $this->assertSame($before, $this->snapshot());
        Http::assertSentCount($externalStatus === 0 ? 0 : 1);
        $this->assertSame(1, $attempts);
        $this->post('/books', $input)->assertSessionHasNoErrors();
        $this->put('/books/'.$book->id, $input)->assertSessionHasNoErrors();
        $this->assertSame('手入力の書籍', $book->fresh()->title);
        $this->assertNull($book->fresh()->isbn);
    }

    /** T-15-08：NULL入力でも本人認可と本体・ジャンルの全体取消しを維持する。 */
    public function test_optional_input_preserves_authorization_and_atomic_save(): void
    {
        [$owner, $book] = $this->graph();
        $input = $this->input() + ['isbn' => null, 'published_date' => null];
        $this->actingAs(User::factory()->create());
        $before = $this->snapshot();
        $this->put('/books/'.$book->id, $input)->assertForbidden();
        $this->assertSame($before, $this->snapshot());
        $this->actingAs($owner);
        // 書籍本体保存後の障害でも、本体とジャンルが部分的に残らない。
        Book::saved(fn () => throw new \RuntimeException('保存後障害'));
        try {
            foreach (['POST', 'PUT'] as $method) {
                $before = $this->snapshot();
                $this->call($method, '/books'.($method === 'PUT' ? '/'.$book->id : ''), $input)->assertStatus(500);
                $this->assertSame($before, $this->snapshot());
            }
        } finally {
            Book::flushEventListeners();
        }
    }

    /** T-15-06：上限超過を切り詰めず返し、通常保存時に拒否する。 */
    public function test_oversized_lookup_values_are_validated_when_saved_and_old_input_is_kept(): void
    {
        $this->actingAs(User::factory()->create());
        $info = ['title' => str_repeat('あ', 256), 'authors' => [str_repeat('著', 256)], 'description' => str_repeat('説', 5001), 'imageLinks' => ['thumbnail' => 'https://example.com/'.str_repeat('a', 250)]];
        Http::fake(['*' => Http::response(['items' => [['volumeInfo' => $info]]])]);
        $result = $this->getJson('/books/isbn/0123456789012')->assertOk()->json();
        $this->assertSame($info['title'], $result['title']);
        $this->assertSame($info['authors'][0], $result['author']);
        $this->assertSame($info['description'], $result['description']);
        $this->post('/books', array_replace($this->input(), $result))->assertSessionHasErrors(['title', 'author', 'description', 'image_url'])->assertSessionHasInput('title', $info['title']);
        $this->assertSame(0, Book::count());
    }
}
