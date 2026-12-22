# Bookshelf 作業引き継ぎ（2026-12-22）

## 完了事項

- [Issue #38](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/38)（単位21）の日次処理を実装。Asia/Tokyo毎日20:00の単一Scheduleで期限切れ更新→通知を実行し、現在値再確認・重複防止・期日を戻した場合の再送抑止・計画単位確定と初回障害時停止を適用した。承認済み補足と元QAの要件は設計で区別し、独自target_dateは通知JSONへ保存する。Blade・ルート・Migration・依存は変更していない。
- 実装`9ae8f87`、再検証記録`0dcb23f`、UAT再試行記録`e831f62`を[PR #47](https://github.com/Tomoyuki-Kuge/bookshelf-app/pull/47)でマージ済み、Issue #38はclosed。現在main。ローカルmain・origin/main・リモートmainは`5607ad8bbaf3167ca778f519669e0f6705a1e9ec`に一致し、`issue-38-reading-plan-daily-batch`はローカル・リモートとも削除確認済み。
- テスト内容レビュー後、通知障害時の失効確定保持と、失効確定後・通知前の読了／期日変更／削除を補強。PHP8.5.12／Laravel10.50.4／MySQL8.4.13の専用testingで最終全577テスト・18,775アサーション、変更PHP7ファイルのPint・差分チェックが成功。app行coverage792/805＝98.39%（主PHPUnitのみ、子プロセス等は未統合）。隔離誤実装3種の検出・復元後の成功も確認。[全件再検証](../uat-shots/issue-38/retest/README.md)参照。
- 手動UATは12月22日の新規Playwrightセッション・専用DBでも再試行し、時刻固定Command後の3種通知をPC／モバイルで確認した。AC-21-01は確認済み、02・03の未完了は下記へ保持する。[最新UAT](../uat-shots/issue-38/uat-retry-20261222/README.md)参照。自動検証・UATの証拠はPRに同梱済み。
- 検証専用10表0件を確認して専用コンテナ・匿名volume・隔離ソースを削除済み。既存3サービス・開発DB・共有testing DBは維持した。検証コピーと共有ツリーのapp/tests全106 PHP、UATのapp全66 PHPのSHA一致を確認。今回の引き継ぎ更新ではテスト・UAT・環境変更は再実行していない。

## 変更ファイル

- [日次処理Action](../app/Actions/RunReadingPlanDailyBatch.php)・[Command](../app/Console/Commands/RunReadingPlanDailyBatch.php)・[通知クラス](../app/Notifications/ReadingPlanReminder.php)・[Kernel](../app/Console/Kernel.php)：二段階処理・同期DB通知・定期登録。
- [機能テスト](../tests/Feature/ReadingPlanDailyBatchTest.php)・[競合テスト](../tests/Feature/ReadingPlanDailyConcurrencyTest.php)・[同期用プロセス](../tests/Support/ReadingPlanDailyProcess.php)：対象日・保存値・再送抑止・部分障害・段階間競合・生成通知から既読までの結合。
- [README](../README.md)・[設計書一式](design/README.md)・[Issue本文控え](issues/21-reading-plan-daily-batch.md)：補足仕様、方式採用、運用手順、AC-21／T-21と結果注記。
- [検証記録・証拠一覧](../uat-shots/issue-38/README.md)：全件・coverage・変異検出・UAT・後片付け。今回の未コミット更新は本引き継ぎのみ。

## 未解決問題

- AC-21-02はPCの当日進行中・期限切れ更新・完了不変を確認したが、重複登録はクリック後の正式文言待機がタイムアウトし、該当POSTも未観測。AC-21-03の既読操作も同様で、read_at・未読件数の画面更新は未確認。新規セッションでも再現し、製品と操作ツールの原因は未切り分け。自動HTTP結合の成功とは区別する。[最新証拠](../uat-shots/issue-38/uat-retry-20261222/README.md)参照。
- モバイル390px幅の計画表右側列切れが残り、AC-18-01・03、AC-20-02・03、AC-21-02の表示制約を維持する。AC-20-03のモバイル403も未確認。[#35](../uat-shots/issue-35/README.md)・[#37](../uat-shots/issue-37/README.md)の残件を継続し、Blade変更禁止を守る。基本ACは43件確認済み・AC-12-04未達、ランキング重なり等の制約も[基本報告](acceptance-report.md)のまま。
- 実時間20:00の定期起動・日次ログの連続稼働、計画全件取得・レポート全候補比較・評価順の大規模性能は未確認。専用検証環境は削除済みで、記録のhelperだけでは再実行できない。
- 開発DBへの応用Migration／Seeder適用、実運用トークン発行・受渡し、実Google Books取得成功・実キー有効性は未確認。過去の共有testing DBのfixture干渉は発生元未特定。[#33記録](../uat-shots/issue-33/README.md)参照。
- 開発DBの初期データ残存、過去に報告した依存6パッケージ48 advisories・フック問題全体の再監査、他の古いブランチ整理は未確認。[README手順確認報告](../uat-shots/readme-clone-check/README.md)の残件を継続する。
- 保留・開発側設計は[questions.md](design/questions.md#未確定事項の確認先一覧)を参照する。検証記録・Issue本文控えの未コミット・未push・open等は記録時点の履歴であり、現在のGit・Issue状態は上記完了事項を正とする。
- 未コミット変更は本ファイルのみ。今回の引き継ぎは未コミット・未push。既存の引き継ぎ内容を今回の状態へ更新した。`.playwright-mcp/`・`docs/reference/bookshelf-spec/`のignore、`docs/memo.md`のローカル除外を維持する。

## 次に行う作業

- 次の対象・実装着手指示は未受領。新しいIssue番号や残件対応を確定した予定として扱わない。[応用Issue計画](design/advanced-issue-plan.md)と現行Git・設計を確認し、対象指定を受けてから着手する。
- 残件対応の提案は、登録・既読のPOST未観測の切り分けと、通常画面操作でのAC-21-02・03の再確認。自動テストや直接HTTPを手動合格の代用にせず、モバイル表示の修正は承認後に扱う。
- 開発DB適用・実サービス取得・実定期起動等は、実施指示と対象環境の確認後に進める。検証時は[AGENTS.md](../AGENTS.md)に従い、保護対象.envを子プロセスにも読ませず、既存DBを初期化しない。
