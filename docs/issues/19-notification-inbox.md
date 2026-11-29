## 概要と背景

標準DB通知を本人宛てに限定して表示し、既読操作と共通ナビの未読件数を揃える。

- 応用の着手順: 7 / 9（実装単位19。基本1〜12は履歴として保持）
- 対象: AF-08、SC-18
- 現状（2026-11-29のローカル確認）: 通知一覧Bladeはあるが、notifications経路・Controllerは未実装。標準表と未読関連は応用1で準備する。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: 標準DB通知の固定データで応用9より先に確認できる。通知生成から既読までの一連の画面確認は応用9の実装後に行う。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位19へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-19-01: 本人宛てと他人宛ての通知を用意して一覧を開くと、本人宛ての通知だけが内容・作成日時・既読状態付きで表示される。
- [ ] AC-19-02: 本人の未読通知で「既読にする」を実行して一覧とナビを再表示すると、その通知の未読表示が外れ、未読件数が1件減る。
- [ ] AC-19-03: 本人宛ての通知が0件の状態で一覧を開くと「通知はありません。」が表示され、未読件数0件ではナビのバッジが表示されない。

確認時期: 標準DB通知の固定データで応用9より先に確認できる。通知生成から既読までの一連の画面確認は応用9の実装後に行う。

## スコープの切り分け

### 今回の実装範囲

- GET /notificationsとPOST /notifications/{id}/readをWeb認証で接続し、応用1の仮経路を置き換える。
- Userの本人宛て通知関連から一覧・対象通知を取得し、他人の通知IDだけで閲覧・既読更新しない。変更操作のCSRFを維持する。
- data.title・body・timing、created_at、read_atを提供Bladeへ渡す。timingの3値による表示と未読／既読の分岐を維持する。
- 本人の未読通知を既読化し、再描画した一覧と共通ナビで同じread_at基準の件数を表示する。
- 並び順・全件表示・保持・再既読・成功文言、バッチと共有するdata内容はAQ回答後に確定する。通知の発生タイミングと自動生成は応用9で扱う。

### 対象外・維持する既存動作

- 一括既読・通知削除・新しい通知チャネル・リアルタイム配信・書籍／計画への通知リンクを追加しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-19-01 | 通知一覧の認証と本人宛て関連を確認し、他人の通知を表示しない。 | 異常系 | AF-08・permissions-api.md |
| T-19-02 | 直接指定した他人の通知IDで既読化できず、拒否前後の通知・他の保存値が変わらない。不存在は404を維持する。 | 異常系 | permissions-api.md |
| T-19-03 | read_atがNULLの通知だけを未読とし、本人の既読化・一覧・共通ナビの件数を一致させる。 | 正常系 | AF-08・screens.md |
| T-19-04 | title・body・timingの参照、3タイミングの表示、0件とフォールバック表示を確認する。通知文面・スナップショットは回答後に確定する（※仕様保留中）。 | 正常系 | screens.md・AQ-09-13・14 |
| T-19-05 | 通知の一覧順・全件表示・保持・書籍／計画削除後・既読再操作・成功文言を回答後に検証する（※仕様保留中）。 | 境界値 | AQ-09-15〜17 |
| T-19-06 | CSRF拒否・本人認可を通常のWeb経路で確認し、通知生成なしでも標準通知の固定データで独立検証する。 | 異常系 | permissions-api.md・test_case.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

応用1で準備した標準notificationsのdata・read_atを利用する。独自の既読フラグ・追加通知表は作らない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

AQ-09-13〜17（※仕様保留中）：通知文面、dataのスナップショット、削除後の保持、一覧順・全件表示、既読再操作と成功文言。受信者本人とread_atによる未読判定は確定済み。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
