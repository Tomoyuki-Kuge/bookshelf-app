<?php

/** テスト自身で独立した読書計画を用意する。 */

namespace Database\Factories;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReadingPlanFactory extends Factory
{
    /** 関連を含む独立した計画データを生成する。 */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'book_id' => Book::factory(), 'target_date' => now('Asia/Tokyo')->addDay()->format('Y-m-d'), 'status' => ReadingPlanStatus::InProgress, 'completed_at' => null];
    }
}
