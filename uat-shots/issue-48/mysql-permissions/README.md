# MySQL競合観測権限の修正・再検証（2026-12-22）

## 原因と適用

- 対象は既存ComposeのMySQL 8.4.13。root@localhostで管理接続し、対象アカウントがsail@%のみであることを確認した。
- 変更前のsailはbookshelf_app・testing%への権限を持つが、performance_schema.data_lock_waitsへのSELECTがなく、前回全テストで69件が失敗した。
- まず対象表だけのSELECTを付与。data_lock_waitsの参照は成功したが、テストでJOINするinformation_schema.innodb_trxはエラー1227（PROCESS不足）となることを確認した。
- PROCESS ON *.*を追加し、sail自身で両表のSELECTが成功することを確認した。performance_schema全体へのSELECTやGRANT OPTIONは追加していない。

```sql
GRANT SELECT ON performance_schema.data_lock_waits TO 'sail'@'%';
GRANT PROCESS ON *.* TO 'sail'@'%';
```

## 恒久対策と検証範囲

- docker/mysql/20-grant-test-lock-observation.sqlへ上記SQLを配置し、Composeのmysqlへ読み取り専用マウントを追加した。既存Sailのtesting DB準備ファイルは変更していない。
- 新規データディレクトリでは公式イメージの初期化で実行される。既存ボリュームでは初期化ファイルが再実行されないため、同SQLを標準入力でroot接続へ適用した。再適用も成功した。
- GRANTはMySQLのシステムDBへ保存され、同じsail-mysqlボリュームを再利用する再作成で保持される。今回、稼働中コンテナの再作成・新規ボリュームの初期起動は実施していない。
- Composeのconfig --quietとgit diff --checkが成功した。実行方法・公式資料は[README](../../../README.md#競合テスト用のmysql権限)を参照する。

## 全テスト再実行

保護対象.envを読まず、Composeは.env.example、Laravel本体と子プロセスはtestingを使った。DB初期化・Seederによる開発データの再投入は行っていない。

```sh
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e APP_ENV=testing \
    -e APP_CONFIG_CACHE=/tmp/bookshelf-handover-test-config.php \
    -e DB_DATABASE=testing laravel.test php artisan test
```

| 区分 | 結果・切り分け |
|---|---|
| 全テスト | 577成功・0失敗、18,804アサーション、170.90秒、終了コード0 |
| 前回の権限エラー69件 | 今回は失敗なし。SELECTとPROCESS不足が原因であり、製品ロジックやテスト期待値の変更は行っていない |
| その他のテスト失敗 | なし。今回の全件実行でロジック・要件に起因する失敗は観測されなかった |
| 手動画面のAC | 未実施。この結果で過去のUAT未完了を合格にしない |
| Pint | 今回は未実行。前回の2ファイルの書式違反は本作業の対象外として残る |

[全件出力](tests-after-grant.txt)はANSI制御列と行末の余分な空白だけを除去し、結果の値を維持した。開発DBの主要件数はusers 5・genres 10・books 11・reviews 35・reading_plans 6で、初期投入時と同数であることを確認した。件数確認を全保存値の一致確認とは扱わない。
