<?php

/** 日次処理と計画操作の両先行順を独立MySQL接続の実待機で検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concerns\ObservesConcurrentSql;
use Tests\TestCase;

class ReadingPlanDailyConcurrencyTest extends TestCase
{
    use ObservesConcurrentSql;

    /** バッチと読了・期日変更・両削除の先行順、および並行バッチ。 */
    public static function operations(): array
    {
        $cases = [['batch', 'batch', '2026-12-21'], ['batch', 'batch', '2026-12-18'], ['update_due', 'batch', '2026-12-21'], ['update_due', 'batch', '2026-12-18']];
        foreach (['complete', 'update', 'delete', 'book_delete'] as $operation) {
            foreach (['2026-12-21', '2026-12-18'] as $date) {
                $cases[] = [$operation, 'batch', $date];
                $cases[] = ['batch', $operation, $date];
            }
        }

        return $cases;
    }

    /** T-21-04/06：現在値再確認・先行通知保持・後続削除の通知取消を検証する。 */
    #[DataProvider('operations')]
    public function test_real_lock_order_rechecks_current_values(string $firstOperation, string $secondOperation, string $date): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'target_date' => $date]);
        $firstStream = new InputStream;
        $secondStream = new InputStream;
        $first = new Process([PHP_BINARY, base_path('tests/Support/ReadingPlanDailyProcess.php'), $firstOperation, (string) $plan->id, 'pause', $firstOperation === 'batch' ? 'notify' : 'any'], base_path(), ['APP_ENV' => 'testing'], $firstStream, 15);
        $second = new Process([PHP_BINARY, base_path('tests/Support/ReadingPlanDailyProcess.php'), $secondOperation, (string) $plan->id, 'run'], base_path(), ['APP_ENV' => 'testing'], $secondStream, 15);
        try {
            $first->start();
            $this->assertTrue($first->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $first->getErrorOutput());
            // 後続プロセスにも先行変更前の計画を読み込ませておく。
            $second->start();
            $this->assertTrue($second->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $second->getErrorOutput());
            $firstStream->write("go\n");
            $this->assertTrue($first->waitUntil(fn ($type, $output) => str_contains($output, "locked\n")), $first->getErrorOutput());
            $secondStream->write("go\n");
            $this->waitForDatabaseLock(DB::connection(), $second, 'for update', $first);
            $firstStream->write("release\n");
            $firstStream->close();
            $secondStream->close();
            $this->assertSame(0, $first->wait(), $first->getOutput().$first->getErrorOutput());
            $this->assertSame(0, $second->wait(), $second->getOutput().$second->getErrorOutput());
            $this->assertStringEndsWith("success\n", $first->getOutput());
            $this->assertStringEndsWith("success\n", $second->getOutput());
            $operation = $firstOperation === 'batch' ? $secondOperation : $firstOperation;
            if (in_array($operation, ['delete', 'book_delete'])) {
                $this->assertNull($plan->fresh());
                $this->assertSame(0, $user->notifications()->count());
                $this->assertSame($operation !== 'book_delete', Book::whereKey($book->id)->exists());
            } else {
                $current = $plan->fresh();
                $this->assertSame(match ($operation) {
                    'complete' => 'completed', 'update', 'update_due' => 'in_progress', default => $date < '2026-12-21' ? 'expired' : 'in_progress'
                }, $current->status->value);
                $this->assertSame($operation === 'update_due' ? '2026-12-24' : ($operation === 'update' ? '2026-12-25' : $date), $current->target_date->format('Y-m-d'));
                // バッチ先行では通知保存SQLの後で停止し、通知後の操作を保証する。
                $notifications = $user->notifications()->get();
                $this->assertCount($firstOperation === 'batch' || $operation === 'update_due' ? 1 : 0, $notifications);
                foreach ($notifications as $notification) {
                    $this->assertSame($operation === 'update_due' ? '2026-12-24' : $date, $notification->data['target_date']);
                    $this->assertSame($operation === 'update_due' ? 'three_days_before' : ($date === '2026-12-21' ? 'on_due_date' : 'three_days_after'), $notification->data['timing']);
                    $this->assertSame($book->title, $notification->data['book_title']);
                }
                if ($operation === 'complete') {
                    $this->assertSame('2026-12-21 11:00:00', $current->getRawOriginal('completed_at'));
                }
            }
        } finally {
            $first->stop(0);
            $second->stop(0);
            $firstStream->close();
            $secondStream->close();
            $user->notifications()->delete();
            Book::whereKey($book->id)->delete();
            $user->delete();
        }
    }

    /** 失効確定後・通知前の読了、対象外／対象内への期日変更、両削除。 */
    public static function betweenPhaseOperations(): array
    {
        return [['complete'], ['update'], ['update_due'], ['delete'], ['book_delete']];
    }

    /** T-21-06：取得済みの通知候補より、段階間に確定した現在状態を優先する。 */
    #[DataProvider('betweenPhaseOperations')]
    public function test_operations_committed_after_expiry_are_rechecked_before_notification(string $operation): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'target_date' => '2026-12-18']);
        $stream = new InputStream;
        $batch = new Process([PHP_BINARY, base_path('tests/Support/ReadingPlanDailyProcess.php'), 'batch', (string) $plan->id, 'pause', 'between_phases'], base_path(), ['APP_ENV' => 'testing'], $stream, 15);
        $change = new Process([PHP_BINARY, base_path('tests/Support/ReadingPlanDailyProcess.php'), $operation, (string) $plan->id, 'run'], base_path(), ['APP_ENV' => 'testing'], "go\n", 15);
        try {
            $batch->start();
            $this->assertTrue($batch->waitUntil(fn ($type, $output) => str_contains($output, "ready\n")), $batch->getErrorOutput());
            $stream->write("go\n");
            $this->assertTrue($batch->waitUntil(fn ($type, $output) => str_contains($output, "between_phases\n")), $batch->getOutput().$batch->getErrorOutput());
            // 親の独立接続から失効の確定と未通知を確認してから、別接続で操作を完了する。
            $this->assertSame('expired', $plan->fresh()->status->value);
            $this->assertSame(0, $user->notifications()->count());
            $this->assertSame(0, $change->run(), $change->getOutput().$change->getErrorOutput());
            $this->assertStringEndsWith("success\n", $change->getOutput());
            $this->assertNotSame($this->childConnectionId($batch), $this->childConnectionId($change));
            $saved = $plan->fresh();
            if (in_array($operation, ['delete', 'book_delete'])) {
                $this->assertNull($saved);
            } else {
                $this->assertSame($operation === 'complete' ? 'completed' : 'in_progress', $saved->status->value);
                $this->assertSame(match ($operation) {
                    'update' => '2026-12-25', 'update_due' => '2026-12-24', default => '2026-12-18',
                }, $saved->target_date->format('Y-m-d'));
                $this->assertSame($operation === 'complete' ? '2026-12-21 11:00:00' : null, $saved->getRawOriginal('completed_at'));
            }
            $savedRow = $saved?->getRawOriginal();
            $bookRow = $book->fresh()?->getRawOriginal();
            $stream->write("release\n");
            $stream->close();
            $this->assertSame(0, $batch->wait(), $batch->getOutput().$batch->getErrorOutput());
            $this->assertStringEndsWith("success\n", $batch->getOutput());
            $this->assertSame($savedRow, $plan->fresh()?->getRawOriginal());
            $this->assertSame($bookRow, $book->fresh()?->getRawOriginal());
            $this->assertSame($operation !== 'book_delete', Book::whereKey($book->id)->exists());
            $notifications = $user->notifications()->get();
            $this->assertCount($operation === 'update_due' ? 1 : 0, $notifications);
            if ($operation === 'update_due') {
                $this->assertSame($plan->id, $notifications->sole()->data['plan_id']);
                $this->assertSame('2026-12-24', $notifications->sole()->data['target_date']);
                $this->assertSame('three_days_before', $notifications->sole()->data['timing']);
            }
        } finally {
            $batch->stop(0);
            $change->stop(0);
            $stream->close();
            $user->notifications()->delete();
            Book::whereKey($book->id)->delete();
            $user->delete();
        }
    }

    /** T-21-05：通知障害でも全失効と先行通知が別接続から見え、再開後も失効日時を保つ。 */
    public function test_notification_failure_preserves_expiry_commits_across_connections(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $plans = collect(range(1, 3))->map(fn () => ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'target_date' => '2026-12-18']));
        $failed = new Process([PHP_BINARY, base_path('tests/Support/ReadingPlanDailyProcess.php'), 'batch_fail_notify', (string) $plans[0]->id, 'run'], base_path(), ['APP_ENV' => 'testing'], "go\n", 15);
        try {
            $this->assertSame(0, $failed->run(), $failed->getOutput().$failed->getErrorOutput());
            $this->assertStringEndsWith("failure\n", $failed->getOutput());
            $this->assertSame(['expired', 'expired', 'expired'], $plans->map(fn ($plan) => $plan->fresh()->status->value)->all());
            $this->assertSame(['2026-12-21 11:00:00', '2026-12-21 11:00:00', '2026-12-21 11:00:00'], $plans->map(fn ($plan) => $plan->fresh()->getRawOriginal('updated_at'))->all());
            $this->assertSame([$plans[0]->id], $user->notifications()->get()->pluck('data.plan_id')->all());
            $savedPlans = $plans->map(fn ($plan) => $plan->fresh()->getRawOriginal())->all();
            $savedNotification = $user->notifications()->sole()->getRawOriginal();
            // 時刻を進めた別接続のCommand再実行でも、先行確定分を更新せず未処理分だけ補う。
            Carbon::setTestNow('2026-12-21 11:02:03');
            $this->artisan('reading-plans:daily')->assertExitCode(0);
            $this->assertSame($savedPlans, $plans->map(fn ($plan) => $plan->fresh()->getRawOriginal())->all());
            $this->assertSame($savedNotification, $user->notifications()->findOrFail($savedNotification['id'])->getRawOriginal());
            $notifications = $user->notifications()->reorder()->orderBy('data->plan_id')->get();
            $this->assertCount(3, $notifications);
            $this->assertSame($plans->pluck('id')->all(), $notifications->pluck('data.plan_id')->all());
            $this->assertSame(['three_days_after'], $notifications->pluck('data.timing')->unique()->values()->all());
            $snapshot = $notifications->map->getRawOriginal()->all();
            Carbon::setTestNow('2026-12-21 11:03:04');
            $this->artisan('reading-plans:daily')->assertExitCode(0);
            $this->assertSame($snapshot, $user->notifications()->reorder()->orderBy('data->plan_id')->get()->map->getRawOriginal()->all());
        } finally {
            Carbon::setTestNow();
            $failed->stop(0);
            $user->notifications()->delete();
            Book::whereKey($book->id)->delete();
            $user->delete();
        }
    }
}
