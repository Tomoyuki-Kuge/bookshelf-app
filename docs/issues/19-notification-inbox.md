## 概要と背景

標準DB通知を本人宛てに限定して表示し、既読操作と共通ナビの未読件数を揃える。

- 応用の着手順: 7 / 9（実装単位19。基本1〜12は履歴として保持）
- 対象: AF-08、SC-18
- 着手前（2026-12-15のローカル確認）: 標準通知表・UserのNotifiable・両ナビの未読件数・#35の関連通知削除は実装済み。GET /notificationsは認証済み向け仮503、既読POSTとControllerは未実装。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: 標準DB通知の固定データで応用9より先に確認できる。通知生成から既読までの一連の画面確認は応用9の実装後に行う。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-12-15のユーザー「issueの更新と設計書の補足」依頼により、現行QAのAQ-09-13〜17とAC-19／T-19へ同期する。QAの確定要件と開発側の方式案を区別し、今回の文書更新を方式採用・実装着手・検証完了の承認にはしない。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位19の現行本文。2026-12-15のPC／モバイル確認結果をチェックへ反映し、方式案と後続依存は下記へ分ける。

- [x] AC-19-01: 本人宛てと他人宛ての通知を用意して一覧を開くと、本人宛ての未読・既読通知だけが新しい順（同日時ID降順）に全件、内容・作成日時・既読状態付きで表示される。
- [x] AC-19-02: 本人の未読通知で「既読にする」を実行して一覧とナビを再表示すると、その通知の未読表示が外れ、未読件数が1件減り、「通知を既読にしました。」が表示される。
- [x] AC-19-03: 本人宛ての通知が0件の状態で一覧を開くと「通知はありません。」が表示され、未読件数0件ではナビのバッジが表示されない。

確認時期: 標準DB通知の固定データで応用9より先に確認できる。通知生成から既読までの一連の画面確認は応用9の実装後に行う。

## スコープの切り分け

### 今回の実装範囲

- GET /notificationsとPOST /notifications/{id}/readをWeb認証で接続し、応用1の仮経路を置き換える。
- Userの本人宛て通知関連から一覧・対象通知を取得し、他人の通知IDだけで閲覧・既読更新しない。変更操作のCSRFを維持する。
- data.title・body・timing、created_at、read_atを提供Bladeへ渡す。timingの3値による表示と未読／既読の分岐を維持する。
- 本人の未読通知を既読化し、再描画した一覧と共通ナビで同じread_at基準の件数を表示する。
- AQ-09-13〜17の確定仕様に従い、作成日時降順・同日時ID降順の全件表示、送信時点の内容固定、自動削除なし、再操作時の初回read_at保持、一覧遷移・指定成功文言を適用する。通知生成は#38で扱う。

### 対象外・維持する既存動作

- 一括既読・利用者向け通知削除操作・新しい通知チャネル・リアルタイム配信・書籍／計画への通知リンクを追加しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-19-01 | 通知一覧の認証・本人宛て関連を確認し、他人の通知を表示しない。 | 異常系 | permissions-api.md |
| T-19-02 | 他人の通知IDで既読化できず、拒否前後の通知・対象外保存値が不変。不存在404を維持する。 | 異常系 | permissions-api.md |
| T-19-03 | read_at NULLのみ未読。初回既読で現在時刻設定・一覧へ遷移・指定成功文言・バッジ件数を照合する。既読通知の再操作では最初のread_atと件数を保持する。 | 正常系 | behavior.md・screens.md |
| T-19-04 | plan_id/book_title/timing/title/bodyと3タイミング表示、0件・フォールバックを照合。3種の文面・期日形式をREADMEと照合し、書名・期日変更後も送信時点の内容が変わらないことを確認する。 | 正常系 | data.md・screens.md |
| T-19-05 | 本人の未読／既読を新しい順・同日時ID降順で全件表示し、自動削除しない。計画明示削除と書籍経由削除で関連通知を削除し、対象外通知は保持する。 | 境界値 | behavior.md・questions.md |
| T-19-06 | CSRFと本人認可を通常Web経路で確認。通知生成前にも標準通知の固定データで独立検証する。 | 異常系 | permissions-api.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 今回の文書更新ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

応用1で準備した標準notificationsのdata・read_atを利用する。独自の既読フラグ・追加通知表は作らない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 方式案・後続確認

AQ-09-13〜17は回答済み・確定であり、仕様保留には戻さない。通知文面・内容固定・保持・一覧順・再既読・成功文言は現行設計に従う。

- 対象解決案：本人のnotifications()関連からUUIDで解決し、他人宛て・別morph型・不存在・削除済み・不正形式IDは404とする。これはQAの明示指定ではなく、本人関連を具体化する開発側の推奨案。[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md#issue-36の通知対象解決方式案2026-12-15)を参照する。
- 既読更新案：トランザクションと行ロックによる再取得後に未読だけ既読化し、同時再送でも最初のread_atを保持する。標準Notifiable・DatabaseNotificationを使い、追加パッケージ・Migrationは不要。[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-36の既読更新方式案2026-12-15)を参照する。
- 検証分担：今回は固定通知で保存済み文面の表示・内容保持とAC-19-01〜03、#35のAC-18-04の残件（通知一覧から消える表示）を確認する計画。通知生成が正しい文面・送信時点の値を保存する検証、日次処理との結合・競合は#38へ分ける。詳細は[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md#issue-36の検証補足2026-12-15)。

方式案は文書補足の段階で、採用・実装着手は未承認。計画は会話で管理し、新しい計画書は追加しない。回答・承認状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。今回の文書更新でACチェックや既存検証結果は変更しない。

2026-12-15の文書更新後、ユーザー「実装お願いします」により補足済み計画・方式の採用と実装着手を承認された。上記未承認表記は文書補足時点の履歴であり、検証完了とは区別する。

実装・検証結果（2026-12-15）: Controllerと認証GET／既読POSTを接続済み。Pint後の全527テスト・13,832アサーション成功。親がPC／モバイルのAC-19-01〜03と、#35のAC-18-04の通知一覧削除表示を確認した。[検証記録](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/issue-36-notification-inbox/uat-shots/issue-36/README.md)と関連文書・実装はローカルで未コミット・未pushのため、リンク先への反映は後続。#38の生成・日次結合は未確認。既存DBを維持し専用環境は後片付け済み。

テスト内容レビュー後の補強結果（2026-12-15）: 正常既読時の非空10表比較・更新後障害の取消し・通知行ごとの表示を強化し、最終全528テスト・13,973アサーションとPintが成功した。隔離7変異の検出と各復元後の正常対照も成功。同日時ID降順はPC／モバイルの追加画面証拠で確認済み。アプリ追加変更はなく、#38の通知生成・日次結合を残す。
