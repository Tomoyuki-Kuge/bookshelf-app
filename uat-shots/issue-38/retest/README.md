# Issue #38 補強後の全件・coverage・UAT再実行（2026-12-21）

PR #47の実装コミット `9ae8f87dba02a10482c7892a2fd9fe14e6d56e30` を対象に、ユーザー依頼で再実行した。製品コード・テストコード・Blade・Migrationは変更していない。過去の571件と補強時36件とは別の実行結果である。

## 全件自動検証

PHP8.5.12／Laravel10.50.4／MySQL8.4.13、PCOV1.0.12。**577テスト・18,775アサーション成功、終了0、62.900秒**。[全件出力](full-suite-result.txt)・[JUnit](junit.xml)を参照する。変更PHP7ファイルの[Pint確認](pint.txt)も終了0。

app行カバレッジは **792/805行＝98.39%**、メソッド160/169＝94.67%、クラス52/59＝88.14%。[coverage Text](coverage.txt)・[Clover XML](coverage.xml)。phpunit.xmlのapp対象を主PHPUnitプロセスで計測し、競合子プロセス・独立HTTPのcoverageは未統合。未到達13行を実行済みとは扱わない。

元.envを含めず、app・bootstrap（cache除外）・config・database・lang・public・resources・routes・testsと明示したルートファイルをコピーし、既存vendorだけを追加した。既存laravel.testコンテナ内の専用コピーと、新規MySQL `bookshelf-issue38-retest-mysql` のtestingで通常Migrationを使った。既存開発DB・共有testing DBは使用していない。子プロセスも同じ隔離ソースと専用DBを継承する。

実行ラッパーは `/tmp/bookshelf-issue38-retest.sh`。その内側で次を実行した。出力ファイルは本ディレクトリへコピー済み。専用環境削除後はラッパー単体で再実行できない。

```sh
vendor/bin/phpunit --coverage-clover=/tmp/bookshelf-issue38-retest-coverage.xml --coverage-text=/tmp/bookshelf-issue38-retest-coverage.txt --log-junit=/tmp/bookshelf-issue38-retest-junit.xml
```

## 手動UAT

playwright-uatスキルを使用し、PC1440×1000・モバイル390×844、初期アカウント山田太郎で確認した。専用Webコンテナ `bookshelf-issue38-reuat`（127.0.0.1:18038）と別の専用MySQL `bookshelf-issue38-reuat-mysql` のtestingを使用。空の10表を確認して実DatabaseSeederを一度だけ実行し、業務日2026-12-21の指定6計画を投入した。[投入manifest](fixture-manifest.json)。自動テストとはDBを分けた。

バッチ前のPC一覧を確認後、期日経過in_progressのリーダブルコードを選び、期日2026-12-24で重複登録を試した。その後、Carbonで2026-12-21 20:00 Asia/Tokyoへ固定して実Commandを実行し、終了0・3種各1通知、失効対象1計画だけの状態変化、対象外8表の保存値不変を照合した。[Command結果](batch-result.json)。実時間の定期起動ではない。

| AC | 判定 | 画面の観測結果・証拠 |
|---|---|---|
| AC-21-01 | 満たす（時刻固定Commandの結果） | 3日前・当日・3日後の通知、各書名・期日・未読表示を本人の[PC一覧](05_notifications_pc.png)・[モバイル一覧](04_notifications_mobile.png)で再確認。PCナビの未読件数3を確認。実時間20:00の定期起動は未確認 |
| AC-21-02 | 一部確認・全体は未確認 | [バッチ前PC](01_before_batch_pc.png)と[後PC](07_after_batch_pc.png)で当日期日「人を動かす」は進行中、過去期日「リーダブルコード」は期限切れへ変化、過去期日「坊っちゃん」は完了のままを確認。[モバイル前](03_before_batch_mobile.png)・[後](08_after_batch_mobile.png)は既存の状態・操作列の右側切れが残る。重複登録は登録操作後に画面変化がなく、正式エラーを確認できていない |
| AC-21-03 | 未確認（エラー） | PCで「吾輩は猫である」の既読ボタンを押したが、成功文言「通知を既読にしました。」待機が10秒でタイムアウト。[直後画面](06_read_result_pc.png)・[snapshot](06_read_result_pc.yml)。未読表示・ナビ件数3のままで、既読成功の確認にはしない。該当観点は中断し、モバイルでの既読操作は未実施 |

## 操作上の制約と中間エラー

ログインと直接URLへの移動・フォーム入力は成功したが、新規計画作成リンクや登録・既読ボタンのクリック後に画面変化がない操作があった。[全リクエスト記録](browser-requests-all.txt)にはログインPOSTの302と後続画面GETの200があるが、計画作成／既読POSTは観測していない。static:falseの[限定記録](browser-requests.txt)は通常画面GETも除外するため、POST未観測の照合にはstatic:trueの全記録を使った。[既読画面console](console-errors.txt)はエラー0。製品障害やPlaywright自体の原因とは断定しない。

重複登録の入力はcheckValidity()=true、選択book_id=3・target_date=2026-12-24。[入力検証の読取り](duplicate-validity.json)と[直後画面](02_duplicate_result_pc.png)・[snapshot](02_duplicate_result_pc.yml)。待機時に正式文言「この書籍は既に進行中の読書計画が存在します。」を別の言い回しと取り違えたため、その待機のタイムアウト単独を判定根拠にしない。取得画面に正式エラーがなく、該当POST未観測・保存値不変であるため未確認を維持した。タイムアウト後の再送・DOMからの強制送信や直接HTTPによる代替合格は行っていない。

専用Web環境の初回起動はSailイメージのentrypointへの引数で失敗した。PHPをentrypointに明示した後も、routerの作業ディレクトリが/appだったため最初のlogin GETが500になった。専用コンテナだけを/app/public起点・絶対routerパスで作り直し、同じPlaywrightでlogin GET200とログインを確認してUATを開始した。DBはそのまま専用で維持し、Seederは重ねて実行していない。製品コード・Docker/Compose設定や既存コンテナは変更していない。

## 保存値照合・後片付け・残件

バッチ後から画面UAT終了まで10表の全保存値が不変で、既読ボタン操作によるread_atの更新や重複計画の追加はなかった。[UAT照合・限定削除後の10表0件](uat-cleanup.json)。投入manifestのID＋email／ISBNを照合し、今回投入した利用者・通知・ジャンルだけを削除した。自動テスト専用DBも[10表0件](test-db-counts.txt)を確認した。

実行後の隔離テストコピーと共有ツリーのapp・tests全106 PHP、UATコピーと共有ツリーのapp全66 PHPの[SHA一致](source-hashes.json)を確認した。専用環境の削除結果は[後片付け記録](environment-cleanup.json)を参照する。

AC-21-01のみ確認済み、02・03は未完了を維持する。実時間20:00の定期起動、先行単位のモバイル表示等、開発DB適用、実Google Books取得・実運用トークン等は再実行対象外で、過去の未確認を変更しない。全件テスト・coverage・UATの再実行は完了したが、UAT未確認が解消したとは扱わない。
