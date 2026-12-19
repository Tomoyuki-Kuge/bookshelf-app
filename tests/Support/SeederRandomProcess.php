<?php

/** 独立PHPプロセスだけでSeederの抽選結果を制御し、保存値を採取して取り消す。 */

namespace Database\Seeders {
    use Tests\Support\SeederRandomControl;

    /** 件数と評価の境界を、通常プロセスへ漏らさず指定する。 */
    function rand(int $min, int $max): int
    {
        return SeederRandomControl::integer($min, $max);
    }

    /** 評価別コメント候補の末尾を選択する。 */
    function array_rand(array $array, int $number = 1): int|string|array
    {
        return SeederRandomControl::$enabled ? array_key_last($array) : \array_rand($array, $number);
    }
}

namespace Illuminate\Support {
    use Tests\Support\SeederRandomControl;

    /** Collectionの抽選で先頭以外を選び、未制御時は標準処理を使う。 */
    function array_rand(array $array, int $number = 1): int|string|array
    {
        if (! SeederRandomControl::$enabled) {
            return \array_rand($array, $number);
        }
        $keys = array_slice(array_keys($array), -$number);

        return $number === 1 ? $keys[0] : $keys;
    }
}

namespace Tests\Support {
    /** このプロセス内のSeeder呼出し中だけ抽選を置き換える。 */
    final class SeederRandomControl
    {
        public static bool $enabled = false;

        private static int $bookIndex = 0;

        private static int $reviewIndex = 0;

        /** 件数2／4、評価1／5を交互に返す。 */
        public static function integer(int $min, int $max): int
        {
            if (! self::$enabled) {
                return \rand($min, $max);
            }
            if ($min === 2 && $max === 4) {
                return self::$bookIndex++ % 2 === 0 ? 2 : 4;
            }
            if ($min === 1 && $max === 5) {
                return self::$reviewIndex++ % 2 === 0 ? 1 : 5;
            }
            throw new \RuntimeException('想定外の抽選範囲です。');
        }
    }
}

namespace {
    use App\Models\User;
    use Database\Seeders\BookSeeder;
    use Database\Seeders\GenreSeeder;
    use Database\Seeders\ReviewSeeder;
    use Database\Seeders\UserSeeder;
    use Illuminate\Contracts\Console\Kernel;
    use Illuminate\Support\Facades\DB;
    use Tests\Support\SeederRandomControl;

    // 関数定義を先に確定し、オートロード後の関数解決キャッシュに依存しない。
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
        || DB::selectOne('SELECT DATABASE() AS name')->name !== 'testing'
        || ! str_starts_with(DB::selectOne('SELECT VERSION() AS version')->version, '8.4.')) {
        throw new RuntimeException('MySQL 8.4のtesting専用DB以外では実行しません。');
    }
    foreach (['users', 'genres', 'books', 'book_genre', 'reviews', 'favorites', 'review_likes', 'reading_plans', 'notifications', 'personal_access_tokens'] as $table) {
        if (DB::table($table)->exists()) {
            throw new RuntimeException('既存データがあるため削除せず停止します。');
        }
    }

    DB::beginTransaction();
    try {
        (new UserSeeder)->run();
        (new GenreSeeder)->run();
        User::factory()->create(['email' => 'random-owner@example.com']);
        SeederRandomControl::$enabled = true;
        (new BookSeeder)->run();
        (new ReviewSeeder)->run();
        SeederRandomControl::$enabled = false;
        $books = DB::table('books')->join('users', 'users.id', '=', 'books.user_id')->orderBy('books.id')->get(['books.isbn', 'users.email as owner_email'])->map(fn ($row) => (array) $row)->all();
        $reviews = DB::table('reviews')->join('books', 'books.id', '=', 'reviews.book_id')->join('users', 'users.id', '=', 'reviews.user_id')->orderBy('reviews.id')->get(['books.isbn', 'users.email', 'reviews.rating', 'reviews.comment'])->map(fn ($row) => (array) $row)->all();
        $result = ['books' => $books, 'reviews' => $reviews];
    } finally {
        SeederRandomControl::$enabled = false;
        DB::rollBack();
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
