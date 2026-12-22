# Issue #38 検証記録（2026-12-21）

対象は実装単位21・AF-07／08。2026-12-21のユーザー依頼で補足仕様を文書へ反映した後、後続の実装依頼により補足済み計画の実装と提示済み方式の採用が承認された。親が設計更新・差分レビュー・画面UAT、implementerが実装・自動テストを担当する。

## 手動UAT

playwright-uatスキルを使用。PC1440×1000、モバイル390×844。専用UATコンテナ`bookshelf-issue38-uat`（127.0.0.1:18038）と専用MySQL `bookshelf-issue38-uat-mysql`のtestingを使用。元.envを含まない独立ソース・vendorコピーで通常Migrationを適用し、10表0件を確認してから実DatabaseSeederを一度実行した。既存開発DB・共有testing DBは使用していない。

業務日D=2026-12-21として指定6計画を投入し、最初にバッチ前の画面を確認した。その後Carbonで2026-12-21 20:00 Asia/Tokyoへ固定して実Command `reading-plans:daily`を直接実行した。終了0、過去期日in_progressの1行だけがexpiredへ変わり、本人宛てに3種各1件の通知を保存した。必須5項目と独自追加target_date、UTC保存日時、対象外8表の全保存値不変を照合した。[投入記録・バッチ後manifest](fixture-manifest.json)を参照する。

これは時刻固定のCommand実行とその結果の画面確認であり、実時間20:00の定期起動の実績ではない。HTTP側の時計は固定していないため、作成日時の相対表現は「2 hours from now」と表示された。業務期日や通知本文の不一致とは扱わない。

| 条件 | 判定 | 画面で観測した結果・証拠 |
|---|---|---|
| AC-21-01 | 満たす（PC／モバイル、時刻固定Commandの結果） | 本人の一覧に3日前・当日・3日後の3通知と各書名・期日・未読表示を確認。[PC](06_notifications_pc.png)・[モバイル](05_notifications_mobile.png)。PCナビの未読件数3を確認。処理順の内部確認・Schedule時刻の自動検証と、実定期起動の未確認を区別する |
| AC-21-02 | 一部確認・全体は未確認 | PCで当日期日「人を動かす」は進行中、過去期日「リーダブルコード」は進行中→期限切れ、過去期日の「坊っちゃん」は完了のまま。[バッチ前PC](01_before_batch_pc.png)・[バッチ後PC](08_after_batch_pc.png)。モバイルは[前](04_before_batch_mobile.png)・[後](09_after_batch_mobile.png)とも既存の右側列切れを維持。バッチ前の重複登録の手動確認は下記タイムアウトで未確認 |
| AC-21-03 | 未確認（画面操作エラー） | 生成通知の既読ボタン操作後も成功表示に変わらず、成功文言の待機が10秒でタイムアウト。[直後PC](07_read_result_pc.png)・[スナップショット](07_read_result_pc.yml)。未読表示と件数の更新を画面で確認済みとはしない。自動テストのHTTP結合結果とは分ける |

### 画面操作の制約

バッチ前の重複確認は、リーダブルコードを選択・期日2026-12-24を入力し登録ボタンを操作したが、期待する重複エラーが現れず10秒でタイムアウトした。スキルに従い当該観点を中断した。[入力済み画面](02_form_before_submit_pc.png)・[タイムアウト直後](03_duplicate_check_timeout_pc.png)・[スナップショット](03_duplicate_check_timeout_pc.yml)。フォームのcheckValidityはtrueで、入力は送信条件を満たしていた。

また、モバイルメニューやリンクのクリックでも画面変化がない操作があり、既読ボタンは通常クリック・キーボード操作後にも変化がなく、PCで成功表示待機がタイムアウトした。画面の読取り・URLへの直接移動・ログイン・フォーム入力はできた。既読確認時のブラウザJavaScriptエラーは0、[観測したリクエスト一覧](browser-requests.txt)に該当POSTはなかった。製品の既読・重複判定の障害とは断定せず、実操作の確認が必要な残件とする。HTTPやDOMから送信を強制して手動合格の代用にはしていない。

