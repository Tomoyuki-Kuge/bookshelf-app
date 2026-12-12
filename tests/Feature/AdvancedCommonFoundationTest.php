<?php

/** 応用共通基盤の通知構造・本人未読件数・導線・出版日互換性を検証する。 */

namespace Tests\Feature;

use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class AdvancedCommonFoundationTest extends TestCase
{
    use InteractsWithRenderedHtml;

    /** testingの既存保存値を保持して通常のマイグレーションと各テストを実行する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $this->assertSame('testing', DB::selectOne('SELECT DATABASE() AS name')->name);
        $tables = ['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes'];
        $before = collect($tables)->filter(fn ($table) => Schema::hasTable($table))->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson());
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    /** T-13-01：標準通知表の列・秒精度・主キー・索引・非FKを実DBから照合する。 */
    public function test_t_13_01_standard_notification_schema_preserves_existing_tables(): void
    {
        $this->assertNotificationSchema(DB::connection());
    }

    /** 接続先の通知DDLを、Migrationソースとは独立した期待値で照合する。 */
    private function assertNotificationSchema(Connection $connection): void
    {
        $columns = $connection->select("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, EXTRA, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' ORDER BY ORDINAL_POSITION");
        $this->assertSame(['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at', 'created_at', 'updated_at'], array_column($columns, 'COLUMN_NAME'));
        $this->assertSame(['char(36)', 'varchar(255)', 'varchar(255)', 'bigint unsigned', 'text', 'timestamp', 'timestamp', 'timestamp'], array_column($columns, 'COLUMN_TYPE'));
        $this->assertSame(['NO', 'NO', 'NO', 'NO', 'NO', 'YES', 'YES', 'YES'], array_column($columns, 'IS_NULLABLE'));
        $this->assertSame('PRI', $columns[0]->COLUMN_KEY);
        $this->assertSame('', $columns[0]->EXTRA);
        foreach (array_slice($columns, 5) as $column) {
            $this->assertSame(0, $column->DATETIME_PRECISION);
        }
        $indexes = $connection->select("SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' ORDER BY INDEX_NAME, SEQ_IN_INDEX");
        $this->assertSame(['notifications_notifiable_type_notifiable_id_index' => ['notifiable_type', 'notifiable_id'], 'PRIMARY' => ['id']], collect($indexes)->groupBy('INDEX_NAME')->map(fn ($rows) => $rows->pluck('COLUMN_NAME')->all())->all());
        $this->assertSame([1, 1, 0], array_column($indexes, 'NON_UNIQUE'));
        $this->assertSame([], $connection->select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND REFERENCED_TABLE_NAME IS NOT NULL"));
    }

    /** T-13-01：独立DBで通知Migrationを初回適用し、既存7表と再実行後の通知を保持する。 */
    public function test_t_13_01_notification_migration_preserves_nonempty_legacy_data_on_first_run_and_rerun(): void
    {
        $database = 'testing_issue30_'.bin2hex(random_bytes(8));
        $this->assertMatchesRegularExpression('/\Atesting_issue30_[0-9a-f]{16}\z/', $database);
        $originalDefault = DB::getDefaultConnection();
        $originalConfig = config('database.connections');
        $configuration = config('database.connections.'.$originalDefault);
        $this->assertSame('mysql', $configuration['driver']);
        $configuration['url'] = null;
        config(['database.connections.issue30_admin' => $configuration]);
        config(['database.connections.issue30_migration' => array_replace($configuration, ['database' => $database])]);
        $created = false;
        try {
            // DDLの暗黙COMMITを既存testing接続のトランザクションへ波及させない。
            $admin = DB::connection('issue30_admin');
            $this->assertStringStartsWith('8.4.', $admin->selectOne('SELECT VERSION() AS version')->version);
            $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $created = true;
            $connection = DB::connection('issue30_migration');
            $this->assertSame($database, $connection->selectOne('SELECT DATABASE() AS name')->name);
            $legacyMigrations = [
                '0001_01_01_000000_create_users_table.php',
                '0001_01_01_000001_create_cache_table.php',
                '0001_01_01_000002_create_jobs_table.php',
                '2026_11_19_000000_create_bookshelf_tables.php',
            ];
            $options = ['--database' => 'issue30_migration', '--force' => true, '--realpath' => true];
            $this->assertSame(0, Artisan::call('migrate', $options + [
                '--path' => array_map(fn ($file) => database_path('migrations/'.$file), $legacyMigrations),
            ]));
            $this->assertFalse(Schema::connection('issue30_migration')->hasTable('notifications'));
            $this->seedLegacyMigrationFixture($connection);
            $tables = ['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes'];
            foreach ($tables as $table) {
                $this->assertGreaterThan(0, $connection->table($table)->count(), $table);
            }
            $before = $this->migrationSnapshot($connection, $tables);
            $legacyDefinitions = collect($tables)->mapWithKeys(fn ($table) => [$table => $connection->select('SHOW CREATE TABLE `'.$table.'`')])->all();
            $migrationName = '2026_12_06_000000_create_notifications_table';
            $this->assertSame(0, $connection->table('migrations')->where('migration', $migrationName)->count());
            $options['--path'] = [database_path('migrations/2026_12_06_000000_create_notifications_table.php')];
            $this->assertSame(0, Artisan::call('migrate', $options));
            $this->assertSame(1, $connection->table('migrations')->where('migration', $migrationName)->count());
            $this->assertNotificationSchema($connection);
            $this->assertEquals($legacyDefinitions, collect($tables)->mapWithKeys(fn ($table) => [$table => $connection->select('SHOW CREATE TABLE `'.$table.'`')])->all());
            $this->assertSame($before, $this->migrationSnapshot($connection, $tables));
            $connection->table('notifications')->insert([
                'id' => '12345678-1234-4234-8234-123456789012', 'type' => 'Tests\\FixtureNotification',
                'notifiable_type' => User::class, 'notifiable_id' => 1,
                'data' => '{"message":"再実行前の通知"}', 'read_at' => null,
                'created_at' => '2026-12-01 12:34:56', 'updated_at' => '2026-12-01 12:34:56',
            ]);
            $tables[] = 'notifications';
            $tables[] = 'migrations';
            $beforeRerun = $this->migrationSnapshot($connection, $tables);
            $this->assertSame(0, Artisan::call('migrate', $options));
            $this->assertSame($beforeRerun, $this->migrationSnapshot($connection, $tables));
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('issue30_migration');
            try {
                // 今回CREATEに成功した、固定接頭辞付きの一時DBだけを削除する。
                if ($created && preg_match('/\Atesting_issue30_[0-9a-f]{16}\z/', $database) === 1) {
                    DB::connection('issue30_admin')->statement('DROP DATABASE `'.$database.'`');
                    $this->assertSame([], DB::connection('issue30_admin')->select('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$database]));
                }
            } finally {
                DB::purge('issue30_admin');
                config(['database.connections' => $originalConfig]);
            }
        }
    }

    /** 各業務表を非空にし、NULL・日時・関連IDも保持対象に含める。 */
    private function seedLegacyMigrationFixture(Connection $connection): void
    {
        $timestamps = ['created_at' => '2026-11-01 01:02:03', 'updated_at' => '2026-11-02 04:05:06'];
        $connection->table('users')->insert($timestamps + ['id' => 1, 'name' => '既存利用者', 'email' => 'migration@example.test', 'password' => 'fixture-hash', 'email_verified_at' => null, 'remember_token' => 'fixture-token']);
        $connection->table('books')->insert($timestamps + ['id' => 1, 'user_id' => 1, 'title' => '既存書籍', 'author' => '既存著者', 'isbn' => '0123456789012', 'published_date' => '2024-02-29', 'image_url' => null, 'description' => '変更してはいけない説明']);
        $connection->table('genres')->insert($timestamps + ['id' => 1, 'name' => '既存ジャンル']);
        $connection->table('book_genre')->insert($timestamps + ['id' => 1, 'book_id' => 1, 'genre_id' => 1]);
        $connection->table('reviews')->insert($timestamps + ['id' => 1, 'user_id' => 1, 'book_id' => 1, 'rating' => 4, 'comment' => '変更してはいけないレビュー']);
        $connection->table('favorites')->insert($timestamps + ['id' => 1, 'user_id' => 1, 'book_id' => 1]);
        $connection->table('review_likes')->insert($timestamps + ['id' => 1, 'user_id' => 1, 'review_id' => 1]);
    }

    /** モデルキャストを通さず全行・全保存列をID順で比較する。 */
    private function migrationSnapshot(Connection $connection, array $tables): array
    {
        return collect($tables)->mapWithKeys(fn ($table) => [$table => $connection->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    }

    /** Laravel標準通知モデルを使い、通知生成処理に依存しない本人宛てデータを用意する。 */
    private function notification(User $user, array $changes = []): DatabaseNotification
    {
        return DatabaseNotification::create(array_replace([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\FixtureNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => ['plan_id' => 123, 'message' => 'テスト用通知'],
            'read_at' => null,
        ], $changes));
    }

    /** AC-13-02 / T-13-02：PC・モバイルのバッジが本人未読だけを数える。 */
    public function test_t_13_02_badges_count_only_own_unread_notifications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $read = $this->notification($user, ['read_at' => Carbon::parse('2026-12-01 12:00:00')]);
        $this->notification($other);
        $this->notification($user, ['notifiable_type' => Book::class]);
        $this->assertSame(0, $user->unreadNotifications()->count());
        $beforeZero = $this->migrationSnapshot(DB::connection(), ['notifications']);
        $zero = $this->actingAs($user)->get(route('books.index'))->assertOk();
        $this->assertSame($beforeZero, $this->migrationSnapshot(DB::connection(), ['notifications']));
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(0, $this->createDomXPath($zero)->query('//nav//span[contains(@class,"bg-red-600")]')->length);
        $ids = [$this->notification($user)->id, $this->notification($user)->id];
        $this->assertEqualsCanonicalizing($ids, $user->unreadNotifications()->pluck('id')->all());
        $this->assertSame(['plan_id' => 123, 'message' => 'テスト用通知'], $read->fresh()->data);
        $this->assertInstanceOf(Carbon::class, $read->fresh()->read_at);
        $user->unsetRelation('unreadNotifications');
        $beforeMultiple = $this->migrationSnapshot(DB::connection(), ['notifications']);
        $this->assertSame(2, $user->unreadNotifications()->count());
        $multiple = $this->get(route('books.index'))->assertOk();
        $this->assertSame($beforeMultiple, $this->migrationSnapshot(DB::connection(), ['notifications']));
        $this->assertSame(2, $user->unreadNotifications()->count());
        $badges = $this->createDomXPath($multiple)->query('//nav//span[contains(@class,"bg-red-600")]');
        $this->assertSame(2, $badges->length);
        foreach ($badges as $badge) {
            $this->assertSame('2', trim($badge->textContent));
        }
    }

    /** T-13-03：日付型とDBのdate値・API文字列を区別し、NULLはモデル単体で維持する。 */
    public function test_t_13_03_date_cast_and_resource_preserve_calendar_date_and_null(): void
    {
        $book = Book::factory()->create(['published_date' => '2024-02-29'])->fresh();
        $this->assertInstanceOf(Carbon::class, $book->published_date);
        $this->assertSame('2024-02-29', $book->published_date->format('Y-m-d'));
        $this->assertSame('2024-02-29', $book->getRawOriginal('published_date'));
        $this->getJson('/api/v1/books/'.$book->id)->assertOk()->assertJsonPath('data.published_date', '2024-02-29');
        $unsaved = new Book(['published_date' => null]);
        $this->assertNull($unsaved->published_date);
        $this->assertNull((new BookResource($unsaved))->resolve()['published_date']);
    }

    /** AC-13-01 / T-13-04：両ナビのリンクと仮経路の認証・標準503を確認する。 */
    public function test_t_13_04_navigation_and_temporary_routes_require_authentication(): void
    {
        $routes = ['reports.index' => '/reports', 'reading-plans.index' => '/reading-plans', 'notifications.index' => '/notifications'];
        $guest = $this->get(route('books.index'))->assertOk();
        foreach ($routes as $name => $path) {
            $this->assertSame(url($path), route($name));
            $this->get(route($name))->assertRedirect(route('login'));
        }
        $guestDom = $this->createDomXPath($guest);
        foreach (['reports.index', 'reading-plans.index'] as $name) {
            $this->assertSame(2, $guestDom->query('//nav//a[@href="'.route($name).'"]')->length);
        }
        $this->assertSame(0, $guestDom->query('//nav//a[@href="'.route('notifications.index').'"]')->length);
        $this->actingAs(User::factory()->create());
        $memberDom = $this->createDomXPath($this->get(route('books.index'))->assertOk());
        foreach ($routes as $name => $path) {
            $this->assertSame(2, $memberDom->query('//nav//a[@href="'.route($name).'"]')->length);
            if (in_array($name, ['reports.index', 'reading-plans.index'], true)) {
                $this->get($path)->assertOk()->assertViewIs($name);
            } else {
                $this->get($path)->assertStatus(503)->assertSee('Service Unavailable');
            }
        }
    }

    /** AC-13-03 / T-13-05：完成済み詳細・編集の表示形式を維持する。 */
    public function test_t_13_05_detail_and_edit_render_publication_date(): void
    {
        $book = Book::factory()->create(['published_date' => '2024-02-29']);
        $this->get(route('books.show', $book))->assertOk()->assertSee('2024-02-29');
        $edit = $this->actingAs($book->user)->get(route('books.edit', $book))->assertOk();
        $this->assertSame('2024-02-29', $this->createDomXPath($edit)->query('//input[@name="published_date"]')->item(0)->getAttribute('value'));
    }
}
