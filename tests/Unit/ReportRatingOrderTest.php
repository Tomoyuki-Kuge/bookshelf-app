<?php

/** 巨大な合計・件数・IDでもレポートの平均差と同率順を保つことを検証する。 */

namespace Tests\Unit;

use App\Support\ReportRatingOrder;
use PHPUnit\Framework\TestCase;

class ReportRatingOrderTest extends TestCase
{
    /** 浮動小数点で消える平均差と通常整数で溢れる交差積を比較する。 */
    public function test_arbitrary_precision_mean_count_and_id_tiebreaks(): void
    {
        $order = new ReportRatingOrder;
        $low = (object) ['id' => '18446744073709551614', 'rating_sum' => '40000000000000000000', 'review_count' => '10000000000000000000'];
        $high = (object) ['id' => '18446744073709551615', 'rating_sum' => '40000000000000000001', 'review_count' => '10000000000000000000'];
        $this->assertLessThan(0, $order($high, $low));
        $this->assertGreaterThan(0, $order($low, $high));
        $more = (object) ['id' => '18446744073709551615', 'rating_sum' => '40000000000000000004', 'review_count' => '10000000000000000001'];
        $this->assertLessThan(0, $order($more, $low));
        $this->assertGreaterThan(0, $order($low, $more));
        $next = clone $low;
        $next->id = '18446744073709551615';
        $this->assertLessThan(0, $order($low, $next));
        $this->assertGreaterThan(0, $order($next, $low));
        $this->assertSame(0, $order($low, $low));
    }
}