## UAT環境・保存値保持・後片付け

PHP8.5.12／Laravel10.50.4／MySQL8.4.13。初回は5利用者・10ジャンル・11冊・30レビュー・19お気に入り・43いいね・6計画、通知とトークン0件。レビュー・いいねの件数は今回の抽選結果で固定仕様ではない。

UAT後、10表の全保存値がバッチ直後のhashと全て一致した。したがって既読クリックによるread_at更新・重複計画の作成は保存されていない。manifestの利用者ID＋email・書籍ID＋ISBNを照合し、今回の通知ID・利用者・指定ジャンルだけを削除して10表0件を確認した。専用UAT／MySQLコンテナ・今回の匿名volume・隔離コピーは削除済み。既存3サービスは維持した。UAT同期後のアプリ4ファイルのSHA一致も確認した。

fixture・batch・cleanupのhelperは`/tmp/bookshelf-issue38-uat-{fixture,batch,cleanup}.php`、UATへ同期したアプリ4ファイルのSHAは`/tmp/bookshelf-issue38-uat-app-hashes.json`。専用環境削除後はhelperだけで再実行できない。

## 横断確認の残件

既存記録のAC-18-01・03、AC-20-02・03はモバイル表の表示制約等により未完了を維持する。今回の画面結果を過去ACの合格へ転用しない。AC-20-03のモバイル403も今回再確認していない。基本AC-12-04の表示制約、実Google Books取得成功・実キー有効性、開発DBへのMigration／Seeder適用と実運用トークン発行・受渡し、実時間での20:00定期起動、既存の大規模性能・依存再監査等は今回の確認済みにはしない。

応用ACのチェック状態は29件中23件確認済み・6件未完了（AC-18-01・03、AC-20-02・03、AC-21-02・03）。これは設計書の現行チェックの棚卸しであり、今回全29件を再操作した結果ではない。基本ACは43件確認済み・AC-12-04未達を維持する。

## 検証環境で修正した点

初期の追加機能テストでRefreshDatabaseを一時使用し、今回新設した空の専用testing DB内でmigrate:freshが間接実行されていた。既存サービス・共有testing DB・開発DBには接続していないが、通常Migration限定の手順からの逸脱として記録する。新規テストは通常migrate＋fixtureトランザクション取消へ変更し、最終全件検証は修正後に行う。既存テストで同trait等の実使用がないことも確認した。

最初の全571テストでは隔離コピーにlang/en/auth.phpを含めておらず、既存AuthenticationTestの3件が失敗した。追加30ケースは通過したが、この実行を全件成功とは扱わない。原本・実装コードは変えず、隔離コピーへ不足の翻訳ファイルを追加した。修正後の最終結果を別途記録する。

## 実装・最終自動検証

`app/Actions/RunReadingPlanDailyBatch.php`が開始時業務日を固定し、各計画の書籍→計画ロック・現在値再確認を行う。期限切れ更新の全候補が正常終了してから通知へ進み、通知の同一受信者・計画・期日・timingを既読未読によらず照合する。各フェーズ計画単位で確定し、初回障害では失敗分だけ取消して停止する。`app/Notifications/ReadingPlanReminder.php`は標準databaseチャネルへ確定文面と必須5項目＋独自target_dateを同期保存する。`app/Console/Commands/RunReadingPlanDailyBatch.php`とKernelへCommand・単一Scheduleを登録した。

最終全 **571テスト・18,666アサーション成功、終了0、179.070秒**。PHP8.5.12／Laravel10.50.4／MySQL8.4.13の専用testing、PCOVで測定。変更PHP7ファイルのPint後の同じ差分を検証した。翻訳欠落で3件失敗した前回実行とは区別する。

`phpunit.xml`のapp対象の行カバレッジは **792/805行＝98.39%**（目標80%以上）。メソッド160/169＝94.67%、クラス52/59＝88.14%。主PHPUnitプロセスの測定であり、競合子プロセスや既存の独立HTTP実行のcoverageは未統合。未到達13行は日次処理の削除済み候補分岐1行、既存SaveReadingPlan3行、Handler2行、API BookController1行、Web BookController2行、TrustHosts3行、BookIndexRequest1行。未到達を実行済みへ置き換えない。

