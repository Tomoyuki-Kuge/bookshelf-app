<?php

/** 通知・認可を確認するための相対期日の読書計画6件を追加する。 */

namespace Database\Seeders;

use App\Models\ReadingPlan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReadingPlanSeeder extends Seeder
{
    /** 同じ日本時間の基準日で6件を計算し、既存計画には触れない。 */
    public function run(): void
    {
        $today = Carbon::today('Asia/Tokyo');
        DB::transaction(function () use ($today) {
            [$users, $books] = SeedReferences::usersAndBooks(self::class, array_slice(UserSeeder::USERS, 0, 2), array_slice(BookSeeder::BOOKS, 0, 6));
            foreach ([3, 0, -3, 7, -10, 5] as $index => $days) {
                ReadingPlan::create([
                    'user_id' => $users[$index === 5 ? 'B' : 'A']->id,
                    'book_id' => $books[$index + 1]->id,
                    'target_date' => $today->copy()->addDays($days)->format('Y-m-d'),
                    'status' => $index === 4 ? 'completed' : 'in_progress',
                    'completed_at' => $index === 4 ? $today->copy()->subDays(5)->utc() : null,
                ]);
            }
        });
    }
}
