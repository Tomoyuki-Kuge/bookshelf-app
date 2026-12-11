<?php

/** 独立プロセスの接続IDとMySQLの実ロック待機関係を観測する。 */

namespace Tests\Concerns;

use Illuminate\Database\Connection;
use Symfony\Component\Process\Process;

trait ObservesConcurrentSql
{
    /** 要求接続と先行接続の待機関係・実行SQLを4秒以内に確認する。 */
    private function waitForDatabaseLock(Connection $connection, Process $process, string $sql, ?Process $blockingProcess = null): void
    {
        $deadline = microtime(true) + 4;
        do {
            $requestingId = $this->childConnectionId($process);
            $blockingId = $blockingProcess ? $this->childConnectionId($blockingProcess) : (int) $connection->selectOne('SELECT CONNECTION_ID() AS id')->id;
            if ($requestingId && $blockingId) {
                $wait = $connection->selectOne(<<<'SQL'
SELECT requesting.trx_mysql_thread_id AS requesting_id, blocking.trx_mysql_thread_id AS blocking_id,
       requesting.trx_query AS requesting_sql
FROM performance_schema.data_lock_waits AS waits
JOIN information_schema.innodb_trx AS requesting ON requesting.trx_id = waits.REQUESTING_ENGINE_TRANSACTION_ID
JOIN information_schema.innodb_trx AS blocking ON blocking.trx_id = waits.BLOCKING_ENGINE_TRANSACTION_ID
WHERE requesting.trx_mysql_thread_id = ? AND blocking.trx_mysql_thread_id = ?
SQL, [$requestingId, $blockingId]);
                if ($wait && str_contains(strtolower($wait->requesting_sql ?? ''), $sql)) {
                    $this->assertSame($requestingId, (int) $wait->requesting_id);
                    $this->assertSame($blockingId, (int) $wait->blocking_id);
                    $this->assertNotSame($requestingId, $blockingId);

                    return;
                }
            }
            // INNODB_TRXの参照キャッシュ更新間隔を超えてから実際の待機関係を再取得する。
            usleep(150000);
        } while (microtime(true) < $deadline && $process->isRunning());
        $this->fail('対象の要求接続から先行接続へのロック待機を観測できなかった: '.$process->getOutput().$process->getErrorOutput());
    }

    /** JSON応答を壊さずstderrへ通知された子プロセス自身のDB接続IDを読む。 */
    private function childConnectionId(Process $process): ?int
    {
        return preg_match('/bookshelf-db-connection:(\d+)/', $process->getErrorOutput(), $matches) ? (int) $matches[1] : null;
    }
}
