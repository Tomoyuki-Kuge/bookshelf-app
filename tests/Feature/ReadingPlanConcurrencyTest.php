<?php

/** 独立プロセスの実ロック待機で計画の保存直前の再確認を検証する。 */

namespace Tests\Feature;

use App\Actions\DeleteBookReadingPlans;
use App\Actions\SaveReadingPlan;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\ObservesConcurrentSql;
use Tests\TestCase;

class ReadingPlanConcurrencyTest extends TestCase
{
    use ObservesConcurrentSql;

    /** testing接続を確認し、テスト自身のデータを準備する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
    }

    /** 先行操作と後続操作の競合条件を用意する。 */
    public static function cases(): array
    {
        return [['create_create'], ['create_resume'], ['complete_complete'], ['complete_update'], ['update_update'], ['delete_update'], ['book_delete_update'], ['book_delete_create'], ['owner_update'], ['date_boundary'], ['update_delete'], ['book_delete_delete']];
    }

    /** T-18-06/07：先行確定後の重複・状態・不存在・本人を現在読み取りする。 */
    #[DataProvider('cases')]
    /** 計画操作の期待する保存値と応答を照合する。 */
    public function test_current_state_after_real_lock_wait(string $case): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'status' => 'expired']);
        $operation = match ($case) {
            'create_create', 'book_delete_create', 'date_boundary' => 'create',
            'update_delete', 'book_delete_delete' => 'delete',
            'complete_complete' => 'complete',
            default => 'update',
        };
        $script = <<<'CHILD'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'testing') { exit(2); }
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=5');
fwrite(STDERR, 'bookshelf-db-connection:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
$user=App\Models\User::findOrFail($argv[1]);
$plan=App\Models\ReadingPlan::findOrFail($argv[2]);
$input=['book_id'=>(int)$argv[3],'target_date'=>'2099-01-01'];
if ($argv[5]==='date_boundary') {
 Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-12-13 14:59:59','UTC'));
 $input['target_date']='2026-12-13';
 $request=App\Http\Requests\ReadingPlanRequest::create('/reading-plans','POST',$input);
 $request->setContainer($app)->setRedirector($app->make('redirect'));
 $request->validateResolved();
 Illuminate\Support\Facades\DB::listen(function ($query) {
  if (str_contains($query->sql,'`users`') && str_contains($query->sql,'for update')) {
   Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-12-13 15:00:00','UTC'));
  }
 });
}
echo "ready\n";fflush(STDOUT);
if (trim(fgets(STDIN)) !== 'save') { exit(3); }
try {
 app(App\Actions\SaveReadingPlan::class)->execute($user,$argv[4],$input,$argv[4]==='create'?null:$plan);
 echo "200\n";
} catch (Illuminate\Validation\ValidationException $e) { echo '422:'.json_encode($e->errors(),JSON_UNESCAPED_UNICODE)."\n";
} catch (Illuminate\Auth\Access\AuthorizationException $e) { echo "403\n";
} catch (Illuminate\Database\Eloquent\ModelNotFoundException $e) { echo "404\n"; }
CHILD;
        $stream = new InputStream;
        $process = new Process([PHP_BINARY, '-r', $script, (string) $user->id, (string) $plan->id, (string) $book->id, $operation, $case], base_path(), ['APP_ENV' => 'testing'], $stream, 12);
        $connection = DB::connection();
        try {
            $process->start();
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $process->getErrorOutput());
            $connection->beginTransaction();
            if (str_starts_with($case, 'book_delete')) {
                $locked = Book::whereKey($book->id)->lockForUpdate()->firstOrFail();
                app(DeleteBookReadingPlans::class)->execute($locked);
            } else {
                $first = match ($case) {
                    'create_create', 'create_resume' => 'create',
                    'complete_complete', 'complete_update' => 'complete',
                    'delete_update' => 'delete',
                    default => 'update',
                };
                if ($case === 'date_boundary') {
                    User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                } elseif ($case === 'owner_update') {
                    User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $plan->update(['user_id' => $other->id]);
                } else {
                    app(SaveReadingPlan::class)->execute($user, $first, ['book_id' => $book->id, 'target_date' => '2098-01-01'], $first === 'create' ? null : $plan);
                }
            }
            $snapshot = $this->snapshot($book->id);
            $stream->write("save\n");
            $this->waitForDatabaseLock($connection, $process, 'for update');
            $connection->commit();
            $stream->close();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $lines = explode("\n", trim($process->getOutput()));
            $result = end($lines);
            $expected = match ($case) {
                'create_create', 'create_resume', 'date_boundary' => '422:',
                'complete_complete', 'complete_update', 'owner_update' => '403',
                'delete_update', 'book_delete_update', 'book_delete_delete', 'book_delete_create' => $case === 'book_delete_create' ? '422:' : '404',
                default => '200',
            };
            $this->assertStringStartsWith($expected, $result);
            if ($expected !== '200') {
                $this->assertSame($snapshot, $this->snapshot($book->id));
            } elseif ($case === 'update_delete') {
                $this->assertNull($plan->fresh());
            } else {
                $this->assertSame('2099-01-01', $plan->fresh()->target_date->format('Y-m-d'));
                $this->assertSame(1, ReadingPlan::where('user_id', $user->id)->where('book_id', $book->id)->where('status', 'in_progress')->count());
            }
            if (str_starts_with($case, 'create_')) {
                $this->assertStringContainsString('この書籍は既に進行中の読書計画が存在します。', $result);
            }
        } finally {
            if ($connection->transactionLevel()) {
                $connection->rollBack();
            }
            if ($process->isRunning()) {
                $process->stop(0);
            }
            $stream->close();
            Book::whereKey($book->id)->delete();
            User::whereKey([$user->id, $other->id])->delete();
        }
    }

    /** 競合対象全履歴の日時・関連・状態を保存値のまま比較する。 */
    private function snapshot(int $bookId): string
    {
        return DB::table('reading_plans')->where('book_id', $bookId)->orderBy('id')->get()->toJson();
    }
}