追加30ケースは機能10・実競合20。ReadingPlanDailyBatchTestでT-21-01〜05・07・08（日付境界、全更新後通知、状態×対象日、送信時内容保持、再送抑止、実SQL後障害の取消と先行確定保持、非空10表比較、ログ実出力の機密非記録、実生成通知→既読・ナビ・初回日時保持、Schedule時刻）を確認。ReadingPlanDailyConcurrencyTestとReadingPlanDailyProcessでT-21-04・06（読了・期日変更・計画削除・書籍削除の両先行順、新期日が別の通知対象日になる正例、並行バッチの当日・期限経過通知）を独立MySQL接続・同期イベント・実ロック待機で確認した。固定sleepによる順序の仮定とは区別する。

証跡は`/tmp/bookshelf-issue38-final-tests.log`・`-coverage.txt`・`-coverage.xml`・`-junit.xml`。最終検証コピーと共有ツリーの変更PHP7ファイルのSHA一致は`-implementation-hashes.json`、親の照合は`-final-check.json`。UAT実施時からアプリ4ファイルは不変であり、テスト補強・Pintによるアプリ追加変更はなかった。実装・テストの静的差分レビューは受け取り可。Blade・ルート・Migration・依存定義・既存引き継ぎの保護対象67ファイルは開始時SHAと一致（`-protected-check.json`）。元.envは読み書き・間接読み込みしていない。

自動検証後も専用10表0件を確認（`/tmp/bookshelf-issue38-final-db-counts.json`）。今回の専用MySQLコンテナ・匿名volume・コンテナ内コピー・ホストコピーは削除済み（`/tmp/bookshelf-issue38-cleanup.json`）。既存3サービスは維持した。コミット・push・PR作成・Issueクローズは行っていない。

### 最終検証コマンド

実行ラッパーはlaravel.testコンテナ内の専用コピーと専用testing DBを指定し、元.envを含めない。下記の専用環境は削除済みのため、ラッパーのみでは再実行できない。

```sh
/tmp/bookshelf-issue38-test.sh vendor/bin/pint app/Actions/RunReadingPlanDailyBatch.php app/Notifications/ReadingPlanReminder.php app/Console/Commands/RunReadingPlanDailyBatch.php app/Console/Kernel.php tests/Feature/ReadingPlanDailyBatchTest.php tests/Feature/ReadingPlanDailyConcurrencyTest.php tests/Support/ReadingPlanDailyProcess.php
/tmp/bookshelf-issue38-test.sh vendor/bin/phpunit --coverage-clover=/tmp/bookshelf-issue38-coverage.xml --coverage-text=/tmp/bookshelf-issue38-coverage.txt --log-junit=/tmp/bookshelf-issue38-junit.xml > /tmp/bookshelf-issue38-final-tests.log 2>&1
```

Pintは終了0・7ファイルPASSをツール出力で確認（独立ログファイルなし）。coverage XML／Text・JUnitはコンテナ内出力をホスト同名/tmpへコピーした。親の最終差分チェックも成功。Issue #38の本文・控えを実装と結果へ同期し、openを維持した。未コミット・未push。

## テスト内容レビュー後の補強（2026-12-21）

ユーザー承認により、レビューで不足していたT-21-05・06を補強した。業務コード・Blade・Migrationは変更していない。

- 通知障害の既存ケースも期日3日経過の計画に変更し、通知前に全失効が確定する状態で保存値を比較する。
- 独立プロセスで2件目の通知INSERT後に障害を起こす1ケースを追加。親の別DB接続から全3計画の失効と先行1通知だけの確定を確認し、失敗分と後続分が未通知であることを照合する。時刻を進めたCommand再実行で残り2件だけを作り、失効日時・先行通知の全保存値を保持し、再々実行でも不変を確認する。
- 失効確定後・通知候補取得直後に同期停止する5ケースを追加。読了、通知対象外への期日変更、3日前通知対象への期日変更、計画削除、書籍削除を別接続で完了してからバッチを再開する。通知抑止／新期日での通知と、操作後の計画・書籍の全保存値保持を確認する。固定sleepで順序を仮定していない。

