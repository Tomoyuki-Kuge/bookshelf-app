<?php

/** 日次の期限更新・通知・再実行・部分失敗の保存結果を検証する。 */

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\BuildsApiBusinessGraph;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class ReadingPlanDailyBatchTest extends TestCase
{
    use BuildsApiBusinessGraph, InteractsWithRenderedHtml;

    /** testingだけに通常migrationを適用し、自分の変更を最後に取り消す。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 月年境界とUTCとの暦日差を含める。 */
    public static function dates(): array
    {
        return [['2026-12-31 15:00:00', '2027-01-01'], ['2026-02-28 15:00:00', '2026-03-01'], ['2026-12-21 11:00:00', '2026-12-21']];
    }

    /** T-21-01〜03/07：全状態と通知対象日の前後を厳密に比較する。 */
    #[DataProvider('dates')]
    public function test_daily_matrix_expires_before_notifications_and_preserves_payload(string $utc, string $date): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC')->subMinutes(2));
        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => '時点を残す本']);
        $expected = [];
        $plans = [];
        foreach (ReadingPlanStatus::cases() as $status) {
            foreach (range(-5, 4) as $offset) {
                $target = Carbon::parse($date)->addDays($offset)->format('Y-m-d');
                $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'status' => $status, 'target_date' => $target, 'completed_at' => $status === ReadingPlanStatus::Completed ? '2026-01-01 01:02:03' : null]);
                $plan = $plan->fresh();
                $plans[] = [$plan, $status === ReadingPlanStatus::InProgress && $offset < 0 ? ReadingPlanStatus::Expired : $status];
                if (($status === ReadingPlanStatus::InProgress && in_array($offset, [0, 3])) || ($status !== ReadingPlanStatus::Completed && $offset === -3)) {
                    $timing = match ($offset) {
                        3 => 'three_days_before', 0 => 'on_due_date', -3 => 'three_days_after'
                    };
                    $title = match ($offset) {
                        3 => '読了予定日まであと3日です', 0 => '本日が読了予定日です', -3 => '読了予定日から3日が経過しました'
                    };
                    $expected[$plan->id] = ['plan_id' => $plan->id, 'book_title' => '時点を残す本', 'timing' => $timing, 'title' => $title, 'body' => "『時点を残す本』の読了予定日は{$target}".($offset === -3 ? 'でした。' : 'です。'), 'target_date' => $target];
                }
            }
        }
        $deleted = ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => $date]);
        $deleted->delete();
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        DB::listen(function ($query) use ($plans) {
            if (str_starts_with($query->sql, 'insert into `notifications`')) {
                foreach ($plans as [$plan, $status]) {
                    $this->assertSame($status, $plan->fresh()->status, '通知作成より先に全候補の期限更新が完了している');
                }
            }
        });
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        foreach ($plans as [$plan, $status]) {
            $saved = $plan->fresh();
            $expectedRow = $plan->getRawOriginal();
            if ($plan->status !== $status) {
                $expectedRow['status'] = $status->value;
                $expectedRow['updated_at'] = $utc;
            }
            $this->assertSame($expectedRow, $saved->getRawOriginal());
        }
        $actual = $user->notifications()->get()->mapWithKeys(fn ($n) => [$n->data['plan_id'] => $n->data])->sortKeys()->all();
        ksort($expected);
        $this->assertSame($expected, $actual);
        foreach ($user->notifications as $notification) {
            $this->assertSame(ReadingPlanReminder::class, $notification->type);
            $this->assertNull($notification->read_at);
            $this->assertSame($utc, $notification->getRawOriginal('created_at'));
        }
        $snapshot = DB::table('notifications')->orderBy('id')->get()->toJson();
        Carbon::setTestNow(Carbon::parse($utc, 'UTC')->addMinute());
        $book->update(['title' => '変更した本']);
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame($snapshot, DB::table('notifications')->orderBy('id')->get()->toJson());
    }

    /** T-21-01：日本時間20時だけが実行対象となる単一Schedule。 */
    public function test_schedule_uses_tokyo_twenty_oclock(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'reading-plans:daily'));
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('0 20 * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);
        foreach (['2026-12-21 10:59:00' => false, '2026-12-21 11:00:00' => true, '2026-12-21 20:00:00' => false] as $utc => $due) {
            Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
            $this->assertSame($due, $event->isDue(app()));
        }
    }

    /** T-21-04/07・AC-21-03結合：既読・別受信者・別計画を区別し期日戻しでも再送しない。 */
    public function test_reruns_preserve_read_notifications_and_do_not_merge_other_recipients_or_plans(): void
    {
        Carbon::setTestNow('2026-12-21 11:00:00');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'target_date' => '2026-12-24']);
        $other->notify(new ReadingPlanReminder($plan->id, '別受信者', '2026-12-24', 'three_days_before'));
        $user->notify(new ReadingPlanReminder($plan->id + 999, '別計画', '2026-12-24', 'three_days_before'));
        $user->notify(new ReadingPlanReminder($plan->id, '別タイミング', '2026-12-24', 'on_due_date'));
        $preservedIds = DB::table('notifications')->pluck('id')->all();
        $preserved = DB::table('notifications')->whereIn('id', $preservedIds)->orderBy('id')->get()->toJson();
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $notification = $user->notifications()->where('data->book_title', $plan->book->title)->firstOrFail();
        $originalData = $notification->data;
        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('読了予定日まであと3日です');
        $this->actingAs($user)->post(route('notifications.read', $notification->id))->assertRedirect(route('notifications.index'));
        $readAt = $notification->fresh()->getRawOriginal('read_at');
        $this->assertSame(2, $user->unreadNotifications()->count());
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $plan->update(['target_date' => '2026-12-21']);
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame(2, $user->notifications()->where('data->plan_id', $plan->id)->where('data->book_title', $plan->book->title)->count());
        $plan->update(['target_date' => '2026-12-24']);
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame($originalData, $notification->fresh()->data);
        $this->assertSame($readAt, $notification->fresh()->getRawOriginal('read_at'));
        $this->assertSame($preserved, DB::table('notifications')->whereIn('id', $preservedIds)->orderBy('id')->get()->toJson());
        $this->assertSame(5, DB::table('notifications')->count());
        $this->get(route('notifications.index'))->assertOk();
    }

    /** T-21-05：実SQL後の障害を両フェーズで起こす。 */
    public static function phases(): array
    {
        return [['expire'], ['notify']];
    }

    #[DataProvider('phases')]
    public function test_failure_rolls_back_only_current_plan_stops_and_can_resume(string $phase): void
    {
        Carbon::setTestNow('2026-12-21 11:00:00');
        $graph = $this->createBusinessGraph();
        $graph['user']->createToken('障害後の保存値比較');
        // 通知障害でも、先に全計画の失効更新が確定する組合せを使う。
        $plans = collect(range(1, 3))->map(fn () => ReadingPlan::factory()->create(['target_date' => '2026-12-18']));
        $beforeFailure = $this->snapshot();
        foreach ($beforeFailure as $rows) {
            $this->assertNotSame('[]', $rows);
        }
        $existingIds = DB::table('notifications')->pluck('id')->all();
        $fail = true;
        $writes = 0;
        DB::listen(function ($query) use ($phase, &$fail, &$writes) {
            if ($fail && str_starts_with($query->sql, $phase === 'expire' ? 'update `reading_plans`' : 'insert into `notifications`') && ++$writes === 2) {
                throw new RuntimeException('秘密のSQL password=do-not-log');
            }
        });
        $logger = \Mockery::mock();
        Log::shouldReceive('channel')->with('daily')->once()->andReturn($logger);
        $logger->shouldReceive('error')->once()->with('読書計画の日次処理に失敗しました。', ['phase' => $phase, 'plan_id' => $plans[1]->id, 'exception_class' => RuntimeException::class]);
        Carbon::setTestNow('2026-12-21 11:01:02');
        $this->assertSame(1, Artisan::call('reading-plans:daily'));
        $this->assertSame('', Artisan::output());
        if ($phase === 'expire') {
            $this->assertSame(['expired', 'in_progress', 'in_progress'], $plans->map(fn ($p) => $p->fresh()->status->value)->all());
            $this->assertDatabaseCount('notifications', 1);
        } else {
            $this->assertSame([$plans[0]->id], DB::table('notifications')->whereNotIn('id', $existingIds)->get()->map(fn ($n) => json_decode($n->data, true)['plan_id'])->all());
        }
        $afterFailure = $this->snapshot();
        foreach ($beforeFailure as $table => $rows) {
            if (! in_array($table, ['reading_plans', 'notifications'])) {
                $this->assertSame($rows, $afterFailure[$table]);
            }
        }
        $expectedPlans = json_decode($beforeFailure['reading_plans'], true);
        foreach ($expectedPlans as &$row) {
            if ($phase === 'notify' || $row['id'] === $plans[0]->id) {
                $row['status'] = 'expired';
                $row['updated_at'] = '2026-12-21 11:01:02';
            }
        }
        unset($row);
        $this->assertSame($expectedPlans, json_decode($afterFailure['reading_plans'], true));
        $this->assertSame(json_decode($beforeFailure['notifications'], true), DB::table('notifications')->whereIn('id', $existingIds)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $fail = false;
        Carbon::setTestNow('2026-12-21 11:02:03');
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 4);
        $snapshot = $this->snapshot();
        Carbon::setTestNow('2026-12-21 11:03:04');
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame($snapshot, $this->snapshot());
    }

    /** T-21-01/05：実行途中の日付変更に引きずられず、復旧日に過去通知を追送しない。 */
    public function test_business_day_is_fixed_and_next_run_does_not_backfill(): void
    {
        Carbon::setTestNow('2026-12-31 14:59:59');
        $expired = ReadingPlan::factory()->create(['target_date' => '2026-12-28']);
        $before = ReadingPlan::factory()->create(['target_date' => '2027-01-03']);
        $missed = ReadingPlan::factory()->create(['target_date' => '2026-12-30']);
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'update `reading_plans`')) {
                Carbon::setTestNow('2026-12-31 15:00:01');
            }
        });
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame([$expired->id, $before->id], DB::table('notifications')->orderBy('created_at')->orderBy('data->plan_id')->get()->map(fn ($n) => json_decode($n->data, true)['plan_id'])->all());
        $this->assertSame(ReadingPlanStatus::Expired, $missed->fresh()->status);
        Carbon::setTestNow('2027-01-02 11:00:00');
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertDatabaseCount('notifications', 3);
        $this->assertSame(1, $missed->user->notifications()->count());
        $this->assertSame('three_days_after', $missed->user->notifications()->first()->data['timing']);
    }

    /** T-21-07・AC-21-03：実通知から既読再表示まで非空10表の変更範囲を確認する。 */
    public function test_generated_notification_read_flow_changes_only_read_timestamps_and_badges(): void
    {
        $this->withoutVite();
        Carbon::setTestNow('2026-12-21 11:00:00');
        $graph = $this->createBusinessGraph();
        $other = $this->createBusinessGraph();
        $user = $graph['user'];
        $user->createToken('日次結合検証');
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $graph['book']->id, 'target_date' => '2026-12-21']);
        $before = $this->snapshot();
        foreach ($before as $rows) {
            $this->assertNotSame('[]', $rows);
        }
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $notification = $user->notifications()->where('data->plan_id', $plan->id)->firstOrFail();
        $afterBatch = $this->snapshot();
        foreach ($before as $table => $rows) {
            if ($table !== 'notifications') {
                $this->assertSame($rows, $afterBatch[$table]);
            }
        }
        $this->assertSame(json_decode($before['notifications'], true), DB::table('notifications')->where('id', '<>', $notification->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $dom = $this->createDomXPath($this->actingAs($user->fresh())->get('/notifications')->assertOk());
        $this->assertSame(2, $dom->query('//nav//a[@href="'.route('notifications.index').'"]//span[normalize-space()="2"]')->length);
        $this->assertSame(1, $dom->query('//main//form[@action="'.route('notifications.read', $notification->id).'"]')->length);
        Carbon::setTestNow('2026-12-21 11:01:02');
        $this->actingAs($user->fresh())->post(route('notifications.read', $notification->id), ['read_at' => '1999-01-01', 'user_id' => $other['user']->id])
            ->assertRedirect(route('notifications.index'))->assertSessionHas('success', '通知を既読にしました。');
        $expected = $afterBatch;
        $expectedNotifications = json_decode($expected['notifications'], true);
        foreach ($expectedNotifications as &$row) {
            if ($row['id'] === $notification->id) {
                $row['read_at'] = $row['updated_at'] = '2026-12-21 11:01:02';
            }
        }
        unset($row);
        $afterRead = $this->snapshot();
        $this->assertSame($expectedNotifications, json_decode($afterRead['notifications'], true));
        foreach ($afterBatch as $table => $rows) {
            if ($table !== 'notifications') {
                $this->assertSame($rows, $afterRead[$table]);
            }
        }
        $dom = $this->createDomXPath($this->actingAs($user->fresh())->get('/notifications')->assertOk()->assertSee('通知を既読にしました。'));
        $this->assertSame(2, $dom->query('//nav//a[@href="'.route('notifications.index').'"]//span[normalize-space()="1"]')->length);
        $this->assertSame(0, $dom->query('//main//form[@action="'.route('notifications.read', $notification->id).'"]')->length);
        $this->artisan('reading-plans:daily')->assertExitCode(0);
        $this->assertSame($afterRead, $this->snapshot());
        Carbon::setTestNow('2026-12-22 12:03:04');
        $this->actingAs($user->fresh())->post(route('notifications.read', $notification->id))->assertRedirect(route('notifications.index'));
        $this->assertSame($afterRead, $this->snapshot());
    }

    /** T-21-05：日次ログの実出力に段階・対象・例外種別だけを残す。 */
    public function test_failure_log_does_not_expose_exception_message_or_sql(): void
    {
        Carbon::setTestNow('2026-12-21 11:00:00');
        $plan = ReadingPlan::factory()->create(['target_date' => '2026-12-20']);
        $stem = sys_get_temp_dir().'/bookshelf-daily-'.bin2hex(random_bytes(8));
        config(['logging.channels.daily.path' => $stem.'.log']);
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'update `reading_plans`')) {
                throw new RuntimeException('SECRET password=bad token=bad SELECT * FROM users');
            }
        });
        try {
            $this->assertSame(1, Artisan::call('reading-plans:daily'));
            $this->assertSame('', Artisan::output());
            Log::forgetChannel('daily');
            $files = glob($stem.'-*.log');
            $this->assertCount(1, $files);
            $contents = file_get_contents($files[0]);
            $this->assertStringContainsString('"phase":"expire"', $contents);
            $this->assertStringContainsString('"plan_id":'.$plan->id, $contents);
            $this->assertStringContainsString('"exception_class":"RuntimeException"', $contents);
            foreach (['SECRET', 'password', 'token', 'SELECT', 'reading_plans', 'trace', 'stack'] as $secret) {
                $this->assertStringNotContainsString($secret, $contents);
            }
            $this->assertSame('in_progress', $plan->fresh()->status->value);
        } finally {
            Log::forgetChannel('daily');
            foreach (glob($stem.'-*.log') as $file) {
                unlink($file);
            }
        }
    }

    /** 業務10表を保存された全列のまま比較する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications', 'personal_access_tokens'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }
}
