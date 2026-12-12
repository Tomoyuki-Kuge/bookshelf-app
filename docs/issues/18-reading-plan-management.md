## 概要と背景

本人の読書計画を作成・一覧・期日編集・読了・削除し、状態別の絞り込みを既存Bladeへ接続する。

- 応用の着手順: 6 / 9（実装単位18）
- 対象: AF-06、SC-15〜17、AC-18-01〜04、T-18-01〜07
- 現状（2026-12-13のローカル確認）: 計画Bladeは提供済み。一覧は認証付き仮503で、reading_plans表・Model・Enum・Policy・FormRequest・Controller・残り6経路は未実装。Laravel標準notifications表のMigrationは既存。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（単位13、マージ済み）。API書籍削除は#33で実装済みの認証主体・トークン確認を維持する。
- 設計の正本: [資料案内](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/README.md)、[機能](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[画面](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[権限](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[データ](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[状態・保存](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[回答・残件](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。

2026-11-29登録時の本文を、2026-12-13のユーザー依頼で現行QA・設計へ同期した。AQ-06・AQ-09の確定済み条件を古い「仕様保留中」へ戻さない。AQ-09-10・11の追加決定は今回の会話によるものと区別する。今回の依頼はIssue・設計の文書更新であり、方式全体の採用・実装着手の承認ではない。設計差分はローカルで未コミット・未pushであり、GitHubのmain上のリンク先にはまだ反映されていない。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の単位18の現行原文。すべて未確認。

- [ ] AC-18-01: 本人の計画だけが期日昇順・同一期日はID昇順で表示され、状態フィルターで絞り込まれ、状態ラベルは「進行中」「完了」「期限切れ」となる。
- [x] AC-18-02: 全書籍がタイトル昇順の選択肢となり、本日以降の期日で進行中の本人計画を作成できる。編集は期日だけで、別の進行中計画との重複・過去日では正式文言が対応欄へ表示される。書籍候補0件では書籍一覧へ戻り、READMEで定めた案内が表示される。
- [ ] AC-18-03: 本人の進行中・期限切れ計画を読了すると完了となり、日本時間の完了日が表示される。期限切れ計画は本日以降の期日へ変更して再開でき、完了後の編集・再読了は403で拒否される。
- [ ] AC-18-04: 本人は全状態の計画を削除でき、関連リマインダー通知も一覧から消える。他人の計画操作は403、不存在計画は404となり、各成功操作後は状態フィルターを解除した全状態の一覧へ戻って指定文言が表示される。

確認分担: #35では固定計画・固定通知を用い、計画画面・操作・権限をPC／モバイルで手動確認する。関連通知のDB削除・失敗時取消しは自動検証する。通知一覧から消える画面確認は#36の接続後とし、それまではAC-18-04全体を確認済みにしない。日次の自動失効・通知生成・その競合との結合確認は#38へ分ける。

## スコープの切り分け

### 今回の実装範囲

- reading_plansの8列、User／Bookとの関連、ReadingPlan、3状態のEnum、本人Policy、入力用FormRequest、Controllerと認証・認可付き7経路を実装する。提供Bladeが使うEnumのcases()・value・Completed・label()・badgeClass()を満たす。
- 本人一覧を期日昇順→ID昇順で表示し、GET statusで状態を絞る。未知値・配列等は400、未指定・空文字は全状態とする（2026-12-13の追加決定）。全件取得は下記の方式案として分ける。
- 作成は全書籍のタイトル昇順からbook_idを選択し、本日以降の有効なtarget_dateを入力する。編集は期日だけ。将来日数の独自上限は設けない。候補0件はbooks.indexへ戻し、READMEの指定文言を既存error枠へ表示する。
- user_idは認証主体から固定し、送信user_id・status・completed_at、更新時book_idを採用しない。初期in_progress・completed_at=NULL。各ID操作は本人Policy、他人は403、不存在は404。
- in_progress／expiredは読了可。初回completed_atをUTCで保存し、日本時間の完了日を既存画面へ渡す。completedのGET編集・PUT更新・再読了は403で日時不変。expiredは本日以降の期日へ変更してin_progressへ再開可。
- 同一本人・同一書籍に別のin_progressがあれば作成・再開を拒否する。期限経過でもバッチ未更新のin_progressは重複対象。completed／expiredは重複対象外。期限切れの読了には期日延長を要求しない。
- 正式6エラー文言・欄下表示・型安全な旧入力を維持する。4操作の成功後はstatusを引き継がず全状態の一覧へ戻り、正式4成功文言をsuccess枠へ表示する。
- 本人は全状態を削除可。計画明示削除・Web／API書籍削除の双方で関連リマインダー通知を同時削除する。書籍削除では他人分を含む全関連計画をCASCADE削除し、途中失敗は対象操作全体を取り消す。

### 対象外・後続

- #36: 本人宛て通知一覧・既読。#37: 応用Seeder。#38: 日本時間20:00の日次失効・通知生成、再実行・部分失敗設計と結合検証。
- 完了取消・完了後の再開・任意status入力・計画完了に伴うレビュー自動作成・変更履歴列を追加しない。
- 完成済みBlade・docs/reference/・保護対象.envは変更しない。開発DBへのMigration適用、既存DBの初期化は今回の文書更新に含めない。

## 実装方式の補足案

業務仕様の確定回答と、次の開発側推奨案を区別する。方式採用・実装着手の承認前に、実装やテスト期待値へ固定しない。

| 論点 | 推奨案・理由 | 正本 |
|---|---|---|
| 一覧取得・表示日時 | 本人・statusをDBで絞って全件取得しbookを先読み。ページリンクのない既存Bladeで後続計画を隠さない。完了日時は表示時だけ日本時間へ変換し保存し直さない | [SC-15の方式案](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md#issue-35の一覧取得方式案2026-12-13) |
| 具体DDL | 8列の既存型案、user／book FK CASCADE、既存案の複合索引2本とbook_id索引。本人・書籍の無条件UNIQUEや追加列を設けない | [T8の物理方式案](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md#issue-35の物理方式案2026-12-13) |
| 責務・技術 | Laravel標準の認証・Policy・FormRequest・Eloquent・トランザクションを使用。独自処理クラスで保存直前の再確認・状態変更・通知削除をまとめ、追加パッケージなし | [保存・排他方式案](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-35の保存排他方式案2026-12-13) |
| 排他・削除単位 | 計画操作は利用者→書籍→計画を排他ロック。書籍削除は書籍→計画ID順、APIは既存の主体→トークン確認を先行。関連通知削除と本体削除を同一トランザクションに含める | [保存・排他方式案](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-35の保存排他方式案2026-12-13) |

## 検証

[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文。実施済みを示さない。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-18-01 | 計画8列・関連・日付／日時／Enumキャスト、書籍削除時の他人分を含むCASCADEを照合する。具体DDLの開発設計とQA指定を分ける。 | 正常系 | data.md |
| T-18-02 | ゲスト保護、本人一覧、各ID操作の本人認可・不存在404、外部user_id／status／completed_at不採用を確認する。 | 異常系 | permissions-api.md |
| T-18-03 | 全書籍タイトル昇順、本日以降の期日、正式6文言、作成重複はbook_id・再開重複はtarget_date、旧入力保持を確認。候補0件は書籍一覧へ戻し、READMEの指定文言をerror枠に表示する。 | 異常系 | screens.md |
| T-18-04 | 初期in_progress、3表示ラベル、期日昇順→ID昇順、不正statusの400、未指定・空文字の全状態表示、4操作後のフィルター解除・一覧遷移・正式文言を確認。 | 正常系 | screens.md |
| T-18-05 | 進行中／期限切れの読了・初回completed_at UTC保存・日本時間日付表示、期限切れの期日延長再開を確認。完了の編集／再読了403で日時不変。 | 境界値 | behavior.md・permissions-api.md |
| T-18-06 | status基準の進行中重複、期日経過でもバッチ未更新の進行中を除外しないこと、全状態の本人削除と関連通知の同時削除・失敗時取消を確認する。排他方式は下記補足案の採用後に検証。 | 境界値 | behavior.md |
| T-18-07 | 保存失敗・認可拒否で関連と対象外データを保持し、仮経路を実経路へ置換。書籍削除で他人分を含む計画と関連通知が削除され、失敗時は全体が戻ることも照合する。 | 異常系 | behavior.md・AQ-09-15 |

追加の境界・実並行操作・失敗時取消し・AC分担は[検証補足](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md#issue-35の検証補足2026-12-13)を参照する。方式案に依存する検証は採用後に期待値へ反映する。PHP 8.5／Laravel 10／MySQL 8.4、保護対象.envを含まない隔離コピーと専用testing DBを使い、子プロセス・設定キャッシュ・参照vendorも確認する。変更PHPのPintと既存回帰を含む全テスト、親のPC／モバイルUATを分けて報告する。応用全体のカバレッジ80%以上目標の横断確認は#38。

## データ設計

物理定義は[data.mdのT8](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md#t8-reading_plans追加)を正本とする。8列・3状態・completed_atのNULL許容・書籍削除CASCADEは確定。具体型・user削除CASCADE・索引・進行中の同時重複保証は上記の方式案へ分け、新しいER図は作らない。

## 決定済み事項・残件

- AQ-09-10・11: 2026-12-13の会話で同一期日はID昇順、不正statusは400、成功後はフィルター解除を採用。QA原文の保留を会話で解決した記録をquestions.mdへ残した。
- 全件取得・具体DDL・排他・処理分離は補足案。文書補足の承認と、方式採用・実装着手の承認を区別する。実装計画は会話で管理する。
- AQ-05-04〜06の日次重複・再通知・部分失敗の具体方式は#38。通知一覧の画面確認は#36。既に確定した業務結果まで保留に戻さない。
- 今回はIssueと設計文書の更新のみ。アプリ実装・依存変更・DB操作・自動テスト・Pint・手動UAT・コミット・push・PR作成・Issueクローズは行っていない。過去の検証を今回の確認済みへ転用しない。

## 実装着手承認（2026-12-13）

文書更新後、ユーザー「実装お願いします」により、本Issueの補足済み計画・方式の採用と実装着手を承認された。上記の採用待ち・未実施記録は文書更新時点の履歴として保持する。親が設計へ採用記録を反映し、implementerへ実装・自動テストを委任した。画面UATと差分レビューは親が担当し、結果は実施後に追記する。

## 実装・検証結果（2026-12-13）

読書計画のMigration・Model・Enum・Policy・FormRequest・Controller・7経路と、保存時の排他・再確認、Web／API書籍削除と関連通知の原子的削除を実装した。Blade・参照資料・依存は変更していない。PHP 8.5／Laravel 10／MySQL 8.4の専用testing環境で、Pint後の最終全517 tests／13,128 assertionsが成功した。独立接続・実ロック待機の12競合ケースを含む。

PCはAC-18-01〜03、モバイルはAC-18-02を確認した。既存Bladeでモバイル右側の完了日・状態・操作列が切れるため01・03は一部未確認、04は通知一覧の画面確認が#36待ち。01・03・04のチェックは未完了を維持する。計画明示削除・書籍削除による関連通知削除はDBでも確認した。

[検証記録・証拠](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-35/README.md)に結果と制約を保存した。専用データ0件を確認して環境を後片付けし、既存3サービス・開発DB・共有testing DBを維持した。開発DBへのMigration適用・#36通知一覧・#38日次結合と横断カバレッジ・大規模性能測定は未実施。現在の差分と証拠はローカルで未コミット・未pushであり、リンク先のmainには未反映。コミット・push・PR作成・Issueクローズは行っていない。

## 静的レビュー後のテスト修正（2026-12-13）

2026-12-13の静的レビュー後、ユーザーの修正依頼でReadingPlanTestの既存データ依存を解消した。修正前の非空DBで4件の失敗を再現し、Pint後は対象11 tests／186 assertions成功と既存10表の全保存値一致を確認。最終全件は518 tests／13,143 assertions成功。アプリは追加変更なし、画面UATは再実施していない。モバイル表示制約・#36／#38の残件は維持する。専用環境は後片付け済み。コミット・pushは未実施。

## テスト内容レビュー後の補強（2026-12-13）

ユーザーの「補強お願いします」により、HTTPの複合条件での判定順序、作成・期日変更・期限切れ再開のDB保存値、拒否要求ごとの関連・対象外データ保持を2テストで補強した。Pint後の非空DBは13 tests／728 assertions成功、既存10表の保存値は実行前後・変異後とも一致。隔離3変異の対応アサーション検出と各復元正常対照を確認し、最終全520 tests／13,685 assertionsが成功した。前段の517／518件と区別する。アプリ追加変更がないため画面UATは再実施していない。初回のモバイル表示制約、#36通知一覧・#38日次結合は残件として維持する。専用環境は後片付け済み。コミット・pushは未実施。
