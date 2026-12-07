## 概要と背景

応用Bladeが参照する経路・標準通知表・日付型を準備し、既存画面と後続の応用機能を接続できる状態にする。

- 応用の着手順: 1 / 9（実装単位13。基本1〜12は履歴として保持）
- 対象: AF-02・08、共通ナビ／SC-01〜18
- 現状（2026-11-29のローカル確認）: 共通ナビは未定義のreports・reading-plans・notifications経路とunreadNotificationsを参照している。Bookにdateキャストはなく、BookResourceは出版日を無加工で返している。
- 実装の前提: なし（共通基盤から着手）
- 確認時期・データ準備: 未読件数の確認には標準DB通知の確認用データを用意する。応用リンク先の実動作は応用5・6・7の接続後に確認し、本単位の仮経路だけで合格にしない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-12-06のユーザー承認済み計画に基づき、最新QA反映後の設計と実装単位13へ本文を同期した。同日にローカル実装・自動テスト373件・下記手動AC3件を確認。コミット・push・PRは未実施。他の応用機能の未回答・保留を解消したものではない。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位13の原文。2026-12-06に下記3件を画面確認した。検証記録は作業ブランチの`uat-shots/issue-30/README.md`（未push）。未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [x] AC-13-01: ゲストと認証済み利用者でPC幅・モバイル幅の共通ナビを表示すると、未定義ルートや通知表不足による描画エラーが発生しない。
- [x] AC-13-02: 認証済み利用者で未読通知0件・複数件の状態を表示すると、0件ではバッジがなく、複数件では本人宛ての未読件数だけが表示される。
- [x] AC-13-03: 出版日が登録済みの書籍の詳細・編集画面を開くと、出版日がY-m-d形式で表示され、日付型による描画エラーが発生しない。

確認時期: 未読件数の確認には標準DB通知の確認用データを用意する。応用リンク先の実動作は応用5・6・7の接続後に確認し、本単位の仮経路だけで合格にしない。

## スコープの切り分け

### 今回の実装範囲

- Laravel標準notifications表を追加し、既存UserのNotifiableとread_atによる本人の未読関連を使う。独自通知表・既読フラグは追加しない。
- 完成済みナビのPC／モバイル表示と名前付き経路を接続する。reports・reading-plansの経路参照はゲスト描画時にも必要になる。仮接続はGET /reports・/reading-plans・/notificationsの3経路にWeb認証を適用し、ゲストはログインへ誘導、認証済みはLaravel標準503応答とする。応用5・6・7（#34〜#36）で実機能へ置き換え、他の応用経路は先行公開しない。
- Bookにpublished_date => dateを追加し、非NULLの日付オブジェクトをBladeへ渡す。同じ変更でBookResourceをY-m-dへ明示変換し、APIの日付形式を維持する。NULL許容へのDB・入力・保存の変更は応用3で行う。
- 未読バッジは本人宛てのread_atがNULLの件数とし、0件は非表示、1件以上は件数を表示する。

### 対象外・維持する既存動作

- レポート集計・計画CRUD・通知一覧／既読・通知生成の完成は各担当単位で扱う。仮接続を各機能の完了と数えない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-13-01 | 標準notificationsのUUID主キー・多態関連・data・read_at・索引を照合し、既存表と保存値を保持する。 | 正常系 | data.md |
| T-13-02 | 本人未読のみを数え、他人・既読・同じIDで異なるnotifiable_typeの通知を混ぜない。 | 異常系 | screens.md・data.md |
| T-13-03 | 非NULL出版日をdateへキャストしAPIでY-m-dを維持する。DB任意化前のNULL維持はモデル単体で確認する。 | 境界値 | data.md |
| T-13-04 | ゲスト／認証済みのPC・モバイルナビ、名前付き経路・認証条件を確認する。仮応答は実機能の完成と分ける。 | 正常系 | permissions-api.md |
| T-13-05 | 既存の書籍詳細・編集初期値・保存・公開API成功形式を回帰確認する。任意化は単位15へ分離。 | 正常系 | screens.md・permissions-api.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

標準notifications表を追加する。Bookのpublished_dateはdateキャスト、APIはY-m-dを維持する。既存テーブル・保存値を破棄しない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

仮503応答の一時方式は2026-12-06のユーザー承認済み。通知の具体文面・保持・既読再操作等の残件は現行questions.mdに従い応用7へ分離する。WebのISBN・出版日の任意化とDB NULL許容は応用3で扱う。最新QAにより、公開APIのPOST・PUTは両項目必須であり、省略・null・空文字による保持や消去は採用しない。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
