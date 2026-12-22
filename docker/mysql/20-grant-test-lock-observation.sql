-- 公開テスト設定のsail利用者に、競合テストのロック待機観測権限を付与する。
-- 公式イメージによる利用者作成・Sailのtesting DB準備後に実行する。
GRANT SELECT ON performance_schema.data_lock_waits TO 'sail'@'%';
-- JOIN先information_schema.innodb_trxの参照にはPROCESSが必要。
GRANT PROCESS ON *.* TO 'sail'@'%';
