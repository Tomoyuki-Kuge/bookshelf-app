<?php

/** 初期データのDatabaseSeederの責務を実行する。 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /** 依存順に投入し、途中失敗はこの実行全体を取り消す。 */
    public function run(): void
    {
        DB::transaction(function () {
            $this->call([UserSeeder::class, GenreSeeder::class, BookSeeder::class]);
            // 戻り値はこの実行内だけに保持し、過去の投入対象を再利用しない。
            $reviewIds = $this->resolve(ReviewSeeder::class)->__invoke();
            $this->call(FavoriteSeeder::class);
            $this->callWith(ReviewLikeSeeder::class, ['reviewIds' => $reviewIds]);
            $this->call(ReadingPlanSeeder::class);
        });
    }
}
