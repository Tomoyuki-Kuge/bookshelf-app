<!-- 受け入れ時の照合結果と現行実装への参照を記録する。 -->
実施日: 2026-12-22（日本時間）

# Bookshelf 全体受け入れの照合報告

## 判定と確認範囲

本日の機能一覧・CRUD表・対象外機能の3本の静的照合と、見つかった記載の修正を完了した。権限修正後の全自動テストは577件成功・0件失敗（18,804アサーション）、その後のPint修正と全体チェックは150ファイル成功・書式違反0件だった。

**全体受け入れは未完了。** 本作業では通常ブラウザ操作による手動UATを実施していない。全テスト成功はPint修正前の実行結果であり、Pint修正後に全テストを再実行した結果ではない。Pint後は差分・PHP構文・Kernel／例外Handlerの解決先を確認した。カバレッジは今回測定していない。

[受け入れ条件](design/acceptance.md)の現在のチェック数は基本44件中43件、応用29件中23件（計73件中66件）。これは過去の確認記録の集計であり、本日の手動合格数ではない。[Issue #48](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/48)の全体受入チェックは別に未実施から開始している。旧報告は末尾の履歴へ保持する。

## 今日の3本の突き合わせ

ルート、Controller、Action、FormRequest、Model、Policy、Migration、Seeder、認証設定、Bladeの表示・参照箇所を確認した。Laravelの登録ルートも.env.exampleを指定した起動で取得し、Bladeの存在だけで接続済みと判定していない。

| 突き合わせ | 確認対象 | 実際に確認した結果・判定 |
|---|---|---|
| [機能一覧](design/features.md#機能一覧)と実物 | 基本F-01〜28と応用AF-01〜08。既存・応用の優先関係、経路・処理・表示との対応 | 基本の旧契約を応用仕様が上書きする注記を確認。補助経路が一覧に載っていなかったため、業務機能と分けて追記した。機能すべての手動動作合格を意味しない |
| [CRUD表](design/data.md#crud表)と実物 | 基本28行・8対象列、応用差分。「—」のセルも含む参照・ロック・応答取得・作成・連鎖削除 | 日次通知の重複確認、利用者参照、計画投入、Web／APIの書籍経由削除の記載漏れを確認して補正。応用表はusers列とF-08・F-27の追加分を加え、10行・6対象列になった |
| [今回作らないもの](design/features.md#今回作らないもの)と実物 | 修正前の対象外表3行。CSV、追加認証・管理者、過去の文書更新の作業範囲 | CSV・追加認証・管理者の業務経路は見つからず、対象外の記載と一致。「実装コード・Migration・Blade・DBの変更」は過去の文書更新作業の範囲だったため、現行の機能対象外から分離した |

「ない／—」とされる箇所は、ISBN補完での業務DB保存、レポートでの計画・通知参照、お気に入り一覧でのジャンル・レビュー参照、通知一覧での現在の書籍・計画参照も確認し、実装との食い違いは見つからなかった。ジャンル等の追加API、トークン発行API、ユーザー削除・プロフィール変更の業務経路も登録されていない。パスワード再設定用の標準補助表の存在を、再設定フローの公開とは扱わない。

## 見つかったズレと合わせ先

静的照合のズレは、実物で確認した処理を設計書へ反映した。新しい業務仕様は追加せず、完成済みBlade・業務ロジック・DBの物理定義は変更していない。

| 対象 | 照合時の記載 → 修正後 | 根拠・どちらに合わせたか |
|---|---|---|
| AF-07／notifications | C → RC | [日次Action](../app/Actions/RunReadingPlanDailyBatch.php)が既読を含む既存通知を検索して重複送信を防ぐ実物に、CRUD表を合わせた |
| AF-07／users | 応用CRUD表に列なし → R | 日次Actionの計画所有者取得・通知先参照に合わせてusers列を追加した |
| AF-06／users | 応用CRUD表に列なし → R | [保存Action](../app/Actions/SaveReadingPlan.php)の利用者行取得・ロックを反映。共通認証と別の業務処理として計上した |
| AF-04／users・標準トークン表 | 応用表のusers列なし、表外の参照が不明確 → usersのRと補助表参照の注記 | [API Controller](../app/Http/Controllers/Api/V1/BookController.php)の保存直前の主体・トークン再確認、応答用投稿者取得に合わせた |
| F-27／reading_plans | 応用Seederの追加CRUD行なし → C、計画者・書籍のR | [DatabaseSeeder](../database/seeders/DatabaseSeeder.php)がReadingPlanSeederを実行して6計画を作成する実物を追加行へ反映。基本表の履歴は保持した |
| F-08 Web書籍削除 | 応用の計画・通知削除が表で不明確 → reading_plansのR・D連、notificationsのD | [書籍削除Action](../app/Actions/DeleteBookReadingPlans.php)が計画を取得・ロックし、関連通知を削除する処理に合わせた |
| AF-04 API書籍削除／reading_plans | D連のみ → R・D連 | APIも同じ書籍削除Actionを呼ぶため、実際の取得・ロックをRへ反映した |
| 「今回作らないもの」の作業範囲 | 実装コード・Migration・Blade・DBの変更が対象外 → 2026-12-08の文書更新履歴へ分離 | 以後の承認済み実装が存在する実態に合わせ、機能対象外と過去の作業範囲を区別した。Blade保護等のAGENTS.mdの制約は維持した |
| 補助経路 | 機能一覧・経路一覧に記載なし → /upと既定の_ignition配下3経路を追記 | [RouteServiceProvider](../app/Providers/RouteServiceProvider.php)と登録ルート、パッケージの定義に合わせた。Ignitionは環境・設定による実行可否も明記し、処理そのものは実行していない |
| ISBN補完経路 | 名前指定なし → books.isbn（JavaScriptは固定パス使用） | [Webルート](../routes/web.php)の名前付き定義に設計書を合わせた |

基本表のAPI認証不要・Web ISBN／出版日必須・固定32レビューは、応用を優先する明示的な履歴として残るため、今回の実装不一致には数えていない。

## テスト・整形・環境の確認結果

| 実施順・確認 | 実際の値・結果 | 判定 |
|---|---|---|
| 初回の全自動テスト | 508成功・69失敗、18,047アサーション、155.90秒、終了コード2 | 失敗。競合待機観測でMySQLエラー1142（data_lock_waitsへのSELECT不足） |
| SELECT付与直後の確認 | data_lock_waits参照は成功、innodb_trx参照はMySQLエラー1227（PROCESS不足） | 追加の権限不足を確認 |
| PROCESS付与後の確認 | sail@%で両表のSELECTが成功。初期化SQLの再適用も終了0 | 成功。対象表のSELECTとPROCESSを追加し、performance_schema全体のSELECTは付けていない |
| 権限修正後の全自動テスト | **577成功・0失敗、18,804アサーション、170.90秒、終了コード0** | 成功。製品ロジック・テスト期待値の修正なしで前回69失敗が解消 |
| 初回Pint --test | 150ファイル、2ファイルで書式違反、終了コード1 | 失敗。RedirectIfAuthenticated.phpとbootstrap/app.php |
| 対象2ファイルのPint | 2 files, 2 style issues fixed、終了コード0 | 整形成功 |
| 整形後の全体Pint --test | **150ファイルPASS、書式違反0件、終了コード0** | 成功 |
| 整形後の差分・構文・クラス解決先 | PHPDocの型名短縮とuseによるクラス名整理のみ。両ファイルphp -l成功。Http／Console Kernelと例外Handlerは従来のクラスへ解決 | ロジック変更なしと確認 |
| Compose config --quiet | 出力なし、終了コード0 | 構文確認成功。実コンテナ再作成の確認とは区別 |
| git diff --check | 出力なし、終了コード0 | 成功 |
| Pint後の全テスト／今回のcoverage／手動画面AC | 未実施／未測定／未実施 | 本日の合格値は記載しない |

テストはComposeへ.env.example、Laravelと子プロセスへtestingを指定し、MySQLのtesting DBを対象にした。保護対象.envを直接・間接に読まず実行した。

証拠: [権限切り分けと実行方法](../uat-shots/issue-48/mysql-permissions/README.md)、[権限修正後の全テスト出力](../uat-shots/issue-48/mysql-permissions/tests-after-grant.txt)、[整形後の全体Pint出力](../uat-shots/issue-48/pint-after-fix.txt)。権限切り分け記録内のPint未実行の記載は、その作業時点の履歴であり、後続の本報告の整形結果を優先する。

## 引き渡しの状態

### Git・成果物

| 項目 | 報告作成時に確認した状態 |
|---|---|
| 作業ブランチ | chore/handover。既存の同名ブランチ削除をユーザーが承認し、最新化したmainから再作成済み |
| HEAD | 5607ad8bbaf3167ca778f519669e0f6705a1e9ec（PR #47のマージコミット） |
| origin/mainとの比較 | HEAD...origin/mainは0／0。本日の準備時にgit pull --ff-onlyでAlready up to date.を確認。報告作成時の追加fetchはしていない |
| 管理Issue | [#48 全体受入テスト](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/48)はopen。報告作成時に取得して確認した |
| 今回の共有対象 | 設計書・READMEの照合補正、compose.yaml、初期化SQL、PHP2ファイルの整形、Issue本文控え、検証記録、本報告。いずれも未コミット |
| 既存変更 | docs/CODEX_HANDOFF.mdの既存変更を保持。同ファイルの「現在main」「未コミットは本ファイルのみ」等は本作業開始前の記録であり、本報告の現行状態とは区別する |
| 公開状態 | Issue #48は作成済み。本作業のコード・文書・設定変更のコミット・push・PR作成・マージは未実施 |

### 起動・DB・権限

| 項目 | 報告作成時の実測結果・状態 |
|---|---|
| laravel.test | bookshelf-app-laravel.test-1：Up、ホスト80番・5173番へ公開 |
| mysql | bookshelf-app-mysql-1：Up・healthy、127.0.0.1:3307へ公開 |
| phpmyadmin | bookshelf-app-phpmyadmin-1：Up、127.0.0.1:8080へ公開 |
| 実行環境 | PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13 |
| テスト環境・接続先 | 環境ファイル.env.testing、DB testingであることを報告作成時にも確認 |
| 開発DB | 本日ユーザー指定のmigrate:fresh --seedが終了0。応用Migrationを含む8 Migrationを適用し、各Seederを実行。初期データを残した状態 |
| DB権限 | sail@%にdata_lock_waitsのSELECTとPROCESSを付与済み。従来のbookshelf_app・testing%の権限も維持 |
| 新規ボリューム向け対策 | [初期化SQL](../docker/mysql/20-grant-test-lock-observation.sql)と読み取り専用マウントを追加。既存ボリュームへは同SQLを手動適用済み |
| 再作成の確認範囲 | 同じボリュームでは権限保持、新規ボリュームでは初期化SQL実行となる構成。今回、稼働中コンテナ再作成・新規ボリューム初期起動は実施していない |
| 手動画面・HTTP疎通 | 本作業で通常ブラウザによる再確認は実施していない。自動テスト内のHTTP検証と区別する |

報告作成時にbookshelf_appの件数を再取得した。初期データの件数は以下であり、全保存値の同一性を検証した結果ではない。ランダム投入のレビュー・いいね件数を恒久的な期待値にしない。

| テーブル | 実測件数 |
|---|---:|
| users | 5 |
| genres | 10 |
| books | 11 |
| book_genre | 16 |
| reviews | 35 |
| favorites | 19 |
| review_likes | 51 |
| reading_plans | 6 |
| notifications | 0 |
| personal_access_tokens | 0 |

### 残件・判定の限界

- **手動全体受け入れは未完了。** 基本AC-12-04はランキング重なり・ジャンル操作列はみ出しによる過去の未達を維持する。応用AC-18-01・03、AC-20-02・03、AC-21-02・03の計6件も未チェックのまま。今回チェック状態を変更していない。
- モバイル390pxの計画表右側列切れ、AC-20-03のモバイル403未確認、AC-21-02の重複登録・AC-21-03の既読クリック後のPOST未観測・タイムアウトは、既存の未解決事項として維持する。[Issue #38の再試行記録](../uat-shots/issue-38/uat-retry-20261222/README.md)を参照する。
- 実時間20:00の定期起動と連続日次ログ、実Google Books取得成功・実キー有効性、実運用トークンの発行・受渡し、大規模性能は未確認。今回の時刻固定・外部応答の疑似化を含む自動テスト成功から実運用確認済みとは判定しない。
- カバレッジは今回未測定。過去の98.39%（792/805行、主PHPUnitのみ・子プロセス等未統合）を今回の全577件実行の測定値として転記しない。
- 保留仕様は[questions.md](design/questions.md#未確定事項の確認先一覧)に従う。過去の依存アドバイザリー・フック問題等も今回再監査していない。

## 過去の報告

以下は2026-11-28時点の報告全文。件数・ブランチ・対象外範囲・未確認事項は当時の履歴であり、現在の状態は上の2026-12-22報告に従う。

<details>
<summary>2026-11-28の報告全文を表示</summary>

実施日: 2026-11-28（日本時間）

# Bookshelf 全体受け入れの照合報告

## 判定と確認範囲

今回の3本の静的照合と、見つかったCRUD表の7セルの修正確認は完了した。全体受け入れは未完了とする。[受け入れ条件](design/acceptance.md)は43件チェック済み・1件未チェックで、既存の画面確認ではAC-12-04が「満たさない（表示制約）」である。今回、全ACの画面操作は再実施していない。

本報告はCRUD表の修正・報告書作成時点の記録であり、後続のREADME改稿・Compose設定変更・コミット・pushの結果を含まない。以下のブランチ・起動状態も報告作成時点を示す。

今回の結果、準備時の実行結果、既存報告に記録された過去の検証結果を以下で分ける。既存のテスト成功・画面証拠を今回の再実施結果へ置き換えず、未確認・未達・仕様保留を合格として扱わない。

## 3本の突き合わせ

現在の作業ツリーのルート、Controller、FormRequest、Resource、Model、Policy、Migration、Seeder、認証設定、Bladeの参照箇所、テスト構成を静的に確認した。Bladeの存在だけを実装済みの根拠にはしていない。

| 突き合わせ | 確認範囲 | 確認した結果・判定 |
|---|---|---|
| [機能一覧](design/features.md#機能一覧)と実物 | F-01〜F-28の28項目。経路・認証・本人制限・入力・保存・表示・API・初期データ・テスト構成 | 対応処理の欠落は見つからなかった。静的照合であり、28機能すべての動作合格を今回確認した意味ではない |
| [CRUD表](design/data.md#crud表)と実物 | 全28行・8対象列。「—」のセル、存在確認・集計・応答用取得、連鎖削除、表の除外注記も対象 | 明確な記載漏れ5セルと、現行リレーションのSQL上の参照を省略していた2セルを確認。計7セルと注記を修正し、修正後の表を再確認した |
| [今回作らないもの](design/features.md#今回作らないもの)と実物 | 対象外表の5行すべて。Web検索等、ISBN外部連携・CSV、読書管理・通知、追加API認証等、追加認証フロー・管理者 | 有効な対象外機能の追加は見つからなかった。API検索・ジャンル詳細・全体ランキングは基本機能として区別。標準補助テーブル、Notifiable、コメントアウトされた設定は対象外機能の有効化と数えない |

## 見つかったズレと合わせ先

すべて実装に合わせて[データ設計のCRUD表](design/data.md#crud表)を修正した。下表は修正前から修正後への変更であり、アプリの処理・DB定義・完成済みBladeの変更はない。

| 対象 | 修正前 → 修正後 | 実物の根拠と合わせ方 |
|---|---|---|
| F-10 ジャンル一覧／books | — → R | [withCount('books')](../app/Http/Controllers/GenreController.php)による書籍数集計を反映。SQL方式の違いとして報告した箇所であり、JOIN方式を固定する要件にはしない |
| F-14 ジャンル削除／books | — → R | [books()->exists()](../app/Http/Controllers/GenreController.php)による紐付き有無の確認を反映。同じく現行実装の参照を表し、JOIN方式は固定しない |
| F-17 レビュー削除／books | — → R | [ReviewController::destroy()](../app/Http/Controllers/ReviewController.php)の親書籍の存在確認・共有ロックを反映 |
| F-18 レビューいいね／books | — → R | [ReviewLikeController](../app/Http/Controllers/ReviewLikeController.php)の親書籍の存在確認・共有ロックを反映 |
| F-24 API書籍登録／reviews | — → R | [API BookController::loadDetail()](../app/Http/Controllers/Api/V1/BookController.php)の応答用レビュー取得・件数・平均集計を反映。空のレビューも参照対象とする |
| F-25 API書籍更新／reviews | — → R | 同じloadDetail()による既存レビュー・投稿者・集計値の取得を反映。別機能へのリダイレクト先の取得ではない |
| F-27 初期データ／reviews | C → RC | [SeedReferences::reviewsForSamples()](../database/seeders/SeedReferences.php)の、いいね対象を特定するサンプルレビュー照合をRとして反映 |

Rに応答作成用の取得を含めること、各参照の目的、SQL本数・JOIN方式を定めないことを注記した。機能一覧と対象外表には修正対象となる食い違いがなく、記載を維持した。

## テスト・整形・差分確認

### 今回の文書修正

| 確認 | 実際の結果 | 判定 |
|---|---|---|
| CRUD表の構造・変更範囲 | HEADとの比較で28行・8対象列を維持し、上記7セルだけの変更を確認 | 成功 |
| git diff --check | 出力なし、終了コード0 | 成功 |
| アプリの自動テスト | 未実行。今回の修正はMarkdownのみ | 未実行 |
| Pint | 未実行。今回変更したPHPファイルは0件 | 対象なし |
| 全ACのブラウザ再確認 | 未実施。今回は静的照合と文書修正 | 未確認 |

### 既存報告で確認した検証実績

以下は今回の再実行値ではない。368件の実行ではカバレッジを再測定していないため、97.9%をその実行の測定値として併記しない。

| 検証回・出典 | 実際に記録された結果 | 判定・適用範囲 |
|---|---|---|
| 2026-11-28 [QA 行26・27反映](../uat-shots/qa-error-messages/README.md) | 全368テスト・9,782アサーション成功、終了0。関連3クラスはその内151件・3,450アサーション | 当該実行は成功。今回の再実行なし |
| 同QA反映の整形・差分 | 変更PHP7ファイルのPint成功、git diff --check成功。原本と隔離コピーの最終PHP一致 | 当該変更で確認済み |
| 同QA反映のカバレッジ | 再測定していない | 未測定 |
| 2026-11-27実行・28日証拠確認の[Issue #12](../uat-shots/issue-12/README.md) | 全362テスト・9,727アサーション成功。失敗0・エラー0・スキップ0 | 当該実行は成功 |
| 同Issue #12のカバレッジ | 97.9%（464/474対象行）、app配下46ファイル。独立HTTP・競合子プロセスの測定は未統合 | 当該測定で60%超。現在の再測定値ではない |
| 同Issue #12の整形・差分 | 先行の新規PHP3ファイルはPint成功。補強対象2ファイルは最終差分でPint --test成功。git diff --check成功 | 当該変更で確認済み |
| 同Issue #12の手動AC・証拠 | AC-12-01〜03は「満たす」、AC-12-04は「満たさない（表示制約）」。検証要約は43件チェック済み、スクリーンショット65枚 | 未達を維持。全AC合格とはしない |

測定条件・件数は[Issue #12の検証要約](../uat-shots/issue-12/verification-summary.json)とも照合した。QA反映の画面確認は登録・編集のURL／ジャンル未選択・選択ジャンル不存在を「満たす」とし、不正日付は「未確認（画面）」としている。Web／APIの不正日付の文言・拒否の自動確認と区別する。

## 引き渡しの状態

### ブランチ・成果物

| 項目 | 確認した状態 |
|---|---|
| 作業ブランチ | chore/handover |
| HEAD | 40e9e27b82a8ba63b8ec09c2bda36e2b89dcfa40（PR #28のマージコミット） |
| mainの最新化 | 準備時にgit fetch originとmainへのfast-forward確認を実施し、Already up to date.。そのmainからブランチを作成した |
| origin/mainとの比較 | 今回のgit rev-list --left-right --count HEAD...origin/mainは0／0。比較先は準備時に取得した追跡参照であり、本報告作成時のfetchはしていない |
| 今回の共有対象の変更 | docs/design/data.mdの修正、docs/acceptance-report.mdの新規作成。未コミット |
| 既存の作業ツリー変更 | docs/CODEX_HANDOFF.mdの変更と未追跡.playwright-mcp/を保持。今回の報告に伴う更新・削除はしていない |
| 公開操作 | 今回の変更のコミット・push・PR作成・マージは未実施 |

### 起動・初期データ

準備時にユーザー指定のmigrate:fresh --seedを開発用bookshelf_appへ実行し、全Migration・責務別6SeederがDONE、終了0となった。本報告作成時にコンテナ状態、接続先、バージョン、業務7表の件数を読み取りで再確認した。

| 項目 | 実測結果・状態 |
|---|---|
| Laravelコンテナ | bookshelf-app-laravel.test-1：Up、ホスト80番へ公開 |
| MySQLコンテナ | bookshelf-app-mysql-1：Up、healthy。ホスト127.0.0.1:3307へ公開 |
| phpMyAdminコンテナ | bookshelf-app-phpmyadmin-1：Up、127.0.0.1:8080へ公開 |
| 実行環境 | PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13 |
| Laravelの環境・接続先 | APP_ENV=example、環境ファイル.env.example、DBはbookshelf_app |
| 起動設定 | Composeを直接使用。追加設定は/private/tmp/bookshelf-handover-dev0ffll/compose.handover.jsonに保持し、本報告作成時の存在を確認。リポジトリ外の一時ファイルで、共有成果物には含めない |
| アプリ内の描画確認 | 準備時のHTTP Kernel内部呼び出しは応答200、初期書籍「コンテナ物語」の描画=true |
| 外部HTTP疎通 | 未確認。curlのlocalhost接続は実行環境のネットワークポリシーで拒否された。ブラウザでの確認済みとはしない |

| テーブル | 本報告作成時の件数 |
|---|---:|
| users | 5 |
| genres | 10 |
| books | 11 |
| book_genre | 16 |
| reviews | 32 |
| favorites | 19 |
| review_likes | 48 |

準備時には書籍ごとのレビュー数2〜4件、利用者ごとのお気に入り3〜5件も確認した。上記は件数の再取得結果であり、全保存値の同一性まで再検証したものではない。開発用DBは受け入れ用の初期データを残した状態で引き渡す。過去の隔離testing DBで各表0件へ戻した記録とは別である。.envは直接・間接とも参照せず、完成済みBlade・提供資料の控えを変更していない。

### 残件・判定の限界

- AC-12-04：幅390pxのランキングで件数と評価が重なり、長いジャンル名で操作列が画面外へ出る。既存記録の未達を維持する。2026-11-27のユーザー指示による現状維持を、表示の解消・再検証済みへ読み替えない。
- Q-19：残る未指定文言は暫定採用・正式確認待ち。正式確定済みの範囲と残件は[questions.md](design/questions.md#q-19画面のエラー文言表示先)に従う。
- 今回の全テスト・カバレッジ・全AC画面操作・外部HTTP疎通の再確認は未実施。現在の環境での全体動作合格は宣言しない。
- 実環境でのログ設定上書き・連続稼働、過去のフック問題・依存アドバイザリーの再監査・侵入試験は、既存報告の未確認事項を維持し、今回の完了範囲に含めない。

</details>
