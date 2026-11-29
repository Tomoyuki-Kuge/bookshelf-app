## 概要と背景

公開の書籍一覧で検索・ジャンル絞り込み・並び替えを組み合わせ、ページ移動とURL再読込でも条件を保持できるようにする。

- 応用の着手順: 2 / 9（実装単位14。基本1〜12は履歴として保持）
- 対象: AF-01、SC-01
- 現状（2026-11-29のローカル確認）: Web一覧は登録日時降順・同日時ID降順の10件取得のみ。APIの検索処理はあるが、Webの入力名・未回答条件へ無条件には転用できない。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: 同値順の確認は回答後に行い、確定した主順序の確認には同値がない固定データを使う。APIの検索回帰も分けて確認する。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位14へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-14-01: タイトルまたは著者の検索語とジャンルを指定すると、両方の条件を満たす書籍だけが1ページ最大10冊で表示される。
- [ ] AC-14-02: 並び順を切り替えると、newestは登録日時降順、oldestは登録日時昇順、titleはタイトル昇順、ratingは平均評価降順で未評価を末尾にした一覧になる。
- [ ] AC-14-03: 検索結果の次ページへ移動して再読込すると、keyword・genre・sortの入力状態と絞り込まれた対象が保持される。
- [ ] AC-14-04: 検索条件を変更して検索すると1ページ目から表示され、リセットすると検索・ジャンル・並び替え条件が解除される。

確認時期: 同値順の確認は回答後に行い、確定した主順序の確認には同値がない固定データを使う。APIの検索回帰も分けて確認する。

## スコープの切り分け

### 今回の実装範囲

- 対象は既存GET /（books.index）。keywordはタイトルOR著者の部分一致、genreはジャンルID、sortはnewest・oldest・title・rating、pageは移動先ページとして扱う。
- 検索とジャンル条件をページ分割前に適用し、10件／ページを維持する。newestは既定の登録日時降順・同日時ID降順、oldestは登録日時昇順、titleはタイトル昇順、ratingは平均評価降順で未評価を末尾にする。
- GET条件を入力欄・選択状態・ページリンクへ引き継ぐ。条件変更時は1ページ目、リセットは条件なしとし、URL再読込で同じ条件を復元する。
- Webのgenreと既存APIのgenre_idを区別する。検索語の比較・上限、異常値・同値順はAQ回答後に設計へ反映して実装する。

### 対象外・維持する既存動作

- APIの検索契約や既定20件を変更しない。latestの互換受理や複数語分割などの追加仕様を独断で導入しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-14-01 | タイトルOR著者を括ってジャンル条件とAND結合し、絞り込みをページ分割前に適用する。 | 正常系 | AF-01 |
| T-14-02 | 4種類の並び替え・既定newest・newest同日時ID降順とrating未評価末尾を確認する。その他の同値順はAQ-09-02回答後に確定する（※仕様保留中）。 | 境界値 | AF-01・AQ-09-02 |
| T-14-03 | GET値のフォーム復元・ページリンクへの引き継ぎ、条件変更時のpage除去、リセットと再読込を確認する。 | 正常系 | AQ-01・02 |
| T-14-04 | 検索語の上限・空白・英字大小・全半角・%／_の比較をAQ-09-01回答後に検証する（※仕様保留中）。 | 境界値 | AQ-09-01 |
| T-14-05 | 不正型・不存在genre・許可外sort・不正page・範囲外ページの応答をAQ-09-02回答後に確定する（※仕様保留中）。 | 異常系 | AQ-09-02 |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## 未決事項・確認事項

AQ-09-01・02（※仕様保留中）：Web検索語の上限・比較方法、不正条件・ページの扱い、oldest／title／ratingの同値順と新規文言。newest・GET保持・10件単位は確定済み。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
