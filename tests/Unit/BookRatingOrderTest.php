<?php

/** 巨大な集計値・真の平均差・未評価を含む一覧の評価順を検証する。 */

namespace Tests\Unit;

use App\Models\Book;
use App\Support\BookRatingOrder;
use PHPUnit\Framework\TestCase;

class BookRatingOrderTest extends TestCase
{
    /** T-14-02：浮動小数点では消える平均差と、件数に依存しないID降順を確認する。 */
    public function test_exact_average_id_and_unrated_order(): void
    {
        $make = function (string $id, ?string $sum, string $count): Book {
            $book = new Book;
            $book->setRawAttributes(['id' => $id, 'rating_sum' => $sum, 'reviews_count' => $count]);

            return $book;
        };
        $order = new BookRatingOrder;
        $higher = $make('1', '40000000000000000001', '10000000000000000000');
        $lower = $make('18446744073709551615', '40000000000000000000', '10000000000000000000');
        $same = $make('18446744073709551614', '4', '1');
        $unrated = $make('18446744073709551615', null, '0');
        $otherUnrated = $make('18446744073709551614', null, '0');
        $this->assertLessThan(0, $order($higher, $lower));
        $this->assertGreaterThan(0, $order($lower, $higher));
        $this->assertLessThan(0, $order($lower, $same));
        $this->assertLessThan(0, $order($same, $unrated));
        $this->assertLessThan(0, $order($unrated, $otherUnrated));
        $this->assertSame(0, $order($unrated, $unrated));
    }
}
