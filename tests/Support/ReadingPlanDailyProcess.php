<?php

use App\Actions\DeleteBookReadingPlans;
use App\Actions\RunReadingPlanDailyBatch;
use App\Actions\SaveReadingPlan;
use App\Models\Book;
use App\Models\ReadingPlan;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** 日次バッチと既存操作を独立接続で同期実行するテスト専用プロセス。 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== 'testing') {
    exit(2);
}
DB::statement('SET SESSION innodb_lock_wait_timeout=8');
fwrite(STDERR, 'bookshelf-db-connection:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n");
Carbon::setTestNow('2026-12-21 11:00:00');
$operation = $argv[1];
$plan = ReadingPlan::findOrFail($argv[2]);
$user = $plan->user;
$pause = $argv[3] === 'pause';
$paused = false;
$pauseOn = $argv[4] ?? 'any';
$notificationWrites = 0;
DB::listen(function ($query) use ($operation, &$notificationWrites) {
    if ($operation === 'batch_fail_notify' && str_starts_with($query->sql, 'insert into `notifications`') && ++$notificationWrites === 2) {
        throw new RuntimeException('通知保存後の検証用障害');
    }
});
DB::listen(function ($query) use ($pause, &$paused, $pauseOn) {
    // 通知候補取得直後は失効の全確定後・通知のロック前。候補取得済みでも現在値を再確認させる。
    if ($pause && ! $paused && $pauseOn === 'between_phases' && str_starts_with($query->sql, 'select `id`, `book_id` from `reading_plans`') && str_contains($query->sql, '`status` in')) {
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('段階間の同期位置に未確定トランザクションがある');
        }
        $paused = true;
        echo "between_phases\n";
        fflush(STDOUT);
        if (trim(fgets(STDIN)) !== 'release') {
            exit(3);
        }
    }
    if ($pauseOn === 'between_phases') {
        return;
    }
    if ($pause && ! $paused && ($pauseOn !== 'notify' || str_starts_with($query->sql, 'insert into `notifications`')) && preg_match('/^(insert into `notifications`|update `reading_plans`|delete from `reading_plans`|delete from `books`)/', $query->sql)) {
        $paused = true;
        echo "locked\n";
        fflush(STDOUT);
        if (trim(fgets(STDIN)) !== 'release') {
            exit(3);
        }
    }
});
echo "ready\n";
fflush(STDOUT);
if (trim(fgets(STDIN)) !== 'go') {
    exit(4);
}
if (in_array($operation, ['batch', 'batch_fail_notify'])) {
    echo app(RunReadingPlanDailyBatch::class)->execute() ? "success\n" : "failure\n";
} elseif ($operation === 'book_delete') {
    DB::transaction(function () use ($plan) {
        $book = Book::whereKey($plan->book_id)->lockForUpdate()->firstOrFail();
        app(DeleteBookReadingPlans::class)->execute($book);
    });
    echo "success\n";
} else {
    app(SaveReadingPlan::class)->execute($user, $operation === 'update_due' ? 'update' : $operation, ['target_date' => $operation === 'update_due' ? '2026-12-24' : '2026-12-25'], $plan);
    echo "success\n";
}
