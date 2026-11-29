## 概要と背景

ISBNと既存published_dateを空欄で保存できるようにし、Google Booksによる補完と失敗後の手入力保存を接続する。

- 応用の着手順: 3 / 9（実装単位15。基本1〜12は履歴として保持）
- 対象: AF-02・03、SC-02〜04
- 現状（2026-11-29のローカル確認）: DBはISBN・出版日ともNOT NULLで、Web/APIのRequestもrequired。Web保存は出版日を無条件にCarbon::parseへ渡す。ISBN取得経路は未定義。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: 補完成功の初期確認には空のフォームと完全な外部応答を使う。実Google Booksへの疎通とHttp::fake()の結果は区別し、未回答の応答・上書き条件を合格にしない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位15へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-15-01: ISBNと出版日を空欄にして複数の書籍を登録すると、いずれも登録でき、詳細では両項目が未登録として表示される。
- [ ] AC-15-02: 既存書籍のISBNと出版日を空欄にして更新すると、再表示した編集フォームは空欄になり、出版日が現在日付に置き換わらない。
- [ ] AC-15-03: 空の入力欄を持つ登録フォームで完全な取得情報がある13桁ISBNを検索すると、書籍情報が補完され、確認・修正してから通常の登録操作で保存できる。
- [ ] AC-15-04: 認証が有効な状態で外部取得に失敗した後も、書籍情報を手入力して通常の登録・更新を完了できる。

確認時期: 補完成功の初期確認には空のフォームと完全な外部応答を使う。実Google Booksへの疎通とHttp::fake()の結果は区別し、未回答の応答・上書き条件を合格にしない。

## スコープの切り分け

### 今回の実装範囲

- 既存booksのISBN・published_dateをNULL許容へ変更し、既存値とISBNの一意索引を保持する。列名・入力名・APIキーはpublished_dateを維持する。
- Web/APIのFormRequestと保存処理を対応し、空欄をNULLへ揃える。入力ISBNの半角数字13桁・ハイフンなし・一意性、更新時の自身除外と、入力出版日の既存検証を維持する。PUT省略の意味はAQ-03-01回答後に確定する。
- 応用1のdateキャストと連携し、NULLを現在日付へ補わない。Resourceの出版日はY-m-dまたはnull、ISBNは文字列またはnullとする。
- Web認証のGET /books/isbn/{isbn}を追加し、取得結果をtitle・author・description・image_url・published_dateとフォームのISBNへ接続する。取得だけでは保存せず、ジャンルは補完対象にしない。
- 外部サービスの失敗後も、認証が有効なら手入力で通常保存できる。成功キーと失敗のerrorキーを既存JavaScriptに合わせ、Http::fake()で外部応答を検証する。

### 対象外・維持する既存動作

- published_atへの改名、チェックディジット検証、欠落出版日の自動補完、取得だけでのDB登録を追加しない。未承認の上書き・部分補完・エラー文言を決めつけない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-15-01 | ISBN・出版日のDB NULL許容と既存値・UNIQUE保持、複数NULL保存を確認し、既存データの破棄を伴わない。 | 正常系 | AF-02・data.md |
| T-15-02 | Web/APIとも入力ISBNの13桁・半角数字・一意性・更新自身除外と、入力出版日の既存検証を維持する。 | 異常系 | screens.md・permissions-api.md |
| T-15-03 | NULLをCarbonで現在日付へ変えず、dateキャストとResourceのY-m-d／nullを保存応答・GETで照合する。 | 境界値 | AQ-07・data.md |
| T-15-04 | API POST／PUTの省略・null・空文字の保存をAQ-03-01回答後に確定し、他の任意項目の契約と区別する（※仕様保留中）。 | 境界値 | AQ-03-01 |
| T-15-05 | Http::fake()で完全な成功応答・該当なし・通信失敗を再現し、取得ではDB保存せず、失敗後も通常保存できることを確認する。 | 正常系 | AF-03・S10 |
| T-15-06 | 候補選定・複数著者・欠落／不完全日付・上限超過、失敗HTTP・error文言、セッション失効の応答を回答後に検証する（※仕様保留中）。 | 異常系 | AQ-09-03・04 |
| T-15-07 | 入力済み項目と取得待ち中の手編集・保存の扱い、ISBN空欄の二重送信を回答後に検証する（※仕様保留中）。 | 境界値 | AQ-09-23・25 |
| T-15-08 | 書籍・ジャンル集合の原子保存と既知のISBN重複のみの入力エラー化、他障害時の取消を回帰確認する。 | 異常系 | behavior.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

books.isbn・published_dateのNULL許容を既存値と一意索引を維持して変更する。新しい出版日列・外部取得の保存表は追加しない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

AQ-03-01、AQ-09-03・04・23・25（※仕様保留中）：PUT省略、取得値の不完全性・候補選定、失敗応答、入力上書き、セッション失効、ISBNなし二重送信。手入力へのフォールバック・nullable化自体は確定済み。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
