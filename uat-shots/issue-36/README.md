# Issue #36 検証記録（2026-12-15）

対象は単位19・AF-08・SC-18・AC-19-01〜03・T-19-01〜06。文書補足後のユーザー「実装お願いします」により、補足済み計画と対象解決・既読更新方式を採用した。親が設計更新・レビュー・画面UATを、implementerが実装・自動テストを担当した。

## 実装とレビュー

NotificationControllerを追加し、認証済みGET /notificationsの仮503を一覧へ置き換え、POST /notifications/{id}/readを接続した。標準Notifiable・DatabaseNotificationを再利用し、受信者のmorph型とIDで本人宛て関連を限定する。UUID形式不正・他人宛て・別morph型・不存在・削除済みは404。送信user_id・read_at・dataは保存値に使わない。

一覧はcreated_at降順・同日時ID降順の全件取得。既読POSTはトランザクション内で対象通知をlockForUpdateで再取得し、NULLの場合だけ標準markAsReadで更新する。再既読でread_at・updated_at・dataを変えず、成功後は一覧と指定フラッシュを返す。通知生成・追加チャネル・スキーマ・依存・Blade・参照資料は変更していない。

親が本人関連・取得順・再送時の保存値保持・削除後の再作成防止と、新規テストの保存値比較・通常HTTP CSRF・実ロック待機をレビューした。NotificationInboxTestの事前MigrationとViteビルドへの依存を、testing接続確認→通常Migration→トランザクション→withoutViteへ修正し、単独実行できる構成にした。

## 自動検証

PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13。変更PHP6ファイルのPint後、最終全件は **527テスト・13,832アサーション成功、58.337秒、終了0**。実行は`sh /tmp/bookshelf-issue36-test.sh vendor/bin/phpunit`。対象初回14テスト・660アサーション成功、変更PHP6ファイルPint成功。途中の全件初回では隔離コピーのlang不足による既存ログイン文言3件の失敗があり、langを追加した。これを製品の不具合や最終成功結果には数えない。単独実行準備の修正前の全527テスト・13,822アサーション成功も履歴として区別する。

## Playwright MCPの画面UAT

PC 1440×1000、モバイル390×844。専用UATコンテナbookshelf-issue36-uat（127.0.0.1:18036）と、自動テストから独立したbookshelf-issue36-uat-mysqlのtesting DBを使用した。固定利用者pc／mobile／other／zeroを用意し、本人通知は各5件（未読4・既読1）、他人通知2件を配置した。

| 条件 | 判定 | 画面で観測した結果・証拠 |
|---|---|---|
| AC-19-01 | 満たす（PC／モバイル） | 本人の5件だけを作成日時の新しい順に表示し、内容・相対作成日時・未読／既読状態を確認。他人専用通知と別利用者の本文は表示されない。[PC](02_list_pc.png)・[モバイル](08_list_mobile.png)。同日時ID順は[追加PC](14_same_timestamp_order_pc.png)・[追加モバイル](15_same_timestamp_order_mobile.png)で画面確認済み。多件数境界は自動テストで別途確認 |
| AC-19-02 | 満たす（PC／モバイル） | 先頭を既読にすると強調とボタンが消え、成功文言を表示。ナビは4→3件。[PC前](02_list_pc.png)・[PC後](03_read_pc.png)・[モバイル前](09_badge_mobile.png)・[モバイル後](10_read_mobile.png)・[モバイル件数](11_read_badge_mobile.png) |
| AC-19-03 | 満たす（PC／モバイル） | 他人通知が存在する状態でもzero利用者には「通知はありません。」を表示し、ナビのバッジなし。[PC](06_empty_pc.png)・[モバイル](07_empty_mobile.png) |
| AC-18-04の#36待ち部分 | 満たす（PC／モバイル） | 計画明示削除後は対応本文が消え、5→4件。書籍削除後は対応本文が消え4→3件となり、保持用3件は残る。[計画削除PC](04_plan_deleted_pc.png)・[書籍削除PC](05_book_deleted_pc.png)・[計画削除モバイル](12_plan_deleted_mobile.png)・[書籍削除モバイル](13_book_deleted_mobile.png) |

ゲストの通知一覧はloginへ誘導：[証拠](01_guest_login_pc.png)。既読再操作・403/404・CSRF拒否・API削除・DBロックは自動テストと分ける。モバイルの計画削除は既存表へのPlaywrightの自動スクロールを伴うため、#35の右側列が切れる表示制約を解消したという意味ではない。通知画面の既読ボタンは通常表示で確認した。#35のAC-18-01・03の残る表示制約は維持する。

## 保存結果と後片付け

