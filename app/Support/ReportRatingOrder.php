<?php

/** レポートの集約行を正確な平均・件数・IDの順で比較する。 */

namespace App\Support;

use Brick\Math\BigInteger;
use stdClass;

class ReportRatingOrder
{
    /** 表示値へ丸めず、巨大な整数の交差積で平均降順を決める。 */
    public function __invoke(stdClass $left, stdClass $right): int
    {
        $leftCount = BigInteger::of((string) $left->review_count);
        $rightCount = BigInteger::of((string) $right->review_count);

        return BigInteger::of((string) $right->rating_sum)->multipliedBy($leftCount)
            ->compareTo(BigInteger::of((string) $left->rating_sum)->multipliedBy($rightCount))
            ?: $rightCount->compareTo($leftCount)
            ?: BigInteger::of((string) $left->id)->compareTo((string) $right->id);
    }
}
