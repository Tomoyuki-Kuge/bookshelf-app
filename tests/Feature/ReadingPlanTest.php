<?php

/** 読書計画の本人認可・入力境界・状態遷移・原子的削除を検証する。 */

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsApiBusinessGraph;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use BuildsApiBusinessGraph;

    /** testing接続を確認し、テスト自身のデータを準備する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(15, 30));
    }

    /** 既存データへ依存しない計画を生成する。 */
    private function plan(array $attributes = []): ReadingPlan
    {
        return ReadingPlan::factory()->create($attributes);
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_schema_casts_relations_and_indexes(): void
    {
        $columns = DB::select("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reading_plans' ORDER BY ORDINAL_POSITION");
        $this->assertSame(['id', 'user_id', 'book_id', 'target_date', 'status', 'completed_at', 'created_at', 'updated_at'], array_column($columns, 'COLUMN_NAME'));
        $this->assertSame(['bigint unsigned', 'bigint unsigned', 'bigint unsigned', 'date', 'varchar(20)', 'timestamp', 'timestamp', 'timestamp'], array_column($columns, 'COLUMN_TYPE'));
        $this->assertSame(['NO', 'NO', 'NO', 'NO', 'NO', 'YES', 'YES', 'YES'], array_column($columns, 'IS_NULLABLE'));
        $indexes = collect(DB::select("SELECT INDEX_NAME,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reading_plans' ORDER BY INDEX_NAME,SEQ_IN_INDEX"))->groupBy('INDEX_NAME')->map(fn ($rows) => $rows->pluck('COLUMN_NAME')->all())->all();
        $this->assertSame(['PRIMARY' => ['id'], 'reading_plans_book_id_foreign' => ['book_id'], 'reading_plans_status_target_date_index' => ['status', 'target_date'], 'reading_plans_user_id_status_index' => ['user_id', 'status']], $indexes);
        $this->assertSame(['CASCADE', 'CASCADE'], array_column(DB::select("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='reading_plans'"), 'DELETE_RULE'));
        $plan = $this->plan();
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->fresh()->status);
        $this->assertSame($plan->id, $plan->user->readingPlans->first()->id);
        $this->assertSame($plan->id, $plan->book->readingPlans->first()->id);
        $this->assertSame('2026-12-15', $plan->target_date->format('Y-m-d'));
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_guests_foreign_and_missing_ids_are_rejected_without_changes(): void
    {
        $plan = $this->plan();
        $before = $plan->fresh()->getRawOriginal();
        foreach ([['GET', '/reading-plans'], ['GET', '/reading-plans/create'], ['POST', '/reading-plans'], ['GET', "/reading-plans/$plan->id/edit"], ['PUT', "/reading-plans/$plan->id"], ['POST', "/reading-plans/$plan->id/complete"], ['DELETE', "/reading-plans/$plan->id"]] as [$method,$url]) {
            $this->call($method, $url)->assertRedirect('/login');
        }
        $this->actingAs(User::factory()->create());
        $missingId = ReadingPlan::max('id') + 1;
        $this->assertFalse(ReadingPlan::whereKey($missingId)->exists());
        foreach ([['GET', '/edit'], ['PUT', ''], ['POST', '/complete'], ['DELETE', '']] as [$method,$suffix]) {
            $this->call($method, "/reading-plans/$plan->id$suffix", ['target_date' => '2099-01-01'])->assertForbidden();
            $this->call($method, "/reading-plans/$missingId$suffix", ['target_date' => '2099-01-01'])->assertNotFound();
            $this->call($method, "/reading-plans/invalid$suffix")->assertNotFound();
        }
        $this->assertSame($before, $plan->fresh()->getRawOriginal());
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_all_own_rows_are_ordered_filtered_and_labels_are_displayed(): void
    {
        $user = User::factory()->create();
        $expected = [];
        foreach (range(1, 31) as $i) {
            $plan = $this->plan(['user_id' => $user->id, 'target_date' => '2026-12-'.(15 + $i % 3), 'status' => ReadingPlanStatus::cases()[$i % 3]]);
            $expected[] = $plan;
            $this->plan(['target_date' => '2026-12-14']);
        }
        usort($expected, fn ($a, $b) => [$a->target_date->format('Y-m-d'), $a->id] <=> [$b->target_date->format('Y-m-d'), $b->id]);
        $this->actingAs($user);
        foreach (['', 'in_progress', 'completed', 'expired'] as $status) {
            $ids = array_values(array_map(fn ($p) => $p->id, array_filter($expected, fn ($p) => $status === '' || $p->status->value === $status)));
            $this->get('/reading-plans?status='.$status)->assertOk()->assertViewHas('readingPlans', fn ($rows) => $rows->pluck('id')->all() === $ids);
        }
        $this->get('/reading-plans')->assertSee('進行中')->assertSee('完了')->assertSee('期限切れ');
        foreach (['unknown', '0', 'status[]=completed'] as $value) {
            $this->get(str_contains($value, '[]=') ? '/reading-plans?'.$value : '/reading-plans?status='.$value)->assertStatus(400);
        }
        $this->call('GET', '/reading-plans', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['status' => ['bad']]))->assertOk()->assertViewHas('currentStatus', '');
    }

    /** 独立した新規DBで候補0件の案内を確認し、元の接続・保存値を保持する。 */
    public function test_empty_book_candidates_redirect_in_an_independent_database(): void
    {
        $database = 'testing_issue35_empty_'.bin2hex(random_bytes(8));
        $this->assertMatchesRegularExpression('/\Atesting_issue35_empty_[0-9a-f]{16}\z/', $database);
        $originalDefault = DB::getDefaultConnection();
        $originalConnections = config('database.connections');
        $configuration = config('database.connections.'.$originalDefault);
        $configuration['url'] = null;
        config(['database.connections.issue35_empty_admin' => $configuration]);
        config(['database.connections.issue35_empty' => array_replace($configuration, ['database' => $database])]);
        $created = false;
        try {
            // DDLの暗黙COMMITを既存testingのトランザクションへ波及させない。
            $admin = DB::connection('issue35_empty_admin');
            $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $created = true;
            DB::setDefaultConnection('issue35_empty');
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'issue35_empty', '--force' => true]));
            $this->assertSame($database, DB::connection()->getDatabaseName());
            $this->assertSame(0, Book::count());
            $this->actingAs(User::factory()->create())->get('/reading-plans/create')
                ->assertRedirect(route('books.index'))
                ->assertSessionHas('error', '計画に登録できる書籍がありません。先に書籍を登録してください。');
            $this->assertSame(0, Book::count());
            $this->assertSame(0, ReadingPlan::count());
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('issue35_empty');
            try {
                // 今回作成できた一意な専用DBだけを削除する。
                if ($created && preg_match('/\Atesting_issue35_empty_[0-9a-f]{16}\z/', $database) === 1) {
                    DB::connection('issue35_empty_admin')->statement('DROP DATABASE `'.$database.'`');
                }
            } finally {
                DB::purge('issue35_empty_admin');
                config(['database.connections' => $originalConnections]);
            }
        }
        $this->assertSame($originalDefault, DB::getDefaultConnection());
        $this->assertSame($originalConnections, config('database.connections'));
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_create_candidates_include_existing_books_and_external_fields_are_ignored(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user);
        $existingIds = Book::pluck('id')->all();
        $z = Book::factory()->create(['title' => 'Z', 'user_id' => $other->id]);
        $a = Book::factory()->create(['title' => 'A']);
        $expectedIds = array_merge($existingIds, [$a->id, $z->id]);
        sort($expectedIds);
        $this->get('/reading-plans/create')->assertOk()->assertViewHas('books', function ($rows) use ($expectedIds, $a, $z) {
            $ids = $rows->pluck('id');
            $this->assertSame($expectedIds, $ids->sort()->values()->all());
            $this->assertLessThan($ids->search($z->id), $ids->search($a->id));

            return true;
        });
        $this->post('/reading-plans?status=completed', ['book_id' => $z->id, 'target_date' => '2026-12-14', 'user_id' => $other->id, 'status' => 'completed', 'completed_at' => '2000-01-01'])->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を作成しました。');
        $plan = ReadingPlan::where('user_id', $user->id)->where('book_id', $z->id)->sole();
        $this->assertSame($user->id, $plan->user_id);
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
        $this->assertNull($plan->completed_at);
        $this->put("/reading-plans/$plan->id", ['target_date' => '2099-12-31', 'book_id' => $a->id, 'user_id' => $other->id, 'status' => 'expired'])->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を更新しました。');
        $this->assertSame($z->id, $plan->fresh()->book_id);
        $this->assertSame($user->id, $plan->fresh()->user_id);
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_official_validation_and_safe_old_input_and_duplicate_status(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $this->actingAs($user);
        $missingBookId = Book::max('id') + 1;
        $this->assertFalse(Book::whereKey($missingBookId)->exists());
        foreach ([[[], ['book_id' => '書籍を選択してください。', 'target_date' => '期日は必須です。']], [['book_id' => $missingBookId, 'target_date' => '2026-02-30'], ['book_id' => '選択された書籍は存在しません。', 'target_date' => '期日は有効な日付形式で入力してください。']], [['book_id' => $book->id, 'target_date' => '2026-12-13'], ['target_date' => '期日は今日以降の日付を指定してください。']]] as [$input,$errors]) {
            $this->post('/reading-plans', $input)->assertSessionHasErrors($errors);
        }
        $this->post('/reading-plans', ['book_id' => ['x'], 'target_date' => ['x']])->assertSessionHasInput('book_id', '')->assertSessionHasInput('target_date', '');
        $this->get('/reading-plans/create')->assertOk();
        $existing = $this->plan(['user_id' => $user->id, 'book_id' => $book->id, 'target_date' => '2000-01-01']);
        $this->post('/reading-plans', ['book_id' => $book->id, 'target_date' => '2099-01-01'])->assertSessionHasErrors(['book_id' => 'この書籍は既に進行中の読書計画が存在します。']);
        $expired = $this->plan(['user_id' => $user->id, 'book_id' => $book->id, 'status' => 'expired']);
        $this->put("/reading-plans/$expired->id", ['target_date' => '2099-01-01'])->assertSessionHasErrors(['target_date' => 'この書籍は既に進行中の読書計画が存在します。']);
        $existing->update(['status' => 'completed']);
        $this->put("/reading-plans/$expired->id", ['target_date' => '2099-01-01'])->assertSessionHasNoErrors();
        $this->assertSame(ReadingPlanStatus::InProgress, $expired->fresh()->status);
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_completion_utc_tokyo_and_completed_operations_preserve_first_time(): void
    {
        foreach (['in_progress', 'expired'] as $status) {
            $plan = $this->plan(['status' => $status, 'target_date' => '2000-01-01']);
            $this->actingAs($plan->user);
            $this->post("/reading-plans/$plan->id/complete?status=expired")->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を完了しました。');
            $this->assertSame('2026-12-13 15:30:00', $plan->fresh()->getRawOriginal('completed_at'));
            $this->get('/reading-plans')->assertSee('2026-12-14');
            $before = $plan->fresh()->getRawOriginal();
            $this->get("/reading-plans/$plan->id/edit")->assertForbidden();
            $this->put("/reading-plans/$plan->id", ['target_date' => '2099-01-01'])->assertForbidden();
            $this->post("/reading-plans/$plan->id/complete")->assertForbidden();
            $this->assertSame($before, $plan->fresh()->getRawOriginal());
        }
    }

    /** 受信者と計画を固定した通知データを生成する。 */
    private function notification(ReadingPlan $plan, array $changes = []): string
    {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert(array_replace(['id' => $id, 'type' => 'App\\Notifications\\ReadingPlanReminder', 'notifiable_type' => (new User)->getMorphClass(), 'notifiable_id' => $plan->user_id, 'data' => json_encode(['plan_id' => $plan->id]), 'read_at' => null, 'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00'], $changes));

        return $id;
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_delete_all_states_targets_only_related_recipient_notifications(): void
    {
        foreach (ReadingPlanStatus::cases() as $status) {
            $plan = $this->plan(['status' => $status]);
            $this->actingAs($plan->user);
            $ids = [$this->notification($plan), $this->notification($plan, ['data' => json_encode(['plan_id' => (string) $plan->id]), 'read_at' => now()])];
            $this->notification($plan, ['notifiable_id' => User::factory()->create()->id]);
            $this->notification($plan, ['notifiable_type' => 'Other']);
            $this->notification($plan, ['data' => json_encode(['plan_id' => 999999])]);
            $before = DB::table('notifications')->whereNotIn('id', $ids)->orderBy('id')->get()->toJson();
            $this->delete("/reading-plans/$plan->id?status=completed")->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を削除しました。');
            $this->assertNull($plan->fresh());
            $this->assertSame(0, DB::table('notifications')->whereIn('id', $ids)->count());
            $this->assertSame($before, DB::table('notifications')->orderBy('id')->get()->toJson());
        }
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_plan_and_web_api_book_delete_roll_back_after_notification_deletion(): void
    {
        foreach (['plan', 'web', 'api'] as $mode) {
            $plan = $this->plan();
            $book = $plan->book;
            $this->notification($plan);
            $other = $this->plan(['book_id' => $book->id]);
            $this->notification($other);
            $this->actingAs($mode === 'plan' ? $plan->user : $book->user);
            $before = collect(['books', 'reading_plans', 'notifications'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
            $model = $mode === 'plan' ? ReadingPlan::class : Book::class;
            $model::deleting(function () {
                throw new \RuntimeException('削除障害');
            });
            try {
                if ($mode === 'api') {
                    $token = $book->user->createToken('delete')->plainTextToken;
                    $this->withToken($token)->deleteJson("/api/v1/books/$book->id")->assertStatus(500);
                } else {
                    $this->delete($mode === 'plan' ? "/reading-plans/$plan->id" : "/books/$book->id")->assertStatus(500);
                }
                $this->assertSame($before, collect(['books', 'reading_plans', 'notifications'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all());
            } finally {
                $model::flushEventListeners();
            }
        }
    }

    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_web_and_api_book_delete_cascade_all_users_and_keep_unrelated_data(): void
    {
        foreach (['web', 'api'] as $mode) {
            $plan = $this->plan();
            $book = $plan->book;
            $targetNotificationIds = [$this->notification($plan)];
            $other = $this->plan(['book_id' => $book->id]);
            $targetNotificationIds[] = $this->notification($other);
            $this->notification($plan, ['notifiable_id' => $other->user_id]);
            $this->notification($other, ['notifiable_id' => $plan->user_id]);
            $this->notification($plan, ['notifiable_type' => 'Other']);
            $unrelated = $this->plan();
            $this->notification($unrelated);
            $before = $unrelated->fresh()->getRawOriginal();
            $remaining = DB::table('notifications')->orderBy('id')->get()->reject(fn ($row) => in_array($row->id, $targetNotificationIds, true))->values()->toJson();
            if ($mode === 'api') {
                $token = $book->user->createToken('delete')->plainTextToken;
                $this->withToken($token)->deleteJson("/api/v1/books/$book->id")->assertNoContent();
            } else {
                $this->actingAs($book->user)->delete("/books/$book->id")->assertRedirect(route('books.index'));
            }
            $this->assertNull($book->fresh());
            $this->assertNull($plan->fresh());
            $this->assertNull($other->fresh());
            $this->assertSame($before, $unrelated->fresh()->getRawOriginal());
            $this->assertSame($remaining, DB::table('notifications')->orderBy('id')->get()->toJson());
        }
    }

    /** 多数計画の通知削除をまとめても、分割境界以降と無関係通知の保持を保証する。 */
    public function test_book_deletion_batches_notification_queries_and_preserves_unrelated_rows(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->create();
        $plans = ReadingPlan::factory()->count(101)->create(['book_id' => $book->id, 'user_id' => $user->id]);
        foreach ($plans as $index => $plan) {
            $this->notification($plan, ['data' => json_encode(['plan_id' => $index % 2 === 0 ? $plan->id : (string) $plan->id])]);
        }
        $unrelated = $this->plan(['user_id' => $user->id]);
        $keepIds = [$this->notification($unrelated), $this->notification($plans->first(), ['notifiable_id' => $book->user_id])];
        $before = DB::table('notifications')->whereIn('id', $keepIds)->orderBy('id')->get()->toJson();
        $this->actingAs($book->user);

        DB::enableQueryLog();
        try {
            $this->delete(route('books.destroy', $book))->assertRedirect(route('books.index'));
            $deletes = collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with($query['query'], 'delete from `notifications`'))->count();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertGreaterThan(0, $deletes);
        $this->assertLessThan($plans->count(), $deletes);
        $this->assertSame(0, ReadingPlan::where('book_id', $book->id)->count());
        $this->assertSame($before, DB::table('notifications')->orderBy('id')->get()->toJson());
        $this->assertNotNull($unrelated->fresh());
    }

    /** 日本時間の境界・更新旧入力・保存障害後の不変を照合する。 */
    public function test_japan_date_boundary_safe_update_and_save_failure_preserves_all_values(): void
    {
        $plan = $this->plan();
        $this->actingAs($plan->user);
        $this->travelTo(Carbon::parse('2026-12-13 14:59:59', 'UTC'));
        $this->put("/reading-plans/$plan->id", ['target_date' => '2026-12-13'])->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-12-13 15:00:00', 'UTC'));
        $this->put("/reading-plans/$plan->id", ['target_date' => '2026-12-13'])->assertSessionHasErrors(['target_date' => '期日は今日以降の日付を指定してください。']);
        $this->put("/reading-plans/$plan->id", ['target_date' => ['bad']])->assertSessionHasInput('target_date', '');
        $this->get("/reading-plans/$plan->id/edit")->assertOk();
        $plan->update(['status' => 'completed', 'completed_at' => '2026-12-13 14:59:59']);
        $this->assertInstanceOf(Carbon::class, $plan->fresh()->completed_at);
        $this->assertSame('2026-12-13 14:59:59', $plan->fresh()->completed_at->format('Y-m-d H:i:s'));
        $plan->update(['status' => 'expired', 'completed_at' => null]);
        $newBook = Book::factory()->create();
        $other = $this->plan();
        $this->notification($other);
        $tables = ['users', 'books', 'reading_plans', 'notifications', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        ReadingPlan::saving(function () {
            throw new \RuntimeException('保存障害');
        });
        try {
            $this->post('/reading-plans', ['book_id' => $newBook->id, 'target_date' => '2099-01-01'])->assertStatus(500);
            $this->assertSame($before, $snapshot());
            $this->put("/reading-plans/$plan->id", ['target_date' => '2099-01-01'])->assertStatus(500);
            $this->assertSame($before, $snapshot());
        } finally {
            ReadingPlan::flushEventListeners();
        }
    }

    /** 業務9表とトークンの全保存値をID順で比較できる形にする。 */
    private function readingPlanBusinessSnapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications', 'personal_access_tokens'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    /** 各要求の直前を基準に、拒否や入力エラーの副作用を検出する。 */
    private function requestWithoutBusinessChanges(callable $request, string $context): TestResponse
    {
        $before = $this->readingPlanBusinessSnapshot();
        foreach ($before as $table => $rows) {
            $this->assertNotEmpty(json_decode($rows, true), $context.': '.$table.'の比較元が空です。');
        }
        $response = $request();
        $this->assertSame($before, $this->readingPlanBusinessSnapshot(), $context.': 拒否要求が業務保存値を変更しました。');

        return $response;
    }

    /** T-18-02/07：複合条件のHTTP入口優先順位と要求ごとの全保存値保持を確認する。 */
    public function test_http_refusal_precedence_and_each_request_preserves_nonempty_business_data(): void
    {
        $owned = $this->createBusinessGraph();
        $unrelated = $this->createBusinessGraph();
        $owned['user']->createToken('拒否時保持');
        $unrelated['user']->createToken('対象外保持');
        $active = $this->plan(['user_id' => $owned['user']->id, 'book_id' => $owned['book']->id]);
        $completed = $this->plan(['user_id' => $owned['user']->id, 'book_id' => $owned['book']->id, 'status' => 'completed', 'completed_at' => '2026-12-01 03:04:05']);
        $foreign = $this->plan(['user_id' => $unrelated['user']->id, 'book_id' => $unrelated['book']->id]);
        foreach ([$active, $completed, $foreign] as $plan) {
            $this->notification($plan);
            $this->notification($plan, ['read_at' => '2026-12-02 03:04:05']);
        }
        $missingId = ReadingPlan::max('id') + 1;
        $valid = ['target_date' => '2099-01-02'];
        $invalid = ['target_date' => '不正な日付'];
        // 未認証では、対象・入力のどちらが不正でも認証へ戻す。
        foreach ([$active->id, $completed->id, $foreign->id, $missingId] as $id) {
            foreach ([['GET', '/edit', []], ['PUT', '', $valid], ['PUT', '', $invalid], ['POST', '/complete', []], ['DELETE', '', []]] as [$method, $suffix, $input]) {
                $context = 'guest '.$method.' '.$id.$suffix.' '.json_encode($input);
                $this->requestWithoutBusinessChanges(fn () => $this->call($method, "/reading-plans/$id$suffix", $input), $context)->assertRedirect(route('login'));
            }
        }
        foreach ([['GET', '/reading-plans', []], ['GET', '/reading-plans/create', []], ['POST', '/reading-plans', $invalid]] as [$method, $url, $input]) {
            $this->requestWithoutBusinessChanges(fn () => $this->call($method, $url, $input), 'guest '.$method.' '.$url)->assertRedirect(route('login'));
        }
        $this->actingAs($owned['user']);
        foreach ([$foreign, $completed] as $plan) {
            foreach ([['GET', '/edit', []], ['PUT', '', $valid], ['PUT', '', $invalid], ['POST', '/complete', []]] as [$method, $suffix, $input]) {
                $this->requestWithoutBusinessChanges(fn () => $this->call($method, "/reading-plans/$plan->id$suffix", $input), $plan->status->value.' '.$method.' '.json_encode($input))->assertForbidden();
            }
        }
        $this->requestWithoutBusinessChanges(fn () => $this->delete("/reading-plans/$foreign->id"), 'foreign DELETE')->assertForbidden();
        foreach ([['GET', '/edit', []], ['PUT', '', $invalid], ['POST', '/complete', []], ['DELETE', '', []]] as [$method, $suffix, $input]) {
            $this->requestWithoutBusinessChanges(fn () => $this->call($method, "/reading-plans/$missingId$suffix", $input), 'missing '.$method)->assertNotFound();
        }
        $this->requestWithoutBusinessChanges(fn () => $this->put("/reading-plans/$active->id", $invalid), 'own invalid PUT')
            ->assertRedirect(route('reading-plans.edit', $active))
            ->assertSessionHasErrors(['target_date' => '期日は有効な日付形式で入力してください。']);
        $deletedId = $active->id;
        $this->delete("/reading-plans/$deletedId")->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を削除しました。');
        $this->assertNull($active->fresh());
        // 正常削除の後を新しい基準とし、同じURLへの再要求で復活しないことを確認する。
        foreach ([['GET', '/edit', []], ['PUT', '', $invalid], ['POST', '/complete', []], ['DELETE', '', []]] as [$method, $suffix, $input]) {
            $this->requestWithoutBusinessChanges(fn () => $this->call($method, "/reading-plans/$deletedId$suffix", $input), 'deleted '.$method)->assertNotFound();
            $this->assertFalse(ReadingPlan::whereKey($deletedId)->exists());
        }
    }

    /** T-18-03/04/05：HTTP入力と実際の保存値を作成・変更・再開の各段階で厳密比較する。 */
    public function test_http_create_update_and_expired_resume_persist_exact_contract_values(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $other->id]);
        $otherBook = Book::factory()->create();
        $this->actingAs($user);
        $forged = ['user_id' => $other->id, 'status' => 'completed', 'completed_at' => '2001-01-01 01:02:03'];
        $this->post('/reading-plans?status=expired', array_merge($forged, ['book_id' => $book->id, 'target_date' => '2027-01-03']))
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を作成しました。');
        $plan = ReadingPlan::where('user_id', $user->id)->where('book_id', $book->id)->sole();
        $this->assertSame(['target_date' => '2027-01-03', 'status' => 'in_progress', 'completed_at' => null, 'user_id' => $user->id, 'book_id' => $book->id],
            $this->savedPlanContract($plan));
        $this->put("/reading-plans/$plan->id?status=completed", array_merge($forged, ['book_id' => $otherBook->id, 'target_date' => '2027-02-04']))
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を更新しました。');
        $this->assertSame(['target_date' => '2027-02-04', 'status' => 'in_progress', 'completed_at' => null, 'user_id' => $user->id, 'book_id' => $book->id], $this->savedPlanContract($plan));
        $expired = $this->plan(['user_id' => $user->id, 'book_id' => $otherBook->id, 'target_date' => '2026-01-02', 'status' => 'expired', 'completed_at' => null]);
        $this->put("/reading-plans/$expired->id?status=expired", array_merge($forged, ['book_id' => $book->id, 'target_date' => '2027-03-05']))
            ->assertRedirect(route('reading-plans.index'))->assertSessionHas('success', '読書計画を更新しました。');
        $this->assertSame(['target_date' => '2027-03-05', 'status' => 'in_progress', 'completed_at' => null, 'user_id' => $user->id, 'book_id' => $otherBook->id], $this->savedPlanContract($expired));
    }

    /** HTTP応答のモデルを流用せず、DBの保存値から比較対象を再取得する。 */
    private function savedPlanContract(ReadingPlan $plan): array
    {
        $saved = $plan->fresh();

        return ['target_date' => $saved->getRawOriginal('target_date'), 'status' => $saved->getRawOriginal('status'), 'completed_at' => $saved->getRawOriginal('completed_at'), 'user_id' => $saved->user_id, 'book_id' => $saved->book_id];
    }
}
