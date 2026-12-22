<?php

/** 読書計画の日次二段階処理を起動し、安全な終了結果を返す。 */

namespace App\Console\Commands;

use App\Actions\RunReadingPlanDailyBatch as DailyBatch;
use Illuminate\Console\Command;

class RunReadingPlanDailyBatch extends Command
{
    protected $signature = 'reading-plans:daily';

    protected $description = '期限切れの読書計画を更新し、当日対象の通知を作成します。';

    /** 障害の詳細を標準出力へ出さず終了コードで通知する。 */
    public function handle(DailyBatch $batch): int
    {
        return $batch->execute() ? self::SUCCESS : self::FAILURE;
    }
}
