<?php

/** ISBN・出版日の任意化移行と巻き戻しを使い捨てDBで検証する。 */

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OptionalBookMigrationTest extends TestCase
{
    /** T-15-01：既存値・関連・一意索引を保持し、NULLがあればdownを変更前に止める。 */
    public function test_nullable_migration_preserves_values_indexes_and_guards_rollback(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $database = 'testing_issue32_'.bin2hex(random_bytes(8));
        $original = DB::getDefaultConnection();
        $configuration = config('database.connections.'.$original);
        $configuration['url'] = null;
        config(['database.connections.issue32_admin' => $configuration]);
        config(['database.connections.issue32_migration' => array_replace($configuration, ['database' => $database])]);
        $created = false;
        try {
            DB::connection('issue32_admin')->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $created = true;
            $options = ['--database' => 'issue32_migration', '--force' => true, '--realpath' => true];
            $this->assertSame(0, Artisan::call('migrate', $options + ['--path' => [database_path('migrations/0001_01_01_000000_create_users_table.php'), database_path('migrations/2026_11_19_000000_create_bookshelf_tables.php')]]));
            DB::setDefaultConnection('issue32_migration');
            DB::table('users')->insert(['id' => 1, 'name' => '既存利用者', 'email' => 'legacy@example.test', 'password' => 'fixture']);
            $book = ['id' => 1, 'user_id' => 1, 'title' => '既存書籍', 'author' => '著者', 'isbn' => '0123456789012', 'published_date' => '2024-02-29', 'description' => '保持', 'created_at' => '2024-01-01 12:00:00'];
            DB::table('books')->insert($book);
            DB::table('genres')->insert(['id' => 1, 'name' => '既存ジャンル']);
            DB::table('book_genre')->insert(['book_id' => 1, 'genre_id' => 1]);
            DB::table('reviews')->insert(['book_id' => 1, 'user_id' => 1, 'rating' => 4, 'comment' => '保持']);
            $tables = ['users', 'books', 'genres', 'book_genre', 'reviews'];
            $snapshot = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
            $columns = fn () => DB::select("SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'books' AND COLUMN_NAME IN ('isbn', 'published_date') ORDER BY COLUMN_NAME");
            $indexSnapshot = fn () => DB::select("SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'books' ORDER BY INDEX_NAME, SEQ_IN_INDEX");
            $indexes = $indexSnapshot();
            $before = $snapshot();
            $migration = require database_path('migrations/2026_12_10_000000_make_book_isbn_and_published_date_nullable.php');
            $migration->up();
            $this->assertSame($before, $snapshot());
            $this->assertSame(['YES', 'YES'], array_column($columns(), 'IS_NULLABLE'));
            $this->assertEquals($indexes, $indexSnapshot());
            foreach ([['isbn' => null], ['published_date' => null], ['isbn' => null, 'published_date' => null]] as $nulls) {
                DB::table('books')->where('id', 1)->update($nulls);
                $beforeDown = $snapshot();
                try {
                    $migration->down();
                    $this->fail('NULLがあるdownが成功しました。');
                } catch (\RuntimeException $exception) {
                    $this->assertSame('ISBNまたは出版日が未登録のため、NOT NULLへ戻せません。', $exception->getMessage());
                }
                $this->assertSame(['YES', 'YES'], array_column($columns(), 'IS_NULLABLE'));
                $this->assertSame($beforeDown, $snapshot());
                DB::table('books')->where('id', 1)->update(['isbn' => $book['isbn'], 'published_date' => $book['published_date']]);
            }
            foreach ([2, 3] as $id) {
                DB::table('books')->insert(array_replace($book, ['id' => $id, 'isbn' => null, 'published_date' => null]));
            }
            try {
                DB::table('books')->insert(array_replace($book, ['id' => 4]));
                $this->fail('非NULLのISBN重複が成功しました。');
            } catch (QueryException $exception) {
                $this->assertSame(1062, $exception->errorInfo[1]);
            }
            DB::table('books')->whereIn('id', [2, 3])->delete();
            $beforeDown = $snapshot();
            $migration->down();
            $this->assertSame(['NO', 'NO'], array_column($columns(), 'IS_NULLABLE'));
            $this->assertSame($beforeDown, $snapshot());
            $this->assertEquals($indexes, $indexSnapshot());
            $migration->up();
            $this->assertSame($beforeDown, $snapshot());
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('issue32_migration');
            if ($created && preg_match('/\Atesting_issue32_[0-9a-f]{16}\z/', $database)) {
                DB::connection('issue32_admin')->statement('DROP DATABASE `'.$database.'`');
            }
            DB::purge('issue32_admin');
        }
    }
}
