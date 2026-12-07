# Issue #30 応用共通基盤の検証結果

確認日: 2026-12-06（JST） / ブランチ: `issue-30-common-foundation` / 開始コミット: `77c22a7`

承認済み範囲の標準通知表・日付キャスト・API日付形式・ナビ用仮経路を実装し、親による差分レビュー、自動テスト、Playwright MCPの画面確認を実施した。完成済みBlade・参照資料・依存パッケージは変更していない。

## 手動AC

PCは1440×1000、モバイルは390×844。専用一般利用者A・B、出版日2024-02-29の追加書籍を使用した。

| AC | 判定 | 画面で観測した根拠・証拠 |
|---|---|---|
| AC-13-01 | 満たす | ゲスト・認証済みのPC／モバイルで一覧と共通ナビを正常描画。モバイルはメニューを開いて確認。[ゲストPC](01_guest_pc.png)・[ゲストモバイル](02_guest_mobile.png)・[認証済みPC](06_member_pc_zero.png)・[認証済みモバイル](05_member_mobile_zero.png)。リンク先業務機能の完成は対象外 |
| AC-13-02 | 満たす | 本人既読1件・他人未読3件・本人と同じIDで別notifiable_typeの未読1件を用意しても、本人未読0件ではバッジなし。その後本人未読2件を追加するとPC・モバイルとも2のみ表示。[0件PC](06_member_pc_zero.png)・[0件モバイル](05_member_mobile_zero.png)・[2件PC](07_member_pc_two.png)・[2件モバイル](08_member_mobile_two.png)。DOMでも0件時のバッジ要素なし、追加後の両ナビの値2を照合 |
| AC-13-03 | 満たす | 詳細の出版日が2024-02-29、編集の出版日input.valueも2024-02-29で、日付型の描画エラーなし。[詳細](09_publication_detail.png)・[編集](10_publication_edit.png) |

補足: ゲストでマイレポートをクリックすると[ログインへ遷移](03_guest_auth_redirect.png)。正常ログイン後は元の経路へ戻り、承認済みの[標準503](04_temporary_503.png)を表示した。公開GET APIでも[published_dateがY-m-d文字列](11_api_date.png)であることを確認した。3仮経路すべての認証・503は自動テストでも検証済み。

`/reports`・`/reading-plans`・`/notifications`の503は後続Issue #34〜#36までの一時応答。レポート、計画CRUD、通知一覧・既読・通知生成のACは確認済みにしていない。Web任意化・DB NULL許容もIssue #32の範囲で、現行APIの必須入力を維持した。

## 自動テストとレビュー

- 整形後の全テスト: **373 passed / 9892 assertions、45.85秒、終了0**。失敗・警告なし。
- 新規`AdvancedCommonFoundationTest`の5件でT-13-01〜05を検証。標準通知の物理定義・本人未読関連・NULLモデル単体・公開API日付・既存画面・3仮経路を確認した。既存Web保存・API成功形式等も全体回帰に含む。
- 変更したPHP10ファイルのPint成功。`git diff --check`成功。
- 差分レビューで、通知Migrationが標準構造であること、既存Notifiableを維持すること、追加経路が3本に限定されること、APIが時刻付きJSONへ変わらないことを確認した。
- 初回検証ではテスト前ガードが外部DB設定とtestingの不一致を検出して停止。DB接続先・キャッシュパスを実行環境から明示した後に最終全テストを実行した。開発DBへテストを書き込んでいない。

実行コマンド（ログはホスト側の一時ファイル）:

```sh
docker compose --env-file .env.example -f compose.yaml exec -T -e APP_ENV=testing -e APP_CONFIG_CACHE=/tmp/bookshelf-testing-config.php -e DB_DATABASE=testing -e DB_URL= -e DATABASE_URL= laravel.test composer test > /tmp/bookshelf-issue30-all.log 2>&1

docker compose --env-file .env.example -f compose.yaml exec -T -e APP_ENV=testing -e APP_CONFIG_CACHE=/tmp/bookshelf-testing-config.php -e DB_DATABASE=testing -e DB_URL= -e DATABASE_URL= laravel.test vendor/bin/pint app/Models/Book.php app/Http/Resources/BookResource.php routes/web.php database/migrations/2026_12_06_000000_create_notifications_table.php tests/Feature/AdvancedCommonFoundationTest.php tests/Feature/BookManagementTest.php tests/Feature/CommonDataFoundationTest.php tests/Feature/PublicBookBrowsingTest.php tests/Feature/PublicBooksApiTest.php tests/Feature/SeederTest.php
```

コメント修正後は`tests/Feature/PublicBookBrowsingTest.php`だけを同じ環境指定で再整形し、その後に上記の最終全テストを実行した。

## 実行環境・後片付け

