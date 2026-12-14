<?php

/** 本人宛て通知の表示範囲・保存値・既読操作と削除連携を検証する。 */

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsApiBusinessGraph;
use Tests\Concerns\InteractsWithRenderedHtml;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use BuildsApiBusinessGraph, InteractsWithRenderedHtml;

    /** testing接続を確認し、単独実行でも自分のデータだけを準備・取消する。 */
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--force' => true]);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    /** 通知生成処理に依存せず送信済みデータを用意する。 */
    private function notification(User $user, array $changes = []): DatabaseNotification
    {
        return DatabaseNotification::create(array_replace([
            'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\ReadingPlanReminder',
            'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => ['plan_id' => 1, 'book_title' => '送信時の本', 'timing' => 'on_due_date', 'title' => '本日が読了予定日です', 'body' => '『送信時の本』の読了予定日は2026-12-15です。'],
            'read_at' => null, 'created_at' => '2026-12-01 01:02:03', 'updated_at' => '2026-12-01 01:02:03',
        ], $changes));
    }

    /** 全保存列をDBから取り直し、副作用を比較する。 */
    private function snapshot(): array
    {
        return collect(['users', 'books', 'genres', 'book_genre', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications', 'personal_access_tokens'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    /** T-19-01/02/06：認証・対象解決の各拒否が非空の業務データを変更しない。 */
    public function test_refused_requests_preserve_every_saved_value(): void
    {
        $graph = $this->createBusinessGraph();
        $other = $this->createBusinessGraph();
        $user = $graph['user'];
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $graph['book']->id]);
        $user->createToken('保存値比較');
        $own = $this->notification($user);
        $foreign = $this->notification($other['user']);
        $morph = $this->notification($user, ['notifiable_type' => Book::class]);
        $deleted = $this->notification($user);
        $deleted->delete();
        $ids = [$own->id, $foreign->id, $morph->id, $deleted->id, (string) Str::uuid(), 'invalid', '1'];
        $before = $this->snapshot();
        foreach ($before as $rows) {
            $this->assertNotSame('[]', $rows);
        }
        $this->get('/notifications')->assertRedirect(route('login'));
        $this->assertSame($before, $this->snapshot());
        foreach ($ids as $id) {
            $before = $this->snapshot();
            $this->post("/notifications/$id/read")->assertRedirect(route('login'));
            $this->assertSame($before, $this->snapshot());
        }
        $this->actingAs($user);
        foreach (array_slice($ids, 1) as $id) {
            $before = $this->snapshot();
            $this->post("/notifications/$id/read", ['user_id' => $other['user']->id, 'read_at' => '2000-01-01', 'data' => ['title' => '改変']])->assertNotFound();
            $this->assertSame($before, $this->snapshot());
        }
    }

    /** T-19-01/05：混在する80件超を本人・日時・UUIDの順で全件比較する。 */
    public function test_all_own_read_and_unread_notifications_are_ordered_without_mutation(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $expected = [];
        for ($i = 1; $i <= 85; $i++) {
            $id = sprintf('00000000-0000-4000-8000-%012d', $i);
            $time = $i % 3 === 0 ? '2026-12-02 00:00:00' : '2026-12-01 00:00:00';
            $this->notification($user, ['id' => $id, 'created_at' => $time, 'read_at' => $i % 2 ? null : '2026-12-03 00:00:00']);
            $expected[] = ['id' => $id, 'created_at' => $time];
            $this->notification($other, ['created_at' => $time]);
            $this->notification($user, ['notifiable_type' => Book::class, 'created_at' => $time]);
        }
        usort($expected, fn ($a, $b) => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);
        $before = $this->snapshot();
        $response = $this->actingAs($user)->get('/notifications?page=2')->assertOk()->assertViewIs('notifications.index');
        $this->assertSame(array_column($expected, 'id'), $response->viewData('notifications')->modelKeys());
        $dom = $this->createDomXPath($response);
        $this->assertSame(85, $dom->query('//main//ul/li')->length);
        $this->assertSame(43, $dom->query('//main//form')->length);
        $this->assertSame($before, $this->snapshot());
    }

    /** T-19-03：初回のサーバ時刻だけを保存し、再操作と送信値の改変を無視する。 */
    public function test_first_read_and_retry_preserve_initial_timestamp_data_and_badge_counts(): void
    {
        $graph = $this->createBusinessGraph();
        $other = $this->createBusinessGraph();
        $user = $graph['user'];
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $graph['book']->id]);
        $user->createToken('正常既読の保存値比較');
        $target = $this->notification($user);
        $before = $this->snapshot();
        $this->assertAllTablesPopulated($before);
        $this->travelTo(now()->setDateTime(2026, 12, 15, 1, 2, 3));
        $this->actingAs($user)->post(route('notifications.read', $target->id), ['user_id' => 999, 'read_at' => '2000-01-01', 'data' => ['title' => '改変']])
            ->assertRedirect(route('notifications.index'))->assertSessionHas('success', '通知を既読にしました。');
        $saved = $target->fresh();
        $this->assertSame('2026-12-15 01:02:03', $saved->getRawOriginal('read_at'));
        $this->assertSame('2026-12-15 01:02:03', $saved->getRawOriginal('updated_at'));
        $this->assertSame($target->data, $saved->data);
        $after = $this->snapshot();
        $expectedNotifications = json_decode($before['notifications'], true);
        foreach ($expectedNotifications as &$row) {
            if ($row['id'] === $target->id) {
                $row['read_at'] = $row['updated_at'] = '2026-12-15 01:02:03';
            }
        }
        unset($row);
        $this->assertSame($expectedNotifications, json_decode($after['notifications'], true));
        foreach ($before as $table => $rows) {
            if ($table !== 'notifications') {
                $this->assertSame($rows, $after[$table]);
            }
        }
        $dom = $this->createDomXPath($this->get('/notifications')->assertOk()->assertSee('通知を既読にしました。'));
        $this->assertSame(2, $dom->query('//nav//a[@href="'.route('notifications.index').'"]//span[normalize-space()="1"]')->length);
        $this->assertSame(1, $dom->query('//main//form')->length);
        $this->travelTo(now()->addDays(2));
        $beforeRetry = $this->snapshot();
        $this->post(route('notifications.read', $target->id))->assertRedirect(route('notifications.index'))->assertSessionHas('success', '通知を既読にしました。');
        $this->assertSame($beforeRetry, $this->snapshot());
        $this->travelBack();
    }

    /** 10表が空のために保存値比較が形だけになることを防ぐ。 */
    private function assertAllTablesPopulated(array $snapshot): void
    {
        $this->assertCount(10, $snapshot);
        foreach ($snapshot as $table => $rows) {
            $this->assertNotEmpty(json_decode($rows, true), $table.'の比較元が空です。');
        }
    }

    /** T-19-03：DB更新を経た保存障害でも、成功を返さず全保存値を取り消す。 */
    public function test_failure_after_notification_update_rolls_back_without_success_flash(): void
    {
        $graph = $this->createBusinessGraph();
        $this->createBusinessGraph();
        $user = $graph['user'];
        ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $graph['book']->id]);
        $user->createToken('保存障害時の比較');
        $target = $this->notification($user);
        $before = $this->snapshot();
        $this->assertAllTablesPopulated($before);
        $this->travelTo(now()->setDateTime(2026, 12, 15, 1, 2, 3));
        $dispatcher = DatabaseNotification::getEventDispatcher();
        $isolatedDispatcher = clone $dispatcher;
        $observed = null;
        $transactionLevel = null;
        $baselineTransactionLevel = DB::transactionLevel();
        $isolatedDispatcher->listen('eloquent.updated: '.DatabaseNotification::class, function ($notification) use ($target, &$observed, &$transactionLevel) {
            if ($notification->id === $target->id) {
                // updatedはSQL実行後。DBを再取得して障害が更新後・コミット前であることを証明する。
                $observed = (array) DB::table('notifications')->where('id', $target->id)->first();
                $transactionLevel = DB::transactionLevel();
                throw new \RuntimeException('通知更新後の試験用保存障害');
            }
        });
        try {
            DatabaseNotification::setEventDispatcher($isolatedDispatcher);
            $this->actingAs($user)->post(route('notifications.read', $target->id))
                ->assertStatus(500)->assertSessionMissing('success');
        } finally {
            // forgetによる既存リスナーの消去を避け、元のdispatcherそのものへ戻す。
            DatabaseNotification::setEventDispatcher($dispatcher);
            $this->travelBack();
        }
        $expectedUpdated = json_decode($before['notifications'], true);
        $expectedUpdated = collect($expectedUpdated)->firstWhere('id', $target->id);
        $expectedUpdated['read_at'] = $expectedUpdated['updated_at'] = '2026-12-15 01:02:03';
        $this->assertSame($expectedUpdated, $observed, '障害注入前にDB更新が実行される');
        $this->assertSame($dispatcher, DatabaseNotification::getEventDispatcher());
        $this->assertSame($before, $this->snapshot(), '障害時は全保存値が復元される');
        $this->assertGreaterThan($baselineTransactionLevel, $transactionLevel, '既読保存のコミット前に障害を発生させる');
    }

    /** T-19-04：各通知行の文面・色・アイコン・既読状態と保存内容を照合する。 */
    public function test_saved_reminder_content_and_fallback_survive_book_and_due_date_changes(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);
        $cases = [
            ['three_days_before', '読了予定日まであと3日です', 'です。', 'bg-blue-500', 'bg-blue-100', 'text-blue-600', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['on_due_date', '本日が読了予定日です', 'です。', 'bg-yellow-500', 'bg-yellow-100', 'text-yellow-700', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['three_days_after', '読了予定日から3日が経過しました', 'でした。', 'bg-red-500', 'bg-red-100', 'text-red-600', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
        ];
        $expected = [];
        foreach ($cases as [$timing, $title, $ending, $border, $background, $color, $icon]) {
            foreach ([false, true] as $read) {
                $body = '『送信時の本』の読了予定日は2026-12-15'.$ending;
                $notification = $this->notification($user, ['read_at' => $read ? '2026-12-02 00:00:00' : null, 'data' => ['plan_id' => $plan->id, 'book_title' => '送信時の本', 'timing' => $timing, 'title' => $title, 'body' => $body]]);
                $expected[$notification->id] = compact('title', 'body', 'border', 'background', 'color', 'icon', 'read');
            }
        }
        foreach ([null, 'unknown_timing'] as $timing) {
            foreach ([false, true] as $read) {
                $data = $timing === null ? [] : ['timing' => $timing];
                $notification = $this->notification($user, ['data' => $data, 'read_at' => $read ? '2026-12-02 00:00:00' : null]);
                $expected[$notification->id] = ['title' => '通知', 'body' => '', 'border' => 'bg-gray-300', 'background' => 'bg-gray-100', 'color' => 'text-gray-400', 'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9', 'read' => $read];
            }
        }
        $book->update(['title' => '変更した書名']);
        $plan->update(['target_date' => '2099-01-02']);
        $before = $this->snapshot();
        $response = $this->actingAs($user)->get('/notifications')->assertOk()->assertDontSee('変更した書名')->assertDontSee('2099-01-02');
        $dom = $this->createDomXPath($response);
        $rows = $dom->query('//main//ul/li');
        krsort($expected, SORT_STRING);
        $this->assertSame(array_keys($expected), $response->viewData('notifications')->modelKeys());
        $this->assertCount(count($expected), $rows);
        foreach (array_values($expected) as $index => $case) {
            $row = $rows->item($index);
            $titleNode = $dom->query('.//p[contains(@class,"font-semibold")]', $row);
            $bodyNode = $dom->query('.//p[contains(@class,"mt-1")]', $row);
            $this->assertCount(1, $titleNode);
            $this->assertCount(1, $bodyNode);
            $this->assertSame($case['title'], trim($titleNode->item(0)->textContent));
            $this->assertSame($case['body'], trim($bodyNode->item(0)->textContent));
            $iconNode = $dom->query('.//span[contains(@class,"h-10")]', $row)->item(0);
            $this->assertStringContainsString($case['read'] ? 'bg-gray-100' : $case['background'], $iconNode->getAttribute('class'));
            $svg = $dom->query('.//svg', $iconNode)->item(0);
            $this->assertStringContainsString($case['read'] ? 'text-gray-400' : $case['color'], $svg->getAttribute('class'));
            $this->assertSame($case['icon'], $dom->query('.//path', $svg)->item(0)->getAttribute('d'));
            $this->assertSame($case['read'] ? 0 : 1, $dom->query('.//span[normalize-space()="未読"]', $row)->length);
            $this->assertSame($case['read'] ? 0 : 1, $dom->query('.//form', $row)->length);
            $this->assertStringContainsString($case['read'] ? 'bg-white' : 'bg-blue-50/40', $row->getAttribute('class'));
            $borders = $dom->query('./span[@aria-hidden="true"]', $row);
            $this->assertSame($case['read'] ? 0 : 1, $borders->length);
            if (! $case['read']) {
                $this->assertStringContainsString($case['border'], $borders->item(0)->getAttribute('class'));
                $id = array_keys($expected)[$index];
                $this->assertSame(route('notifications.read', $id), $dom->query('.//form', $row)->item(0)->getAttribute('action'));
            }
        }
        $this->assertSame($before, $this->snapshot());
    }

    /** T-19-05：計画・Web/API書籍削除後は対象通知だけが一覧から消える。 */
    public function test_plan_and_book_deletion_remove_only_related_notifications_from_inbox(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $keep = $this->notification($user, ['data' => ['plan_id' => 0, 'title' => '保持する通知']]);
        foreach (['plan', 'web_book', 'api_book'] as $case) {
            $book = Book::factory()->create(['user_id' => $user->id]);
            $plan = ReadingPlan::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);
            foreach ([null, '2026-12-02 00:00:00'] as $read) {
                $this->notification($user, ['data' => ['plan_id' => $plan->id], 'read_at' => $read]);
            }
            if ($case === 'plan') {
                $this->delete(route('reading-plans.destroy', $plan))->assertRedirect();
            } elseif ($case === 'web_book') {
                $this->delete(route('books.destroy', $book))->assertRedirect();
            } else {
                $this->withToken($user->createToken('削除検証')->plainTextToken)->deleteJson('/api/v1/books/'.$book->id)->assertNoContent();
            }
            $user->unsetRelation('unreadNotifications');
            $this->assertSame([$keep->id], $this->get('/notifications')->assertOk()->viewData('notifications')->modelKeys());
        }
        $keep->delete();
        $user->unsetRelation('unreadNotifications');
        $response = $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('通知はありません。');
        $this->assertSame(0, $this->createDomXPath($response)->query('//nav//a[@href="'.route('notifications.index').'"]//span[contains(@class,"bg-red-600")]')->length);
    }
}
