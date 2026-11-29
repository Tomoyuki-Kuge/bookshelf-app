## 概要と背景

資料指定の書籍所有者・レビューのランダム化と6計画を投入し、固定32レビューに依存するいいねの対応を見直す。

- 応用の着手順: 8 / 9（実装単位20。基本1〜12は履歴として保持）
- 対象: S9行11〜13、AF-05〜07の確認データ
- 現状（2026-11-29のローカル確認）: BookSeederはUser::first()、ReviewSeederは固定32件、ReviewLikeSeeder／SeedReferencesは固定レビュー照合に依存する。ReadingPlanSeederはない。
- 実装の前提: [#35](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/35)（応用6／実装単位18）
- 確認時期・データ準備: 初回投入は既存データを破棄しない隔離した検証用DBで確認する。日次処理は不要で、D-3進行中がそのまま残る初期状態を確認する。Seeder実行を本Issue作成時に行うものではない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位20へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-20-01: 応用初期データの初回投入後に書籍一覧・詳細を開くと、指定11冊の書籍情報と、各書籍2〜4件のレビューが表示される。
- [ ] AC-20-02: 山田太郎で計画一覧を開くと、基準日から3日後・当日・3日前・7日後の進行中4件と、期日10日前・完了日5日前の完了1件が、それぞれ別の書籍として表示される。
- [ ] AC-20-03: 鈴木花子で計画一覧を開くと期日5日後の進行中1件が表示され、山田太郎からその計画の編集URLへ直接アクセスすると403で拒否される。

確認時期: 初回投入は既存データを破棄しない隔離した検証用DBで確認する。日次処理は不要で、D-3進行中がそのまま残る初期状態を確認する。Seeder実行を本Issue作成時に行うものではない。

## スコープの切り分け

### 今回の実装範囲

- BookSeederの新規書籍所有者を準備したusersのrandomへ変更する。指定11冊の他の項目・ISBNキーのfirstOrCreate・ジャンルsyncを維持する。
- ReviewSeederは11冊それぞれrand(2,4)件をcreateし、各本でusersから重複なし抽出、整数1〜5と指定評価別コメント14候補を使う。初回32件固定をやめる。
- ReadingPlanSeederで別々の6書籍に、山田太郎のD+3・D・D-3・D+7の進行中とD-10の完了（completed_atはD-5）、鈴木花子のD+5の進行中をcreateする。DはCarbon::today()基準で固定IDを強制しない。
- Favoriteは各利用者3〜5冊、ReviewLikeは各レビュー0〜3人・投稿者本人除外・syncWithoutDetachingを維持し、ランダムレビューに対応する参照へ見直す。
- User→Genre→Book→Review→Favorite→ReviewLikeの依存を維持し、ReadingPlanはUser・Bookの後に呼ぶ。全体・個別の途中失敗取消と依存検査を維持し、応用の再実行・既存値扱いはAQ回答後に確定する。

### 対象外・維持する既存動作

- 既存DB初期化、初回件数へ戻す削除、reviewsの利用者・書籍UNIQUE、全5評価の出現保証、通知自体の初期投入を追加しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-20-01 | 新規Bookの登録者が準備済み利用者から選ばれ、指定11冊の他の値・自然キー・ジャンル同期条件を維持する。既存所有者の扱いはAQ-09-19回答後に確定する（※仕様保留中）。 | 正常系 | S9・AQ-09-19 |
| T-20-02 | 各本2〜4レビュー・評価1〜5・実行内の投稿者重複なし・評価別指定コメントを範囲で照合し、固定32件や全評価出現を期待しない。 | 境界値 | S9・features.md |
| T-20-03 | 6計画の利用者・各別書籍・相対期日・状態・完了日時を照合する。基準タイムゾーンとUTC変換はAQ-05回答後に確定する（※仕様保留中）。 | 境界値 | S9・AQ-05-01・07 |
| T-20-04 | Favoriteの各利用者3〜5冊、ReviewLikeの各レビュー0〜3人と本人除外・組の重複なしを確認する。新しい照合方法は回答後に確定する（※仕様保留中）。 | 正常系 | S9・AQ-09-20 |
| T-20-05 | 依存先不足・途中失敗で全体／個別の書き込みが取り消されることを確認し、ReadingPlanの呼出位置を依存条件内に置く。 | 異常系 | features.md・behavior.md |
| T-20-06 | 再実行・既存値保持・固定ID非依存の詳細をAQ-09-19・20回答後に検証し、既存データを破棄しない（※仕様保留中）。 | 境界値 | AQ-09-19・20 |
| T-20-07 | 指定の過去期日in_progressを通常フォームの過去日許可の根拠にせず、集計・境界は別の固定データでも確認する。 | 正常系 | features.md・AQ-09-20 |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

既存の基本業務表と応用6のreading_plansへ投入する。初回確認と再実行後の累計を分け、既存DBの初期化をしない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

AQ-09-19・20、AQ-05-01・07、AQ-09-18（※仕様保留中）：再実行・既存値保持・参照取得、ランダムレビューといいねの照合、基準日とUTC日時、計画物理詳細。指定6件・ランダム化条件・コメント候補は資料の確定条件。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