補強後の対象2クラスは **36テスト・1,097アサーション成功、終了0、10.227秒**。[実行結果](test-strengthening-result.txt)・[JUnit](test-strengthening-junit.xml)。変更PHP3ファイルの[Pint確認](test-strengthening-pint.txt)とgit diff --checkも成功。実行した7 PHPと共有ツリーの[SHA一致](test-strengthening-hashes.json)を確認した。

さらに隔離コピーだけで「通知障害時に失効確定を戻す」「読了済み判定を省く」「変更前の期日で通知判定する」の3変異をそれぞれ実行した。いずれも追加ケースのアサーション失敗（終了1）で検出し、復元後に上記36ケースを再確認した。[変異検出結果](test-strengthening-mutations.txt)。製品コードへの変異は残していない。

初回の補強実行は36件中1件が失敗した。通知リレーションの既定日時降順が、テストで追加した計画ID順より優先されたため、比較時にreorder()で順序を明示した。製品の順序仕様は変更していない。この失敗と、上記の意図した変異検出を最終成功と混同しない。

今回の検証はPHP8.5.12／MySQL8.4.13、元.envを含まない明示対象の隔離コピー、既存laravel.testコンテナ内PHP、専用MySQL `bookshelf-issue38-strengthen-mysql` のtestingで実行した。通常Migrationのみを使用し、既存開発DB・共有testing DBは使用していない。ラッパーは `/tmp/bookshelf-issue38-strengthen-test.sh`、対象確認コマンドは `vendor/bin/phpunit --filter ReadingPlanDaily --log-junit=/tmp/bookshelf-issue38-strengthen-junit.xml`。

今回、全件テスト・カバレッジ・画面UATは再実行していない。上記571件成功・98.39%は補強前の履歴として維持し、補強後の全件結果とは扱わない。手動ACの未確認事項も維持する。証拠ファイルは本ディレクトリに置き、PRへ含められる通常の追跡対象とした。コミット・pushは未実施。

補強検証後、専用10表0件を確認し、専用MySQLとその匿名volume、コンテナ内・ホストの隔離ソースコピーを削除した。既存3コンテナの稼働を維持した。[後片付け記録](test-strengthening-cleanup.json)を参照する。専用環境削除後はラッパー単体では再実行できない。

PR共有用に、補強前の[全571件の実行ログ](full-suite-result.txt)・[カバレッジText](full-suite-coverage.txt)・[全件JUnit](full-suite-junit.xml)も本ディレクトリへ保存した。補強後の36件の結果とは実行時点を区別する。

PR準備時、Pint・変異検出の共有Textは差分チェックに合わせて行末空白と末尾空行だけを除去した。判定・出力内容は維持する。

## 補強後の全件・coverage・UAT再実行（2026-12-21）

ユーザー依頼で再実行し、全577テスト・18,775アサーション成功、app行カバレッジ792/805＝98.39%を確認した。PC／モバイルの通知表示とPCの状態変化は再確認できたが、重複登録・既読はクリック後のPOST未観測・タイムアウト、モバイル表は既存右側切れが残り、AC-21-02・03は未完了を維持する。過去の「補強後全件・coverage・UAT未実行」は記録時点の履歴とし、現時点の結果は[今回の報告・証拠](retest/README.md)を参照する。製品・テストコードは変更していない。

## UAT再試行（2026-12-22）

新規Playwrightセッション・新規専用DBで再試行した。AC-21-01のPC／モバイル表示とPCの状態変化は再確認したが、重複登録・既読は正式文言待機のタイムアウト・該当POST未観測が再現し、AC-21-02・03は未完了を維持する。今回のコード変更・自動テスト再実行はない。[今回の報告・証拠](uat-retry-20261222/README.md)参照。
