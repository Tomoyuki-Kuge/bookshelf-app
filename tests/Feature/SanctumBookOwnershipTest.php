<?php

/** 実Bearerによる所有者固定・期限・判定順序と保存直前の失効を検証する。 */

namespace Tests\Feature;

use App\Http\Requests\Api\BookSaveRequest;
use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsApiBusinessGraph;
use Tests\TestCase;

class SanctumBookOwnershipTest extends TestCase
{
    use BuildsApiBusinessGraph;

    private User $owner;

    private User $other;

    private Book $book;

    private array $input;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        DB::beginTransaction();
        $this->travelTo(now()->startOfSecond());
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        $this->book = Book::factory()->for($this->owner)->create();
        $genre = Genre::factory()->create();
        $this->book->genres()->attach($genre);
        $review = Review::factory()->for($this->book)->for($this->other)->create();
        $this->other->favoriteBooks()->attach($this->book);
        $this->other->likedReviews()->attach($review);
        DB::table('notifications')->insert(['id' => '00000000-0000-0000-0000-000000000033', 'type' => 'test', 'notifiable_type' => User::class, 'notifiable_id' => $this->other->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->createBusinessGraph();
        $this->input = ['title' => '認証保存', 'author' => '著者', 'isbn' => '0000000000033', 'published_date' => '2024-02-29', 'genres' => [$genre->id]];
    }

    protected function tearDown(): void
    {
        Book::flushEventListeners();
        $this->travelBack();
        DB::rollBack();
        parent::tearDown();
    }

    /** トークン使用日時と区別し、非空の業務8表を全列で比較する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'notifications'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    }

    /** 各HTTP要求を独立した認証キャッシュで送る。Cookie側の利用者はWeb guardへ設定する。 */
    private function bearer(?string $token = null, ?User $cookie = null): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->flushHeaders();
        if ($cookie) {
            $this->actingAs($cookie, 'web')->withCookie(config('session.cookie'), 'cookie-present');
        }
        if ($token !== null) {
            $this->withToken($token);
        }
    }

    public static function invalidTokens(): array
    {
        return [['missing'], ['invalid'], ['expired'], ['revoked'], ['cookie'], ['cookie-invalid']];
    }

