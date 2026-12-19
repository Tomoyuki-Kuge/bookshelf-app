## 概要と背景

応用の着手順8/9・実装単位20。S9行11〜13に従い、書籍所有者とレビューをランダム化し、指定の読書計画6件を投入する。前提は[#35](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/35)、通知生成・日次結合は#38。

2026-12-19に現行QAへ本文を同期し、ユーザーの対象限定修正依頼・設計補足依頼と、その後の「では実装お願いします」により補足済み計画・方式を採用して残りを実装した。

### 現在の進捗

- `issue-37-advanced-seeders`のローカル変更として実装・自動検証済み。未コミット・未pushで、mainへの文書リンクは今回の未公開差分を反映済みではない。Issueはopenを維持する。
- BookSeederは全利用者から新規所有者をランダム選択。ISBNのfirstOrCreate・既存値と所有者保持・指定ジャンルsyncを維持する。
- ReviewSeederは指定11冊それぞれ2〜4件、指定5利用者から本ごとに重複なしで選出、評価1〜5と指定評価別14コメントでcreateする。初回総数は22〜44件で固定32件ではない。
- ReviewSeederが実際に作成したIDだけをDatabaseSeeder内のローカル変数からReviewLikeSeederへ渡す。ID一覧以外の全件再検索や固定本文照合は行わず、通常投稿・前回投入レビュー・既存いいねは変更しない。投稿者以外の指定利用者順から対象位置%4人をsyncWithoutDetachingする。対象未指定の単独Like実行は書き込み前に依存不足として拒否する。
- ReadingPlanSeederは山田・鈴木のemailと指定先頭6冊のISBNを全件検査し、開始時のTokyo基準日から指定6件をcreateする。期日はdateのまま、完了日時は日本時間D−5日00:00をUTC保存。主キーを固定しない。
- 再実行はレビュー22〜44件・計画6件を追加。既存データの削除・初回件数への復元を加えず、全体／個別transactionと書き込み前の依存検査を維持する。既存6Seederの後にReadingPlanを実行する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の単位20と同期。PC／モバイルの確認範囲を分ける。

- [x] AC-20-01: 応用初期データの初回投入後に書籍一覧・詳細を開くと、指定11冊の書籍情報と、各書籍2〜4件のレビューが表示される。
- [ ] AC-20-02: 山田太郎で計画一覧を開くと、基準日から3日後・当日・3日前・7日後の進行中4件と、期日10日前・完了日5日前の完了1件が、それぞれ別の書籍として表示される。
- [ ] AC-20-03: 鈴木花子で計画一覧を開くと期日5日後の進行中1件が表示され、山田太郎からその計画の編集URLへ直接アクセスすると403で拒否される。

確認方法・残件: Asia/Tokyo基準の初回投入を隔離した検証環境で確認し、DBを破棄しない。日次処理前のD−3進行中はバッチ用初期状態。再実行は追加・初回件数復元なしという[確定運用](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/README.md#要件定義書外の決定事項)をT-20-06で確認する。

2026-12-19のPC／モバイルUATでAC-20-01を確認。AC-20-02・03はPCで確認済みだが、モバイル計画表の完了日・状態列等の右側切れを維持する。03のモバイル403は追加アカウント表示待ちのタイムアウトにより未確認（エラー）。02・03のチェックは未完了を維持し、[検証記録](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-37/README.md)で範囲を区別する。

テスト観点: [単位20](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)（T-20-01〜T-20-07）。

## 自動テスト・検証

補強前は変更PHP7ファイルのPint後、全 **540テスト・17,558アサーション成功、終了0、72.787秒**。PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13の専用testingと、保護対象.envを含まない独立vendorコピーを使用した。先行した対象限定修正の530件や中間538／539件とは区別する。

[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT-20-01〜07を検証した。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-20-01 | 新規Book所有者は準備利用者から選び、指定11冊の他の値・自然キー・ジャンル同期と既存値保持を維持する。 | 正常系 | features.md |
| T-20-02 | 各本2〜4レビュー・評価1〜5・実行内投稿者重複なし・評価別コメント。固定32件・毎回全評価出現を期待しない。 | 境界値 | features.md |
| T-20-03 | 6計画の利用者・別書籍・相対期日・状態・完了日時をAsia/Tokyoのtoday基準とUTC保存で照合する。 | 境界値 | features.md・data.md |
| T-20-04 | Favorite各利用者3〜5冊、ReviewSeederが今回作成し明示IDで渡したレビューだけへのLike0〜3人、本人除外・組の重複なし、通常投稿・過去投入分の保存値保持を照合する。 | 正常系 | features.md |
| T-20-05 | 依存不足・途中失敗時に全体／個別の書込みが取り消され、依存先より先にReadingPlanを実行しない。 | 異常系 | features.md・behavior.md |
| T-20-06 | 既存Book値・所有者保持とDB非破棄を確認。再実行でレビュー・計画が追加され、初回件数へ戻す処理や事前削除がないことを照合する。初回件数確認には新しい隔離DBを使う。 | 境界値 | features.md・AQ-09-19 |
| T-20-07 | 過去期日in_progressはバッチ用シードで通常入力許可の根拠にしない。集計分布・同点は独立固定データで確認する。 | 正常系 | features.md |

通常投稿が今回のサンプルとID以外の全保存値で一致し、実サンプルより先にIDを消費する場合でも対象外であることを確認した。可変2件を逆順で渡した場合、同一対象の再送、過去投入分・既存いいね・既存Book値と所有者の保持、再実行での追加、依存不足時SQL書込0、SQL実行後の途中障害取消と対象持ち越し防止、Tokyo／UTCの暦日差・年越し・実行中の日付変更・自然キー非固定を検証した。

### テスト内容レビュー後の補強（2026-12-19・ユーザー承認）

抽選を子プロセス内だけで制御し、先頭以外の所有者・投稿者、各本2／4件、評価1／5が保存へ反映されることを確認する。再投入・Like再送等では時計を進め、既存行の日時を含む全保存値を比較する。既存通知・トークンを実際に投入し、非空の確認と再投入後の全保存値比較を加えた。

変更テストPHP2ファイルのPint後、最終全 **541テスト・17,715アサーション成功、終了0、73.626秒**。対象SeederTest37件も成功した。固定所有者・件数・評価・投稿者、既存日時上書き、通知全削除、トークン全削除の隔離7変異をすべて対応アサーションで検出し、各復元後の対象テストも成功した。共有／隔離184ファイルのSHA一致と専用10表0件を確認した。

今回の業務仕様・Seeder実装は変更していないためUATは再実施していない。[補強結果](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-37/README.md#テスト内容レビュー後の補強2026-12-19ユーザー承認)を参照する。以下のモバイル表示制約・403未確認・#38残件を維持する。

## 手動UATと残件

- PC1440×1000でAC-20-01〜03を確認。モバイル390×844では01を確認し、02・03の計画表の右側列切れを維持する。03のモバイル403はアカウント表示待ちのタイムアウトで未確認（エラー）。PCの成功をモバイルへ転用しない。
- 実DatabaseSeederの初回投入を別専用DBで実行。D=日本時間2026-12-19、今回の抽選結果は11冊・32レビュー・6計画（32は固定仕様ではない）。一覧全2ページと全11詳細のPC／モバイル証拠、山田5計画・鈴木1計画・PC403を保存した。
- UAT前後で10表の全保存値が一致。利用者ID＋email・書籍ID＋ISBNを照合して今回投入分だけを削除し、専用10表0件を確認した。自動／UATの専用コンテナ・匿名ボリューム・隔離実行コピーは後片付け済み。既存3サービス・開発DB・共有testing DBを維持した。
- [検証記録と画面証拠](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-37/README.md)はローカル未公開。Blade・参照資料・既存引き継ぎの保護73ファイルは開始時と一致。依存パッケージ・Migration・画面・ルートは変更していない。
- #38の通知生成・日次失効との結合／競合、応用全体カバレッジ、実定期起動は今回未実施。開発DBへのMigration・Seeder投入も未実施。

## 設計・対象外

正本は[features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)の初期データと今回Like対象範囲、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)のIssue #37方式補足、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、承認履歴は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。AQ-09-19・20とAQ-05-01・07は回答済みであり、AQ-09-18の計画物理方式も#35で実装済み。古い回答待ち表記を採用しない。

既存DBの初期化・初回件数への復元、reviewsの利用者／書籍UNIQUE、全5評価出現保証、通知自体の初期投入は追加しない。既知のモバイル表示制約はBlade変更なしに修正しない。コミット・push・PR作成・Issueクローズは行っていない。
