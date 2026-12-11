<?php

/** 独立プロセスと同期イベントでAPI保存の競合・参照先保護を検証する。 */

namespace Tests\Feature;

use App\Models\Genre;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsApiBusinessGraph;
use Tests\Concerns\ObservesConcurrentSql;
use Tests\TestCase;

class PublicBooksApiConcurrencyTest extends TestCase
{
    use BuildsApiBusinessGraph;
    use ObservesConcurrentSql;

    private array $graphs = [];

    private array $selectionGenres = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        config(['database.connections.api_race' => config('database.connections.mysql')]);
    }

    /** 子プロセスも公開testing設定だけを読み、待機上限を設定する。 */
    private function bootstrap(): string
    {
        return <<<'CHILD'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'testing') { exit(2); }
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
fwrite(STDERR, "bookshelf-db-connection:".Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
CHILD;
    }

    /** 対象・無関係の完全グラフと、保存時に選ぶ未所属ジャンルを分ける。 */
    private function fixtures(): array
    {
        $target = $this->createBusinessGraph('api_race');
        $this->graphs[] = $target;
        $this->graphs[] = $this->createBusinessGraph('api_race');
        $genre = Genre::factory()->make();
        $genre->setConnection('api_race')->save();
        $this->selectionGenres[] = $genre->id;
        $this->assertBusinessTablesNotEmpty($this->snapshot());

        return [$target['user'], $genre, $target['book']];
    }

    /** 今回追加したIDだけを片付け、非FK通知を取り残さない。 */
    private function cleanupFixtures(): void
    {
        foreach ($this->graphs as $graph) {
            $this->removeBusinessGraph($graph, 'api_race');
        }
        DB::connection('api_race')->table('genres')->whereIn('id', $this->selectionGenres)->delete();
    }

    /** 成功で置換する対象書籍と所属行以外の全保存値を比較する。 */
    private function withoutTargetChanges(array $snapshot, int $bookId): array
    {
        foreach (['books', 'book_genre'] as $table) {
            $snapshot[$table] = json_encode(array_values(array_filter(json_decode($snapshot[$table], true), fn ($row) => $row[$table === 'books' ? 'id' : 'book_id'] !== $bookId)));
        }

        return $snapshot;
    }

    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'notifications'])->mapWithKeys(fn ($table) => [$table => DB::connection('api_race')->table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public static function raceCases(): array
    {
        return [['update'], ['delete'], ['isbn'], ['genre'], ['user'], ['token'], ['owner']];
    }

    /** T-16-07：検証完了を同期して後勝ち・対象消失・参照消失・一意競合を実並行で確認する。 */
    #[DataProvider('raceCases')]
    public function test_concurrent_save_after_validation(string $case): void
    {
        $connection = DB::connection('api_race');
        $baseline = $this->snapshot();
        [$user, $genre, $book] = $this->fixtures();
        $referenceUser = User::factory()->make();
        $referenceUser->setConnection('api_race')->save();
        $token = $user->createToken('race');
        $isbn = '088'.str_pad((string) $book->id, 10, '0', STR_PAD_LEFT);
        $script = $this->bootstrap().<<<'CHILD'
$app->afterResolving(App\Http\Requests\Api\BookSaveRequest::class, function () {
 echo "ready\n"; fflush(STDOUT);
 if (trim(fgets(STDIN)) !== 'save') { exit(3); }
});
$body = ['user_id' => (int)$argv[3], 'title' => 'API後保存', 'author' => '並行著者', 'isbn' => $argv[4], 'published_date' => '2099-01-02', 'genres' => [(int)$argv[2]]];
$request = Illuminate\Http\Request::create('/api/v1/books/'.$argv[1], 'PUT', [], [], [], ['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_AUTHORIZATION'=>'Bearer '.getenv('BOOKSHELF_TEST_TOKEN')], json_encode($body));
$response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo json_encode(['status'=>$response->getStatusCode(),'body'=>json_decode($response->getContent(),true)],JSON_UNESCAPED_UNICODE)."\n";
CHILD;
        $stream = new InputStream;
        $process = new Process([PHP_BINARY, '-r', $script, (string) $book->id, (string) $genre->id, (string) $referenceUser->id, $isbn], base_path(), ['APP_ENV' => 'testing', 'BOOKSHELF_TEST_TOKEN' => $token->plainTextToken], $stream, 12);
        try {
            $process->start();
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $process->getErrorOutput());
            $connection->beginTransaction();
            match ($case) {
                'update' => $connection->table('books')->where('id', $book->id)->update(['title' => '先保存']),
                'delete' => $connection->table('books')->where('id', $book->id)->delete(),
                'isbn' => $connection->table('books')->insert(['user_id' => $user->id, 'title' => '競合ISBN', 'author' => '著者', 'isbn' => $isbn, 'published_date' => '2026-01-01']),
                'genre' => $connection->table('genres')->where('id', $genre->id)->delete(),
                'user' => $connection->table('users')->where('id', $user->id)->delete(),
                'token' => $connection->table('personal_access_tokens')->where('id', $token->accessToken->id)->delete(),
                'owner' => $connection->table('books')->where('id', $book->id)->update(['user_id' => $referenceUser->id]),
            };
            if (in_array($case, ['genre', 'user', 'token', 'owner'], true)) {
                $connection->commit();
            }
            $beforeRefusal = $this->snapshot();
            $this->assertBusinessTablesNotEmpty($beforeRefusal);
            $stream->write("save\n");
            if ($connection->transactionLevel()) {
                $this->waitForDatabaseLock($connection, $process, $case === 'isbn' ? 'update `books`' : 'for update');
                $connection->commit();
            }
            $stream->close();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $lines = explode("\n", trim($process->getOutput()));
            $result = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(match ($case) {
                'delete' => 404, 'user', 'token' => 401, 'owner' => 403, 'update' => 200, default => 422
            }, $result['status']);
            if ($case === 'update') {
                $this->assertSame($this->withoutTargetChanges($beforeRefusal, $book->id), $this->withoutTargetChanges($this->snapshot(), $book->id));
                $saved = $connection->table('books')->where('id', $book->id)->first();
                $this->assertSame('API後保存', $saved->title);
                $this->assertSame($isbn, $saved->isbn);
                $this->assertSame([$genre->id], $connection->table('book_genre')->where('book_id', $book->id)->pluck('genre_id')->all());
            } else {
                $this->assertSame($beforeRefusal, $this->snapshot());
                if (in_array($case, ['genre', 'isbn'], true)) {
                    $this->assertArrayHasKey(match ($case) {
                        'genre' => 'genres.0', 'user' => 'user_id', default => 'isbn'
                    }, $result['body']['errors']);
                }
            }
            if ($case === 'genre') {
                $this->assertSame(['genres.0' => ['選択されたジャンルは存在しません。']], $result['body']['errors']);
            }
        } finally {
            try {
                if ($connection->transactionLevel()) {
                    $connection->rollBack();
                }
                if ($process->isRunning()) {
                    $process->stop(0);
                }
                $stream->close();
                // 起動・同期に失敗しても、追加した参照ユーザーを含めて除去する。
                $userIds = array_unique([$user->id, $referenceUser->id]);
                $connection->table('personal_access_tokens')->where('id', $token->accessToken->id)->delete();
                $connection->table('users')->whereIn('id', $userIds)->delete();
                $this->cleanupFixtures();
                $this->assertSame($baseline, $this->snapshot());
            } finally {
                // 保存値の比較が失敗した場合も検証用接続を破棄する。
                DB::purge('api_race');
            }
        }
    }

    public static function referenceCases(): array
    {
        return [['users'], ['genres'], ['personal_access_tokens'], ['books']];
    }

    /** T-16-07：共有ロック取得を同期し、参照先削除が保存完了まで待機することをSQLで観測する。 */
    #[DataProvider('referenceCases')]
    public function test_shared_references_are_protected_until_commit(string $table): void
    {
        $connection = DB::connection('api_race');
        $baseline = $this->snapshot();
        [$user, $genre, $book] = $this->fixtures();
        $token = $user->createToken('protected-race');
        $script = $this->bootstrap().<<<'CHILD'
App\Models\Book::saving(function () {
 echo "locked\n"; fflush(STDOUT);
 if (trim(fgets(STDIN)) !== 'commit') { exit(3); }
});
$body = ['user_id'=>(int)$argv[3],'title'=>'参照保護','author'=>'著者','isbn'=>$argv[4],'published_date'=>'2099-01-02','genres'=>[(int)$argv[2]]];
$request=Illuminate\Http\Request::create('/api/v1/books/'.$argv[1],'PUT',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_AUTHORIZATION'=>'Bearer '.getenv('BOOKSHELF_TEST_TOKEN')],json_encode($body));
$response=$app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo $response->getStatusCode()."\n";
CHILD;
        $deleteScript = $this->bootstrap().<<<'CHILD'
try {
 Illuminate\Support\Facades\DB::beginTransaction();
 Illuminate\Support\Facades\DB::table($argv[1])->where('id',(int)$argv[2])->delete();
 echo "deleted\n"; fflush(STDOUT);
 if (trim(fgets(STDIN)) !== 'commit-delete') { exit(3); }
 Illuminate\Support\Facades\DB::commit();
} catch (Illuminate\Database\QueryException $e) {
 Illuminate\Support\Facades\DB::rollBack();
 echo 'constraint:'.($e->errorInfo[1]??0)."\n";
}
CHILD;
        $stream = new InputStream;
        $deleteStream = new InputStream;
        $beforeSave = $this->snapshot();
        $save = new Process([PHP_BINARY, '-r', $script, (string) $book->id, (string) $genre->id, (string) $user->id, $book->isbn], base_path(), ['APP_ENV' => 'testing', 'BOOKSHELF_TEST_TOKEN' => $token->plainTextToken], $stream, 12);
        $delete = new Process([PHP_BINARY, '-r', $deleteScript, $table, (string) match ($table) {
            'users' => $user->id, 'genres' => $genre->id, 'books' => $book->id, default => $token->accessToken->id
        }], base_path(), ['APP_ENV' => 'testing'], $deleteStream, 12);
        try {
            $save->start();
            $this->assertTrue($save->waitUntil(fn ($type, $output) => str_contains($output, "locked\n")), $save->getErrorOutput());
            $delete->start();
            $this->waitForDatabaseLock($connection, $delete, 'delete from `'.$table.'`', $save);
            $stream->write("commit\n");
            $stream->close();
            $this->assertSame(0, $save->wait(), $save->getErrorOutput());
            $this->assertStringContainsString('200', $save->getOutput(), $save->getErrorOutput());
            if ($table !== 'genres') {
                $this->assertTrue($delete->waitUntil(fn ($type, $output) => str_contains($output, "deleted\n")), $delete->getErrorOutput());
            }
            $savedSnapshot = $this->snapshot();
            $this->assertSame($this->withoutTargetChanges($beforeSave, $book->id), $this->withoutTargetChanges($savedSnapshot, $book->id));
            $saved = $connection->table('books')->where('id', $book->id)->first();
            $this->assertSame('参照保護', $saved->title);
            $this->assertSame([$genre->id], $connection->table('book_genre')->where('book_id', $book->id)->pluck('genre_id')->all());
            $deleteStream->write("commit-delete\n");
            $deleteStream->close();
            $this->assertSame(0, $delete->wait(), $delete->getErrorOutput());
            if ($table === 'genres') {
                $this->assertStringContainsString('constraint:1451', $delete->getOutput());
                $this->assertTrue($connection->table('genres')->where('id', $genre->id)->exists());
                $this->assertTrue($connection->table('book_genre')->where('book_id', $book->id)->where('genre_id', $genre->id)->exists());
            } else {
                $this->assertStringContainsString('deleted', $delete->getOutput());
                $this->assertFalse($connection->table($table)->where('id', match ($table) {
                    'users' => $user->id, 'books' => $book->id, default => $token->accessToken->id
                })->exists());
            }
            $expected = $savedSnapshot;
            foreach ($expected as $businessTable => $json) {
                $expected[$businessTable] = json_encode(array_values(array_filter(json_decode($json, true), fn ($row) => ! match ($businessTable) {
                    'users' => $table === 'users' && $row['id'] === $user->id,
                    'books' => in_array($table, ['users', 'books'], true) && $row['id'] === $book->id,
                    'book_genre', 'reviews', 'favorites' => in_array($table, ['users', 'books'], true) && $row['book_id'] === $book->id,
                    'review_likes' => in_array($table, ['users', 'books'], true) && $row['review_id'] === $this->graphs[0]['review']->id,
                    default => false,
                })));
            }
            $this->assertSame($expected, $this->snapshot());
        } finally {
            foreach ([$save, $delete] as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }
            $stream->close();
            $deleteStream->close();
            $connection->table('personal_access_tokens')->where('id', $token->accessToken->id)->delete();
            $connection->table('users')->where('id', $user->id)->delete();
            $this->cleanupFixtures();
            try {
                $this->assertSame($baseline, $this->snapshot());
            } finally {
                DB::purge('api_race');
            }
        }
    }
}