    /** T-16-02・06：Cookie単独を含む拒否と業務8表不変。 */
    #[DataProvider('invalidTokens')]
    public function test_invalid_bearer_never_writes(string $case): void
    {
        $issued = $this->owner->createToken('invalid');
        if ($case === 'expired') {
            $issued->accessToken->forceFill(['created_at' => now()->subDays(30)])->save();
        }
        if ($case === 'revoked') {
            $this->owner->tokens()->whereKey($issued->accessToken->id)->delete();
        }
        $token = match ($case) {
            'missing', 'cookie' => null, 'invalid', 'cookie-invalid' => 'invalid', default => $issued->plainTextToken
        };
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $this->bearer($token, str_starts_with($case, 'cookie') ? $this->owner : null);
            $before = $this->snapshot();
            foreach ($before as $rows) {
                $this->assertNotEmpty($rows);
            }
            $this->json($method, '/api/v1/books'.($method === 'POST' ? '' : '/'.$this->book->id), $this->input)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function ignoredUsers(): array
    {
        return [['omitted'], ['other'], [null], [999999999], ['文字列'], [true], [1.5], [[]], [(object) ['id' => 1]]];
    }

    /** T-16-03・04：別人Cookieと任意型user_idがBearer主体へ影響しない。 */
    #[DataProvider('ignoredUsers')]
    public function test_bearer_controls_policy_and_saved_owner(mixed $value): void
    {
        $userLocks = [];
        DB::listen(function ($query) use (&$userLocks) {
            if (str_contains($query->sql, 'from `users`') && str_contains($query->sql, 'lock in share mode')) {
                $userLocks[] = $query->bindings[0];
            }
        });
        $token = $this->owner->createToken('owner')->plainTextToken;
        $this->bearer($token, $this->other);
        $body = $this->input;
        if ($value !== 'omitted') {
            $body['user_id'] = $value === 'other' ? $this->other->id : $value;
        }
        $id = $this->postJson('/api/v1/books', $body)->assertCreated()->json('data.id');
        $this->assertSame($this->owner->id, Book::findOrFail($id)->user_id);
        $this->bearer($token, $this->other);
        $this->putJson('/api/v1/books/'.$id, $body)->assertOk();
        $this->assertSame($this->owner->id, Auth::id());
        $this->assertSame($this->owner->id, Book::findOrFail($id)->user_id);
        $this->bearer($token, $this->other);
        $this->deleteJson('/api/v1/books/'.$id)->assertNoContent()->assertContent('');
        $this->bearer($this->other->createToken('opposite')->plainTextToken, $this->owner);
        $before = $this->snapshot();
        $this->putJson('/api/v1/books/'.$this->book->id, $body)->assertForbidden();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([$this->owner->id, $this->owner->id, $this->owner->id], $userLocks);
    }

    /** T-16-01・05・06：公開GET、入口認可と400→401→404→403→422を照合する。 */
    public function test_public_reads_and_error_priority(): void
    {
        $this->bearer();
        $this->getJson('/api/v1/books')->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
        $this->getJson('/api/v1/books/'.$this->book->id)->assertOk()->assertJsonStructure(['data' => ['genres', 'reviews', 'review_count', 'average_rating']]);
        $this->call('PUT', '/api/v1/books/999999999', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')->assertStatus(400);
        $this->putJson('/api/v1/books/999999999', [])->assertUnauthorized();
        $token = $this->other->createToken('other')->plainTextToken;
        foreach (['PUT', 'DELETE'] as $method) {
            $this->bearer($token);
            $before = $this->snapshot();
            $this->json($method, '/api/v1/books/999999999', [])->assertNotFound();
            $this->bearer($token);
            $this->json($method, '/api/v1/books/'.$this->book->id, $this->input)->assertForbidden()->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
            $this->bearer($token);
            $this->json($method, '/api/v1/books/'.$this->book->id, [])->assertForbidden();
            $this->assertSame($before, $this->snapshot());
        }
        $this->bearer($this->owner->createToken('validation')->plainTextToken);
        $this->putJson('/api/v1/books/'.$this->book->id, [])->assertUnprocessable();
        $this->bearer();
        $this->patchJson('/api/v1/books/'.$this->book->id)->assertStatus(405)->assertHeader('Allow', 'GET, HEAD, PUT, DELETE');
        $this->postJson('/api/unknown')->assertNotFound();
        $this->get('/sanctum/csrf-cookie')->assertNotFound();
        $this->assertFalse(collect(app('router')->getRoutes())->contains(fn ($route) => str_contains($route->uri(), 'token')));
    }

    public static function boundaries(): array
    {
        return [[-1, 201], [0, 401], [1, 401]];
    }

    /** T-16-02・06：作成から30日の直前・ちょうど・直後を固定時刻で判定する。 */
    #[DataProvider('boundaries')]
    public function test_thirty_day_boundary(int $seconds, int $status): void
    {
        $issued = $this->owner->createToken('boundary');
        $issued->accessToken->forceFill(['created_at' => now()->subDays(30)->subSeconds($seconds)])->save();
        $this->bearer($issued->plainTextToken);
        $before = $this->snapshot();
        $this->postJson('/api/v1/books', $this->input)->assertStatus($status);
        if ($status === 401) {
            $this->assertSame($before, $this->snapshot());
        }
    }

    public static function changedBeforeSave(): array
    {
        return collect(['POST', 'PUT', 'DELETE'])->flatMap(fn ($method) => collect([['user', 401], ['token', 401], ['book', 404], ['owner', 403], ['expiry', 401]])->filter(fn ($case) => $method !== 'POST' || in_array($case[0], ['user', 'token', 'expiry'], true))->map(fn ($case) => [...$case, $method]))->all();
    }

    /** T-16-05・07：入口通過後の模擬変化を保存時に再確認する。実並行検証は別クラス。 */
    #[DataProvider('changedBeforeSave')]
    public function test_rechecks_after_validation(string $case, int $status, string $method): void
    {
        $this->assertBusinessTablesNotEmpty($this->snapshot());
        $issued = $this->owner->createToken('recheck');
        $before = null;
        $change = function () use ($case, $issued, &$before) {
            match ($case) {
                'user' => $this->owner->delete(),
                'token' => $issued->accessToken->delete(),
                'book' => $this->book->delete(),
                'owner' => $this->book->update(['user_id' => $this->other->id]),
                'expiry' => $this->travel(30)->days(),
            };
            $before = $this->snapshot();
            $this->assertBusinessTablesNotEmpty($before);
        };
        if ($method !== 'DELETE') {
            app()->afterResolving(BookSaveRequest::class, $change);
        } else {
            $changed = false;
            Gate::after(function ($user, $ability) use (&$changed, $change) {
                if ($ability === 'delete' && ! $changed) {
                    $changed = true;
                    $change();
                }
            });
        }
        $this->bearer($issued->plainTextToken);
        $response = $this->json($method, '/api/v1/books'.($method === 'POST' ? '' : '/'.$this->book->id), $this->input)->assertStatus($status);
        if ($status === 401) {
            $response->assertExactJson(['message' => 'Unauthenticated.']);
        }
        $this->assertSame($before, $this->snapshot());
        if ($case !== 'token') {
            $this->assertNotNull($issued->accessToken->fresh()->last_used_at);
        }
    }

    /** T-16-06：再確認後の期限到達はコミット可能。標準個別期限と個別更新・失効も確認する。 */
    public function test_management_rotation_individual_expiry_and_expiry_after_recheck(): void
    {
        $old = $this->owner->createToken('old', ['*']);
        $replacement = $this->owner->createToken('replacement', ['*']);
        $this->assertNull($replacement->accessToken->expires_at);
        $this->assertSame(hash('sha256', explode('|', $replacement->plainTextToken, 2)[1]), $replacement->accessToken->token);
        $this->owner->tokens()->whereKey($old->accessToken->id)->delete();
        $this->bearer($old->plainTextToken);
        $this->postJson('/api/v1/books', $this->input)->assertUnauthorized();
        $individual = $this->owner->createToken('short', ['*'], now()->subSecond());
        $this->bearer($individual->plainTextToken);
        $this->postJson('/api/v1/books', $this->input)->assertUnauthorized();
        $replacement->accessToken->forceFill(['created_at' => now()->subDays(30)->addSecond()])->save();
        $this->bearer($replacement->plainTextToken);
        Book::saving(fn () => $this->travel(2)->seconds());
        $id = $this->postJson('/api/v1/books', $this->input)->assertCreated()->json('data.id');
        $this->assertSame($this->owner->id, Book::findOrFail($id)->user_id);
        $this->assertNotNull($replacement->accessToken->fresh());
    }

    /** T-16-06：標準補助表の型・索引とMigration再実行による既存値保持を確認する。 */
    public function test_standard_token_schema_and_repeated_migration_preserve_existing_data(): void
    {
        $issued = $this->owner->createToken('schema', ['*']);
        $this->assertSame([], config('sanctum.guard'));
        $this->assertSame('users', config('auth.guards.sanctum.provider'));
        $this->assertFalse(config('sanctum.routes'));
        $columns = collect(DB::select('SHOW COLUMNS FROM personal_access_tokens'))->keyBy('Field');
        $this->assertSame(['id', 'tokenable_type', 'tokenable_id', 'name', 'token', 'abilities', 'last_used_at', 'expires_at', 'created_at', 'updated_at'], $columns->keys()->all());
        foreach (['id' => 'bigint unsigned', 'tokenable_id' => 'bigint unsigned', 'tokenable_type' => 'varchar(255)', 'name' => 'varchar(255)', 'token' => 'varchar(64)', 'abilities' => 'text', 'last_used_at' => 'timestamp', 'expires_at' => 'timestamp'] as $name => $type) {
            $this->assertSame($type, $columns[$name]->Type);
        }
        foreach (['abilities', 'last_used_at', 'expires_at', 'created_at', 'updated_at'] as $name) {
            $this->assertSame('YES', $columns[$name]->Null);
        }
        $indexes = collect(DB::select('SHOW INDEX FROM personal_access_tokens'))->groupBy('Key_name');
        $this->assertSame(0, $indexes['personal_access_tokens_token_unique'][0]->Non_unique);
        $this->assertSame(['tokenable_type', 'tokenable_id'], $indexes['personal_access_tokens_tokenable_type_tokenable_id_index']->pluck('Column_name')->all());
        $this->assertSame(0, DB::table('information_schema.KEY_COLUMN_USAGE')->where('TABLE_SCHEMA', 'testing')->where('TABLE_NAME', 'personal_access_tokens')->whereNotNull('REFERENCED_TABLE_NAME')->count());
        $before = $this->snapshot();
        $token = $issued->accessToken->fresh()->getAttributes();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($token, $issued->accessToken->fresh()->getAttributes());
        $this->assertSame(1, DB::table('migrations')->where('migration', 'like', '%create_personal_access_tokens_table')->count());
    }
}
