## 概要と背景

日本時間（Asia/Tokyo）毎日20:00のScheduleで、期日を経過した進行中計画の期限切れ更新を先に行い、その後に現在状態と期日を確認して標準DB通知を保存する。

- 応用の着手順: 9 / 9（実装単位21。基本1〜12は履歴として保持）
- 対象: AF-07・08、S9の通知／期限切れシナリオ
- 現状（2026-12-21の確認）: #30の標準通知表・#35の計画操作・#36の通知一覧と既読・#37の応用Seederは実装済み。日次Command `reading-plans:daily`・標準DB通知クラス・単一Schedule登録を今回実装した。検証結果と未確認範囲は末尾へ分ける。
- 前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)・[#35](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/35)。一覧・既読との結合は[#36](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/36)、画面確認用の指定計画は[#37](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/37)を利用できる。自動検証は独立固定データでも行い、Seederの完成・投入を必須条件にしない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-12-21に、古いIssue本文・控えを現行QAとAC-21／T-21へ同期し、ユーザー承認済みの2点を「補足・追加仕様」として反映する。元QAの確定要件と会話による追加決定を区別する。この文書補足依頼は実装着手の承認ではなかった。その後、同日のユーザー「では実装を願いします」により、補足済み計画と提示済み方式の採用・実装着手が承認された。検証結果とは区別する。設計書の今回差分はローカルで未コミット・未pushのため、mainリンクへはまだ反映されていない。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位21の現行原文と確認状態。手動UATの制約は末尾と検証記録へ分ける。

- [x] AC-21-01: 日本時間20:00の処理で期限切れ更新を先に行い、その後の通知で3日前・当日の進行中計画、3日後の期限切れ計画の通知を本人の一覧で確認できる。
- [ ] AC-21-02: 期日当日は期限内で、期日経過後の20:00の日次更新では進行中が「期限切れ」となる。完了済みは完了のままで、バッチ未更新の進行中は重複判定から除外されない。
- [ ] AC-21-03: 日次処理で作成された本人の通知を既読化して一覧とナビを再表示すると、その通知の未読表示が外れ、本人の未読件数が更新される。

確認方法: 時刻固定の自動テストと、本人の通知一覧・計画一覧・既読操作の手動UATを区別する。通知文面は[READMEの確定メモ](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/README.md#要件定義書外の決定事項)を参照する。既存のモバイル計画表の右側列切れと過去の未確認項目を、今回の合格結果へ転用しない。

## スコープの切り分け

### 既存の確定要件

- 業務日はAsia/Tokyo。毎日20:00に起動し、target_dateは時差変換しない日付、日時はUTC保存とする。期日当日は期限内、翌日から超過となるが、0時のDB自動更新を保証しない。バッチ未更新のin_progressは重複判定から除外しない。
- 期限切れ更新→通知の二段階順序を維持する。target_date < 業務日のin_progressをexpiredへ更新し、completedを変更しない。両段階を先後不定の別Scheduleへ分割しない。
- 通知は期日の3日前・当日のin_progress、3日後のexpiredが対象。3日後の判定へ更新前in_progressを含めず、completed・削除済み・対象外日には作成しない。
- 停止復旧では復旧当日分のみ判定し、停止期間分をまとめて追送しない。DB更新遅延によって期日を延長しない。
- 先行する読了・期日変更・削除後の現在状態を再確認する。通知が先に確定した場合、後続読了では取り消さない。計画明示削除・書籍削除経由では関連通知も削除する。
- 標準DB通知の必須5項目plan_id / book_title / timing / title / bodyと確定文面を保存し、送信時点の内容を後から変更しない。本人の一覧・既読・未読件数へ接続する。

### 補足・追加仕様（2026-12-21・ユーザー承認）

以下は開発側の追加提案を今回承認されたもので、元QA・要件定義書の既存確定要件とは扱わない。

1. **通知・バッチの運用補足**: 同一受信者・計画ID・期日・timingの保存済み通知は既読未読によらず重複作成しない。同日再実行・並行起動にも適用し、変更後期日で判定する。送信済み期日に戻した場合も同じ組合せを再送しない。各フェーズ内では計画単位で確定し、初回障害で停止する。失敗した計画の当該フェーズを取り消し、先行確定分は保持する。期限切れ更新の全候補の正常終了後に通知へ進み、更新中の障害では通知へ進まない。計画ごとに期限切れ更新と通知を一括確定する旧案は採用しない。
2. **通知JSONの独自追加**: 元QAの必須5項目とは別に、重複判定用キーtarget_dateをdataへ含める。通知時点の期日をY-m-d形式のJSON文字列として保存し、以後変更しない。notificationsテーブル自体に新規カラムは追加しない。

正本は[behavior.mdの補足](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-38の補足追加仕様2026-12-21ユーザー承認)と[data.mdの補足](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md#issue-38の通知json補足追加仕様2026-12-21ユーザー承認)。具体的な排他方式・ログ・終了コード・再実行手順・実行途中の日付変更の扱い等は補足2点の承認には含まれていなかった。その後の実装依頼で提示済みの書籍→計画ロック・安全なログ・終了0／1・開始時業務日固定・同じCommandの再実行方式を採用した。正本は[実装方式](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-38の実装方式と着手承認2026-12-21)。

### 対象外・維持する既存動作

- 実装は日次Command・処理クラス・通知クラス・Schedule登録と関連テストに限定する。Blade・Migration・ルート・依存定義を変更しない。開発DB・共有testing DBのデータを変更しない。
- 追送・専用重複表・一意制約・固定UUID・メール通知等の未承認仕様を独断で追加しない。通知UUIDだけで業務重複防止を保証しない。
- 完成済みBladeとdocs/reference/の控えを維持する。開発DBへのMigration／Seeder適用や実Google Books取得成功確認は今回の文書更新の対象外。

### 検証観点

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT-21原文。既存要件の検証と承認済み補足の検証を区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-21-01 | Asia/Tokyoの業務日・20:00 Scheduleを確認し、target_dateは時差変換しない。期日経過とDB更新時刻を分け、完了を期限切れにしない。 | 境界値 | behavior.md |
| T-21-02 | 期日経過in_progressの期限切れ更新フェーズを先に行い、その後の更新済み状態で通知を判定する。旧通知先行順序を採用しない。 | 正常系 | behavior.md |
| T-21-03 | setTestNowで3日前／当日のin_progress、3日後のexpiredと対象外日・completed・削除済みを照合。3日後に更新前in_progressを対象にしない。 | 境界値 | behavior.md |
| T-21-04 | 同日再実行・並行起動でも同一受信者・計画ID・期日・timingの保存済み通知を既読未読によらず重複作成しない。変更後期日で判定し、送信済み期日へ戻しても再送しない。元QAではなく2026-12-21承認の補足仕様として確認する。 | 境界値 | behavior.md・AQ-05-04・2026-12-21補足 |
| T-21-05 | 復旧当日分のみ・追送なしは既存要件。計画単位の確定・初回障害時停止・失敗計画の当該フェーズ取消と先行確定分保持・期限切れ更新失敗時に通知へ進まないことは2026-12-21承認の補足として確認する。ログ・終了コード・再実行手順等は方式決定後に検証する。 | 異常系 | behavior.md・AQ-05-02・05・2026-12-21補足 |
| T-21-06 | 先行する読了・期日変更・削除の状態／期日を再確認。通知後の読了は通知保持、計画明示削除は通知削除。書籍削除経由でも関連通知を削除する。排他方式は開発設計後に実並行検証する。 | 境界値 | AQ-05-06・AQ-09-15 |
| T-21-07 | 元QAのdata必須5項目・本人宛て・一覧・既読・件数と、READMEの文面・送信時点の内容固定・保持・削除条件を照合する。独自追加target_dateは2026-12-21承認の補足としてY-m-d文字列・保存時期日・変更後不変を確認し、テーブル列追加と混同しない。 | 正常系 | data.md・screens.md・2026-12-21補足 |
| T-21-08 | Http::fake・setTestNowを使い、既存＋応用全テストとapp対象80%以上目標、実行結果・未実施を報告。実接続・実定期起動は追加運用確認へ分離。 | 正常系 | AQ-09-21・22 |

- 読了・期日変更・計画／書籍削除・バッチ並行起動の競合はMySQLの独立接続・同期で確認する。具体的な排他方式は実装前に整理し、未承認案を期待値へ固定しない。
- 拒否・障害・部分確定時には、対象と対象外の保存値を照合する。先行確定分の保持と失敗計画の取消を分け、通知生成から一覧・本人既読・未読件数まで接続を確認する。
- 既存＋応用全テストとapp対象カバレッジ80%以上の目標を横断確認し、応用全体の未実施ACを棚卸しする。Command直接実行・時刻固定のSchedule自動確認と、実際の定期起動・外部API実接続は別に報告する。
- PHP 8.5／Laravel 10／MySQL 8.4の専用testing環境を用い、保護対象.envを子プロセスにも読ませない。既存データを破棄しない。
- 実行結果は末尾の今回の検証記録へ分ける。過去結果を今回の確認済みへ転用しない。

## データ設計

reading_plansの状態更新と標準notificationsへの保存を行う。通知dataのtarget_dateはJSON内の独自追加であり、物理カラム追加ではない。既存の必須5項目は維持する。専用重複表・一意制約等を今回確定しない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

- AQ-05-01〜03・07、AQ-09-08・09・13〜18・21・22の確定済み範囲を回答待ちへ戻さない。AQ-05-04・05のうち今回承認された補足と、未確定の方式を分ける。
- 提示済みの行ロック・各フェーズの再確認・安全なログ・終了コード・開始時業務日固定・再実行方式は後続の実装依頼で採用した。追加の未承認仕様を独断で確定しない。
- 回答状態と今回承認の記録は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md#issue-38の補足追加仕様の承認2026-12-21)を参照する。先の文書反映と後続の実装着手承認、検証結果を区別する。

## 実装・検証結果（2026-12-21）

- 日次Command `reading-plans:daily`・二段階処理クラス・標準DB通知クラス・Asia/Tokyo毎日20:00の単一Scheduleを実装。Blade・ルート・Migration・依存定義は変更していない。
- 変更PHP7ファイルのPint後、全571テスト・18,666アサーション成功。追加30ケース（機能10・独立MySQL接続による実競合20）を含む。app行カバレッジ792/805＝98.39%で目標80%以上を確認。主PHPUnitプロセスのPCOV測定で、競合子・独立HTTPのcoverageは未統合。
- AC-21-01は時刻固定した実Commandの生成通知をPC／モバイルで確認。02はPCの状態変化を確認したが、既存のモバイル表右側切れとバッチ前重複登録操作のタイムアウトを残す。03は既読操作後の成功表示待ちがタイムアウトしたため未確認（エラー）。自動HTTP結合の成功で手動ACを合格にしない。
- 応用ACの現行チェックは29件中23件確認済み・6件未完了（AC-18-01・03、AC-20-02・03、AC-21-02・03）。今回全29件を再操作した結果ではない。基本AC-12-04の未達も保持する。
- 実時間20:00の定期起動、実Google Books取得成功・実キー有効性、開発DB適用、実運用トークン発行・受渡し、既存の大規模性能・依存再監査等は今回の確認済みにはしない。
- [検証記録・画面証拠](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-38/README.md)へ、専用環境・保存値保持・初回RefreshDatabaseの間接再作成・初回全件の翻訳欠落3失敗と修正後最終成功を区別して記録した。元.env・開発DB・共有testing DBは使用していない。今回の文書・コード・証拠は未コミット・未pushでmainリンクへは未反映。Issueはopenを維持し、PR作成・クローズは行わない。

### 補強後の再実行結果（2026-12-21）

ユーザー依頼で全件・coverage・UATを再実行し、全577テスト・18,775アサーション成功、app行カバレッジ792/805＝98.39%を再確認した。UATのAC-21-01はPC／モバイルで再確認、02・03は操作後のPOST未観測・タイムアウトと既存モバイル表右側切れにより未完了を維持する。現時点の結果は[再実行記録・証拠](../../uat-shots/issue-38/retest/README.md)。実装PRは[#47](https://github.com/Tomoyuki-Kuge/bookshelf-app/pull/47)で公開済み。以前の未コミット・PR未作成・補強後未実行等は記録時点の履歴とし、Issueを閉じずにPRへ追加反映する。製品・テストコードの変更はない。
