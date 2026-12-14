<?php

/** 実際の独立接続とロック待機により通知の初回既読日時保持を検証する。 */

namespace Tests\Feature;

use App\Http\Controllers\NotificationController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\ObservesConcurrentSql;
use Tests\TestCase;

class NotificationConcurrencyTest extends TestCase
{
    use ObservesConcurrentSql;

    /** 先行既読と先行削除をそれぞれ検証する。 */
    public static function operations(): array
    {
        return [['read'], ['delete']];
    }

    /** T-19-02/03：後続要求が先行コミット後の保存値で再判定する。 */
    #[DataProvider('operations')]
    public function test_waiting_request_preserves_first_commit(string $operation): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        $user = User::factory()->create();
        $id = (string) Str::uuid();
        $user->notifications()->create(['id' => $id, 'type' => 'test', 'data' => ['title' => '並行既読'], 'read_at' => null]);
        $script = <<<'CHILD'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'testing') { exit(2); }
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=5');
fwrite(STDERR, 'bookshelf-db-connection:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
$user=App\Models\User::findOrFail($argv[1]);
$request=Illuminate\Http\Request::create('/notifications/'.$argv[2].'/read','POST');
$request->setUserResolver(fn()=>$user);
Illuminate\Support\Carbon::setTestNow('2026-12-17 04:05:06');
echo "ready\n"; fflush(STDOUT);
if (trim(fgets(STDIN)) !== 'read') { exit(3); }
try {
 $response=app(App\Http\Controllers\NotificationController::class)->read($request,$argv[2]);
 echo $response->getStatusCode()."\n";
} catch (Illuminate\Database\Eloquent\ModelNotFoundException $e) { echo "404\n"; }
CHILD;
        $stream = new InputStream;
        $process = new Process([PHP_BINARY, '-r', $script, (string) $user->id, $id], base_path(), ['APP_ENV' => 'testing'], $stream, 12);
        $connection = DB::connection();
        try {
            $process->start();
            $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $process->getErrorOutput());
            $connection->beginTransaction();
            if ($operation === 'read') {
                Carbon::setTestNow('2026-12-15 01:02:03');
                $request = Request::create('/notifications/'.$id.'/read', 'POST');
                $request->setUserResolver(fn () => $user);
                app(NotificationController::class)->read($request, $id);
            } else {
                $user->notifications()->whereKey($id)->delete();
            }
            $expected = DB::table('notifications')->where('id', $id)->first();
            $stream->write("read\n");
            $this->waitForDatabaseLock($connection, $process, 'for update');
            $connection->commit();
            $stream->close();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $this->assertStringEndsWith($operation === 'read' ? "302\n" : "404\n", $process->getOutput());
            $this->assertEquals($expected, DB::table('notifications')->where('id', $id)->first());
            if ($operation === 'read') {
                $this->assertSame('2026-12-15 01:02:03', $expected->read_at);
            }
        } finally {
            if ($connection->transactionLevel()) {
                $connection->rollBack();
            }
            $process->stop();
            Carbon::setTestNow();
            DB::table('notifications')->where('id', $id)->delete();
            $user->delete();
        }
    }
}