- PHP 8.5／Laravel 10.50.4／MySQL 8.4の既存コンテナを使用。`.env`は直接・間接とも読み書きせず、`APP_ENV=testing`で`.env.testing`を選択した。外部環境で`APP_CONFIG_CACHE`を専用一時パス、`DB_DATABASE=testing`、`DB_URL`／`DATABASE_URL`を空に指定した。
- UATは既存サービスと別の一時コンテナ、`http://127.0.0.1:18030/`、ソースの読み取り専用マウント、専用fileセッション・一時storageを使用。既存ポート80のサービスや開発DBには接続していない。
- 専用fixtureのみを追加・限定削除し、終了後にusers・books・genres・book_genre・reviews・favorites・review_likes・notificationsの**全保存値が開始時と一致**することを照合した。採番値の巻き戻しは行っていない。
- 一時コンテナを停止・自動削除し、専用セッション・storageも除去済み。既存のLaravel・MySQL・phpMyAdminサービスは稼働を維持。
- 開発DBへのMigration適用、カバレッジ測定、コミット・push・PR作成は未実施。
- 初回のブラウザ接続では一覧URLを`/books`と誤指定して405を観測し、ルート定義どおり`/`へ訂正して全ACを確認した。

## 2026-12-08 テスト内容レビュー後の補強

ユーザー承認に基づきテスト3ファイルと検証観点を補強した。アプリコード・通知Migration・Blade・既存の手動AC結果は変更していない。画面UATは再実施しておらず、12月6日の記録と区別する。

| 指摘 | 補強した検証 |
|---|---|
| 適用済みDBではMigrationソースの誤りを検出できない | 毎回新規の`testing_issue30_<乱数>` DBを作り、旧Migrationと非空の業務7表を準備。通知Migrationの履歴が0件から1件になる実適用を行い、通知DDL・既存7表のDDLと全保存値を照合。通知投入後の再実行でも業務7表・通知・Migration履歴を比較。作成成功した専用DBだけを名前ガード付きfinallyで削除 |
| ナビ描画後の通知状態を未比較 | 未読0件・2件の両方で、本人未読件数とnotifications全行の全保存値を描画前後に比較。他人宛て・既読・別notifiable_typeの通知も保持対象 |
| ゲスト拒否後の比較元を上書き | 書籍・レビューの各保護経路へ有効入力・空入力を送り、ログイン誘導と業務7表の全保存値不変をリクエスト直後に照合 |

補強対象8件は成功。さらに保護対象`.env`を含めない隔離ソースへ次の誤実装を1つずつ注入し、いずれもテストのアサーション失敗で検出できた。単なる起動失敗とは区別する。

| 注入した誤実装 | 検出結果 |
|---|---|
| 通知の多態関連索引を欠落させる | 一時DBへの初回適用後のDDL照合で失敗 |
| 通知Migrationが既存書籍を変更する | 初回適用前後の既存保存値比較で失敗 |
| ナビ描画後にread_atを書き換える | 通知全保存値の描画前後比較で失敗 |
| ゲストの書籍操作を拒否する前に保存値を変更する | 拒否直後の業務表比較で失敗 |
| ゲストのレビュー操作を拒否する前に保存値を変更する | 拒否直後の業務表比較で失敗 |

隔離ソースの正常系4件は成功し、隔離ソースも後片付け済み。

最終結果：変更3 PHP限定のPint成功。整形後、専用のMySQL 8.4で全テスト**374 passed / 10006 assertions、91.10秒、終了0**。`git diff --check`成功。新規Migrationテスト1件を加え、既存2件と通知テストを補強した。

共有testing DBでの最初の全体実行は322成功・52失敗だった。保存値比較の途中で別fixtureの行が追加・削除される現象を観測したが、発生元は特定していない。共有DBの行を削除・復元せず、アプリ・テストのソースを変更しないまま専用MySQLへ隔離して上記の全件成功を確認した。共有DBは読み取り確認時に業務7表・notificationsが全0行、一時DBも0件だった。

専用MySQLは`mysql:8.4`、既存Docker network内だけで接続し、ホストへのポート公開なし・データはtmpfsとした。DB名は`testing`、`DB_HOST`・`DB_PORT`・`DB_DATABASE`・`DB_USERNAME`・`DB_PASSWORD`を外部環境から専用値へ上書きし、子プロセスも継承した。`APP_ENV=testing`・専用`APP_CONFIG_CACHE`・空の`DB_URL`／`DATABASE_URL`も維持した。全テスト後に業務7表・notifications全0行と`testing_issue30_`一時DB残存0を確認し、専用コンテナを停止・自動削除済み。

証跡ログはホスト側の一時ファイルとして保持：

- 最終全テスト：`/tmp/bookshelf-issue30-strength-isolated-all.log`
- 共有DBでの失敗記録：`/tmp/bookshelf-issue30-strength-all.log`
- 後片付け確認：`/tmp/bookshelf-issue30-strength-cleanup.log`
- 誤実装検出：`/tmp/bookshelf-issue30-mutation-{missing-index,migration-write,render-read-at,guest-book-write,guest-review-write}.log`（各1件がアサーション失敗、終了1）
- 隔離正常対照：`/tmp/bookshelf-issue30-mutation-baseline.log`（4件・281アサーション成功）

隔離ソース・検証用スクリプトも削除済み。アプリコード・通知Migration・引き継ぎファイルのハッシュは今回の補強前と一致。コミット・pushは未実施。
