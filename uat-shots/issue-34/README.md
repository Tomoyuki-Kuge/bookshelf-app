# Issue #34 検証記録（2026-12-12）

単位17・AF-05・SC-14・AQ-08-01〜06・AC-17-01〜03・T-17-01〜06を対象に、本人のマイ読書レポートを実装・確認した。設計の方式補足後にユーザー「実装お願いします」で採用・着手承認を受領した。[方式と承認記録](../../docs/design/questions.md#issue-34の方式補足2026-12-12)を参照する。

## 実装と差分レビュー

ReportControllerで認証利用者を取得し、ReadingReportで基本サマリー・評価分布・書籍別・ジャンル別を分離してSQL集約する。所属ジャンルへの展開はジャンル集計だけとし、基本集計や書籍平均を水増ししない。送信user_idや期間条件を採用せず、本人全期間を表示時に再集計する。

SQLの合計・件数から、ReportRatingOrderと導入済みbrick/mathで正確な平均順・件数降順・ID昇順を比較してからTOP5を選ぶ。平均4以上の判定も正確な整数比較で行う。星だけHALF_UPで整数化し、分布Collection・連続キー・件数の整数型・平均のnullにより既存Bladeへ接続する。追加依存・Migrationはない。reports以外の仮503は維持した。

親が認証主体・集計分離・閾値と選抜順・表示用変換・例外の伝播・既存仮経路テストの差分をレビューした。新規PHPの日本語冒頭DocBlockと変更PHPだけのPintを確認した。完成済みBlade36ファイルと作業開始前から変更されていたCODEX_HANDOFF.mdは、開始時SHA-256との一致を確認した。

## 自動検証

変更PHP7ファイルのPint後、**492 tests / 12,754 assertions、1:35.115、終了0**。PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13、専用DB `testing` を使用した。今回11テストを追加し、既存回帰を含む最終件数である。

| 観点 | 主なテスト・結果 |
|---|---|
| T-17-01 | ReadingReportTest::test_authentication_and_authenticated_reviewer_are_required：ゲストのログイン遷移・JSON401、他人のレビュー・書籍登録者・クエリuser_idと期間の混入防止 |
| T-17-02・04 | test_summary_distribution_and_each_genre_count_all_own_reviews_once：複数投稿・DISTINCT冊数・本人平均・分布・各所属ジャンルへの計上、非空の業務8表の全保存値不変 |
| T-17-03 | test_mysql_rounded_average_never_selects_candidates_or_orders_them：実レビュー75,008件でSQL AVGがすべて4.0000となる平均差・4未満を用意し、5位／6位の正確選抜・閾値を検証 |
| T-17-03〜05 | test_top_five_boundaries_and_zero_display（0・1・5・6候補）、test_exact_mean_then_count_then_id_and_half_up_stars：両TOP5の平均／件数／ID順、4.5の星、表示型・キー・0件文言・詳細リンク |
| T-17-06 | test_next_request_recalculates_after_source_changes_and_physical_deletion：過去／未来の投稿を含む全期間、追加・評価更新・削除、書名／著者／ジャンル名／所属変更、Web書籍物理削除とCASCADEを次回表示へ反映 |
| 障害・内部 | test_read_only_aggregate_queries_and_safe_database_failure：レビュー全行展開を避けたSQL集約と保存値不変、障害を空レポートへ置換せず安全な500とすることを確認 |
| 比較器 | ReportRatingOrderTest::test_arbitrary_precision_mean_count_and_id_tiebreaks：通常整数の乗算や浮動小数点で失われる平均差・同率順を検証 |
| 既存回帰 | AdvancedCommonFoundationTestでreportsだけ正常表示へ更新し、残り仮経路の503とWeb認証・導線を維持。既存API／Webを含む全件成功 |

初回対象実行では、0件バーのテスト側CSS指定h-4が提供Bladeのh-5と異なり1件失敗した。テスト側を修正し、最終全件で成功した。アプリやBladeの修正で期待値へ合わせたものではない。

実行コマンドは `sh /tmp/bookshelf-issue34-test.sh vendor/bin/phpunit`。既存laravel.testコンテナ内の `/tmp/bookshelf-issue34-app` に保護対象.envを含まない隔離コピーと独立したvendorを用意し、APP_ENV=testing・専用APP_CONFIG_CACHE・専用DB接続・空DB_URL／DATABASE_URLを子プロセスにも継承した。ReflectionでReportController・ReadingReport・ReportRatingOrder・Laravel Applicationの参照先が隔離配下であることを確認した。変更PHP7ファイルの共有ツリー／隔離コピー／UATコピーのSHA-256一致を確認した。

## 画面UAT

playwright-uatスキルに従いPlaywright MCPで `http://127.0.0.1:18034/` を通常操作した。PC1440×1000・モバイル390×844。専用testing DBに固定データを用意し、通常ログインフォームで本人／レビュー0件利用者を切り替えた。APIや業務処理の差替えは行っていない。

本人以外の登録書籍7冊と本人登録の未レビュー書籍1冊、本人11レビュー・他人8レビュー、8ジャンルを準備した。本人の評価合計47、分布[1,0,0,4,6]、読了7冊。Aは5点2投稿、Bは5点1投稿、C／Dは4.5点2投稿でID順、E／Fは4点1投稿でEが5位。Gは[5,1]の平均3で除外。A／Bは各個別ジャンルと共通ジャンルへ所属し、共通ジャンルは5点3投稿となる。

| AC | 判定 | 画面で観測した根拠・証拠 |
|---|---|---|
| AC-17-01 | 満たす | 本人の総11件・読了7冊・平均4.3・分布1/0/0/4/6を表示。他人の8レビューと書籍登録者による集計混入なし。[PC](02_report_pc.png)・[モバイル](05_report_mobile.png) |
| AC-17-02 | 満たす | A→B→C→D→Eの5冊、F・G・Hを表示せず、平均同点時の件数順・ID順を確認。C／Dの4.5は星5、Eは星4。[PC](02_report_pc.png)・[モバイル](05_report_mobile.png) |
| AC-17-03 | 満たす | ジャンルは共通5.0／3件→A個別5.0／2件→B個別5.0／1件→C4.5／2件→D4.5／2件。0件利用者では総数・冊数・5区分すべて0、平均「-」、両TOP5の空文言。[PC](10_empty_report_pc.png)・[モバイル](09_empty_report_mobile.png)。書籍・ジャンルリンクをクリックして詳細へ遷移：[書籍PC](03_book_link_pc.png)・[書籍モバイル](06_book_link_mobile.png)・[ジャンルPC](04_genre_link_pc.png)・[ジャンルモバイル](07_genre_link_mobile.png) |

未認証のreportsはログインへ遷移し、通常ログイン後は元のreportsへ戻った。[PC](01_guest_login_pc.png)・[モバイル](08_guest_login_mobile.png)。本人のPC／モバイル表示・詳細リンク遷移の前後、および0件利用者のレポート再読込前後で、業務8表＋トークン表の全保存値一致を確認した。ログイン／ログアウト時のremember_token更新は集計読取りと分けて比較した。

## 後片付け・未確認事項

- 今回の利用者ID1666〜1668、書籍ID1503〜1510、ジャンルID884〜891を記録し、専用ホスト・testing接続・利用者IDとemail一致を確認後、今回のfixtureだけを限定削除した。業務8表＋personal_access_tokensが全0件へ戻った。採番は巻き戻していない。
- 専用UATコンテナ・専用MySQLと今回の匿名DBボリューム・ホスト／既存Laravelコンテナ内の隔離コピーを後片付けした。既存3サービス・開発DB・共有testing DBは維持した。
- ログ根拠は `/tmp/bookshelf-issue34-{full,pint,hashes,runtime}.log`、保護対象の開始時ハッシュは `/tmp/bookshelf-issue34-protected-hashes.json`。専用環境は後片付け済みでhelperだけでは再実行できない。
- 大規模データの性能測定・カバレッジ横断確認は未実施。今回の精度境界データを負荷試験の結果として扱わない。
- コミット・push・PR作成・Issueクローズは行っていない。

## テスト内容レビュー後の補強（2026-12-12）

ユーザー「補強お願い」の承認により、既存仕様を変えずReadingReportTestを補強した。初回492件の実装時検証と区別する。

- `test_zero_reviews_never_fall_back_to_another_user_after_switching_users`：他人に高評価レビューとジャンルがある状態で、他人→本人0件を2回切り替え、サマリー・分布・書籍TOP5・ジャンルTOP5の全領域を固定期待値で厳密比較する。読取り前後の業務保存値も比較する。
- `test_next_request_recalculates_after_source_changes_and_physical_deletion`：追加・評価変更・削除の各直後、書籍情報・ジャンル名・所属変更後に全4領域を比較する。部分的な再集計漏れを検出する。
- `test_web_book_deletion_preserves_unrelated_rows_and_promotes_sixth_candidates`：6冊の本人レビューと他人のレビュー・お気に入り・いいねを準備し、対象だけをWebから物理削除する。対象とCASCADE対象以外の全保存値保持、残る本人5冊の集計、書籍・ジャンル両TOP5の旧6位からの繰上げを照合する。
- `test_genreless_books_stay_in_book_statistics_before_and_after_detaching_all_genres`：DB上のジャンルなし高評価書籍が基本統計・分布・書籍TOP5へ含まれ、ジャンル集計だけ空になることを確認する。所属追加・全解除後も全領域を照合する。Web入力のジャンル必須条件は変更していない。

対象の正常対照は13 tests／338 assertions成功。変更PHP1ファイルのPint成功後、最終全件は **495 tests／12,846 assertions、1:34.060、終了0**。追加3件と既存テストの期待値補強を含み、途中の検証件数は最終件数へ加算していない。`git diff --check`も成功した。

保護対象.envを含まない隔離コピーだけに、以下の誤実装を1種類ずつ注入した。すべて起動エラー・型エラーではなく、対象のアサーション失敗（終了1）で検出した。毎回復元し、同じ対象テストの正常対照（終了0）を確認した。

| 注入した誤実装 | 検出した期待値との差 |
|---|---|
| 本人0件時に他人の集計へフォールバック | 本人0／0／nullに対し他人2件／1冊／4.5となるサマリー不一致 |
| 投稿件数をキーに分布を据え置く | 評価4→1への変更後も、評価1が0件・評価4が1件のままになる分布不一致 |
| 投稿件数をキーにジャンル集計を据え置く | 評価変更後の期待平均3.0に対し4.5のままになるジャンル平均不一致 |
| 削除後に前回TOP5内の残存候補だけを使う | 旧6位の1冊が欠け、5冊に補充されない書籍TOP5不一致 |
| ジャンルなし書籍をTOP5から除外 | 高評価の本人レビューがあるのに書籍TOP5が空になる不一致 |

親が追加テストの固定期待値・対象外保存値の比較と、変異注入方法・失敗差分をレビューした。アプリ・設定・ルート・DB定義・Blade・composer・既存引き継ぎファイルの計130ファイルは補強開始時SHA-256と一致する。今回はアプリの追加変更がないため画面UATは再実施せず、上記の初回AC確認を維持する。

実行環境はPHP 8.5／Laravel 10.50.4／MySQL 8.4の専用`bookshelf-issue34-strength-mysql`、DBは`testing`。隔離コピーは既存laravel.test内`/tmp/bookshelf-issue34-strength-app`で、独立vendorを用意した。APP_ENV=testing・専用APP_CONFIG_CACHE・専用DB接続・空DB_URL／DATABASE_URLを子プロセスへ継承し、Reflectionでテスト・アプリ・vendorが隔離コピー配下を参照することを確認した。共有／隔離の最終ReadingReportTestのSHA-256は一致した。

最終コマンドは `sh /tmp/bookshelf-issue34-strength-test.sh vendor/bin/phpunit`。ログは `/tmp/bookshelf-issue34-strength-{focused,pint,full,hashes,runtime,empty-db}.log`、変異一覧は `/tmp/bookshelf-issue34-strength-mutations.json`、注入方法は同接頭辞の`mutations.py`、各変異と復元正常対照は同接頭辞の個別ログへ保存した。

終了時は業務8表に加えpersonal_access_tokensも0件を確認した。今回の専用MySQL・匿名DBボリューム・隔離コピーとアーカイブを後片付けし、既存3サービスを維持した。環境は削除済みでhelperだけでは再実行できない。カバレッジ横断・性能測定・コミット・pushは今回も行っていない。