UAT後、本人の明示削除計画2／6、書籍3／6に属する本人・他人の計画3／4／7／8と対応通知の削除を確認した。保持用計画1／5と本人通知各3件のみが残り、先頭通知のread_at更新をDBでも照合した。IDは今回専用DBで採番された結果であり固定仕様ではない。

利用者IDとメール、書籍IDと専用著者の一致を確認し、今回の固定データのみ限定削除した。業務9表とpersonal_access_tokensの10表すべて0件を確認。UAT用コンテナと専用MySQL・今回の匿名ボリュームは後片付け済み。既存開発DB・共有testing DBにはアクセスしていない。

通知生成が正しい文面と送信時点の値を保存すること、日次処理との結合・競合、応用全体の横断カバレッジは#38の残件。開発DBへのMigration適用は未実施。コミット・push・Issueクローズは行っていない。

保護対象73ファイル（Blade・参照資料・既存CODEX_HANDOFF）のSHA-256は開始時と一致した。共有とUAT隔離のController／Webルートも一致。UATログ・固定ID・最終保存状態は`/tmp/bookshelf-issue36-uat-fixture.php`・`/tmp/bookshelf-issue36-uat-ids.json`・`/tmp/bookshelf-issue36-uat-final-state.json`、保護対象比較は`/tmp/bookshelf-issue36-protected.json`。

自動テストは既存laravel.test内`/tmp/bookshelf-issue36-app`の独立vendorコピーと、専用`bookshelf-issue36-mysql`のtestingを使用した。APP_ENV=testing・専用APP_CONFIG_CACHE・専用接続・空DB_URL／DATABASE_URLを子プロセスへ継承。最終ログは`/tmp/bookshelf-issue36-final.log`、Pintは`/tmp/bookshelf-issue36-pint-final.log`、共有／隔離の最終hashは`/tmp/bookshelf-issue36-final-hashes.json`、実行環境と10表0件は`/tmp/bookshelf-issue36-runtime-cleanup.log`。専用テストMySQL・今回匿名ボリューム・隔離コピーも削除し、既存3サービスを維持した。専用環境は削除済みでhelper単体では再実行できない。`git diff --check`も成功。

## 静的レビュー後の同日時順の追加UAT（2026-12-15）

レビューで指摘されたAC-19-01の手動画面確認の不足を、ユーザー依頼により追加確認した。アプリ・テスト・Bladeは変更していない。過去の検証結果を再実行済みにはせず、今回は通知一覧のGETだけを確認した。

専用MySQL `bookshelf-issue36-tie-mysql` のtesting DBと、`.env`を含まない独立vendorコピー・専用UATコンテナを用意し、通常Migrationで構築した。確認利用者2人と標準通知6件（本人5件・他人1件）だけを投入した。日時とUUIDを保存済みの通知本文に表示し、画面とDB保存値を対応付けた。表示のためのBlade変更やブラウザーによるDOM変更は行っていない。[固定データのID・日時・挿入順](16_same_timestamp_fixture.json)参照。

| 条件 | 判定 | 観測結果・証拠 |
|---|---|---|
| AC-19-01の同日時ID降順 | 満たす（PC／モバイル） | created_atが全てUTC `2026-12-01 12:00:00`の本人通知3件が、UUID末尾009→005→002の順に表示された。009は既読、005・002は未読で、既読状態による別並びにならない。PC1440×1000：[画像](14_same_timestamp_order_pc.png)・[スナップショット](14_same_timestamp_order_pc.yml)。モバイル390×844：[画像](15_same_timestamp_order_mobile.png)・[スナップショット](15_same_timestamp_order_mobile.yml) |
| AC-19-01の日時優先・本人限定 | 満たす（PC／モバイル） | ID末尾001（12月2日）が先頭、099（11月30日）が末尾。同日時3件を挟んで本人5件全てが表示され、12月1日の他人宛て088は表示されない。挿入順002→099→009→001→005→088とも異なり、日時降順→同日時ID降順と一致する |

画面の再表示後も通知6件の全保存値が投入直後と一致した。今回利用者のID・メールを照合して固定データのみ限定削除し、業務9表＋personal_access_tokensの10表が全0件であることを確認した。今回のUAT・MySQLコンテナと匿名ボリューム・隔離コピーは後片付け済み。既存3サービス・開発DB・共有testing DBは維持した。

今回の追加確認で、レビューの「AC-19-01の同日時ID降順が手動画面未確認」という指摘を解消した。全テスト・Pint・他ACの再実行は、アプリ・テストの変更がないため行っていない。記録は`/tmp/bookshelf-issue36-tie-{fixture.php,fixture-state.json,expected.json,cleanup.json,baseline.json}`に残した。

