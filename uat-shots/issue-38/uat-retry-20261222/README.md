# Issue #38 UAT再試行（2026-12-22）

ユーザーのplaywright-uat再実行依頼により、PR #47のコミット `0dcb23fe8523d28a5373723f2ba684fba8df277b` の製品コードで確認した。製品・テスト・Blade・Migration・設定は変更していない。自動テストやcoverageの再測定は今回実施していない。

## 環境と手順

前回のPlaywrightブラウザーを閉じ、新しいセッションで開始した。元.envを含めない明示対象の隔離ソース・vendorと、専用Web `bookshelf-issue38-uat-retry`（127.0.0.1:18039）、専用MySQL8.4 `bookshelf-issue38-uat-retry-mysql` のtestingを使用。空の10表へ通常Migrationと実DatabaseSeederを一度適用し、日付を2026-12-22として指定6計画を準備した。[投入manifest](fixture-manifest.json)。アカウントは山田太郎、実IDはmanifestと画面の関係から確認した。

PC1440×1000でログインし、バッチ前の一覧を確認。過去期日でも進行中のリーダブルコードを選び、期日2026-12-25で登録を試した。その後、モバイル390×844の一覧を保存し、Carbonで2026-12-22 20:00 Asia/Tokyoへ固定した実Commandを実行した。終了0、失効対象の1計画だけがexpiredへ変わり、3種各1通知を保存し、対象外8表は不変。[Command結果](batch-result.json)。実時間の定期起動は確認していない。Webの時計は固定していないため、通知作成日時の相対表示は「10 hours from now」だった。

## 受け入れ条件

| AC | 判定 | 観測結果・証拠 |
|---|---|---|
| AC-21-01 | 満たす（時刻固定Commandの結果） | [PC](05_notifications_pc.png)・[モバイル](04_notifications_mobile.png)で本人宛て3日前／当日／3日後の通知と書名・期日・未読表示を確認。PCナビ未読3を確認。実時間20:00の定期起動は未確認 |
| AC-21-02 | 一部確認・全体は未確認 | [バッチ前PC](01_before_batch_pc.png)と[後PC](07_after_batch_pc.png)で当日期日の人を動かすは進行中、過去期日のリーダブルコードは期限切れ、坊っちゃんは完了のままを確認。重複登録は[登録後画面](02_duplicate_pc.png)・[snapshot](02_duplicate_pc.yml)で正式エラーを確認できず未確認。[モバイル前](03_before_batch_mobile.png)・[後](08_after_batch_mobile.png)は既存の状態・操作列の右側切れが残る |
| AC-21-03 | 未確認（エラー） | PCの吾輩は猫であるの既読ボタン操作後、正式成功文言待機が10秒でタイムアウト。[直後画面](06_read_result_pc.png)・[snapshot](06_read_result_pc.yml)。未読3・未読表示のままで、成功とは判定しない。モバイルの既読操作は未実施 |

## 操作の観測と限界

重複登録は正式文言「この書籍は既に進行中の読書計画が存在します。」、既読は「通知を既読にしました。」を各10秒待機したが、いずれもタイムアウトした。該当箇所はスキルの指示に従い中断した。クリックの再送・DOMからの強制送信・直接HTTPでの代替合格は行っていない。[全リクエスト](browser-requests.txt)はログインPOSTの302と画面GETの200を記録しているが、計画作成・既読POSTは観測していない。[既読画面console](console-errors.txt)のエラーは0。製品と操作ツールのどちらが原因かは切り分けていない。

新規セッションでも前回と同じ操作上の制約が再現したため、ACのチェック状態は変更しない。PCの重複拒否・既読成功を確認済みとは扱わず、モバイル表の表示制約も維持する。

## 保存値・後片付け

バッチ後からUAT終了まで10表の全保存値は不変で、重複計画の追加・read_atの更新はなかった。今回投入した利用者・通知・ジャンルだけをmanifestのID＋email／ISBN等で照合して削除し、[専用10表0件](cleanup.json)を確認した。専用コンテナと匿名volume、隔離ソースを削除し、[既存3サービスの維持](environment-cleanup.json)を確認した。UATのapp全66 PHPと共有ツリーの[SHA一致](app-hashes.json)も確認した。元.env・既存開発DB・共有testing DBは使用していない。
