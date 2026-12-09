<?php

/** 書籍一覧の平均評価を正確に比較し、同平均と未評価をID降順に並べる。 */

namespace App\Support;

use App\Models\Book;
use Brick\Math\BigInteger;

class BookRatingOrder
{
    /** 未評価を末尾へ送り、評価ありは交差積で未丸め平均を比較する。 */
    public function __invoke(Book $left, Book $right): int
    {
        $leftCount = BigInteger::of((string) $left->reviews_count);
        $rightCount = BigInteger::of((string) $right->reviews_count);
        if ($leftCount->isZero() || $rightCount->isZero()) {
            $averageOrder = (int) $leftCount->isZero() <=> (int) $rightCount->isZero();
        } else {
            $averageOrder = BigInteger::of((string) $right->rating_sum)->multipliedBy($leftCount)
                ->compareTo(BigInteger::of((string) $left->rating_sum)->multipliedBy($rightCount));
        }

        return $averageOrder ?: BigInteger::of((string) $right->getAttributes()['id'])
            ->compareTo((string) $left->getAttributes()['id']);
    }
}