## テスト内容レビュー後の補強（2026-12-15・ユーザー承認）

ユーザー「補強お願いします」により、親が[test_case.mdの補強方針](../../docs/design/test_case.md#issue-36のテスト内容レビュー後の補強2026-12-15ユーザー承認)を先に記録し、implementerがNotificationInboxTestだけを追加・強化した。親が補強差分と隔離変異の失敗・復元の根拠をレビューした。業務仕様・アプリ・ルート・Blade・依存は変更していない。

| 補強対象 | テストで照合する結果 |
|---|---|
| 正常既読の対象外データ保持 | `test_first_read_and_retry_preserve_initial_timestamp_data_and_badge_counts`で業務9表＋トークン表の非空を明示的に確認し、対象通知のread_at・updated_at以外の全保存値を厳密比較する。再操作は10表すべて不変 |
| 更新後の保存障害 | 新規`test_failure_after_notification_update_rolls_back_without_success_flash`で、SQL更新後の値を同一接続から再取得した上でコミット前に例外を発生させ、HTTP 500・successなし・全保存値の復元を確認。イベントdispatcherはcloneして注入し、finallyで元オブジェクトへ復元 |
| 通知行ごとの表示 | `test_saved_reminder_content_and_fallback_survive_book_and_due_date_changes`で3タイミング×未読／既読の6行と、timing欠落／未知×未読／既読の4行を個別に照合。タイトル・本文・境界色・アイコン背景／色／形・未読表示・操作フォームを確認し、「通知一覧」の見出しや別行による誤合格を防ぐ |

### 隔離変異での検出確認

以下を隔離コピーだけに1種類ずつ注入した。全7件が起動・構文エラーではなく、補強したアサーションの失敗（終了1）で検出された。各復元後、対象3テスト・184アサーションが成功（終了0）した。共有アプリ・Bladeには変異を加えていない。

| 隔離した誤実装 | 検出した期待値との差 |
|---|---|
| 正常既読時に書籍を変更 | 非空のbooks全保存値の厳密比較が失敗 |
| 保存例外を握り潰して成功扱い | 期待500に対して302となり失敗 |
| 既読処理のトランザクションを撤去 | 通知のread_at・updated_atが残り、障害後の10表全保存値比較が失敗 |
| 欠落titleの既定文言を変更 | 対象行の「通知」との完全一致が失敗 |
| 欠落bodyに既定本文を追加 | 対象行の空文字との完全一致が失敗 |
| 3日前／当日の境界色を交換 | 対象行の境界色との対応が失敗 |
| 3日前／当日のアイコンを交換 | 対象行のアイコン形状との対応が失敗 |

変更前テストは`/tmp/bookshelf-issue36-strength-original-test.php`、補強前後の保護比較は`/tmp/bookshelf-issue36-strength-baseline.json`。変異diff・failure.log・restore.log・結果一覧は`/tmp/bookshelf-issue36-strength-mutations/`へ保存した。

アプリ追加変更がないため画面UATは再実施せず、初回のPC／モバイル確認・同日時順の追加証拠を維持する。通知生成・日次処理の結合と応用横断カバレッジは#38の残件。

補強後の最終結果は **528テスト・13,973アサーション成功、59.585秒、終了0**。今回変更したNotificationInboxTestのPint後、`sh /tmp/bookshelf-issue36-strength-test.sh vendor/bin/phpunit`を直列実行した。初回の527テスト・13,832アサーションと区別する。PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13の専用testingと、既存laravel.test内の保護対象.envを含まない独立vendorコピー（langを含む）を使用した。

最終ログは`/tmp/bookshelf-issue36-strength-final.log`、Pintは`/tmp/bookshelf-issue36-strength-pint-final.log`、共有／隔離の103ファイル比較は`/tmp/bookshelf-issue36-strength-final-container-all-hashes.txt`、runtimeと専用10表0件は`/tmp/bookshelf-issue36-strength-runtime-cleanup.log`。初回対象実行はMySQL起動待ち不足で接続拒否となったが、稼働確認後に成功した。接続エラーを製品の不具合や変異検出の根拠にはしていない。保護baselineのアプリ・ルート・設定・Migration・Blade・参照資料・既存引き継ぎは全て一致し、PHPの変更はNotificationInboxTestのみ。コミット・pushは未実施。

親も最終実行と共有ツリーの103ファイルhash一致、7変異のアサーション検出と各復元成功、保護対象不変を確認した。専用10表0件の記録後、今回のMySQL・匿名ボリューム・隔離コピーは後片付け済み。既存laravel.test／mysql／phpmyadminの3サービスは維持した。
