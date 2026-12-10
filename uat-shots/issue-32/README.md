# Issue #32 検証記録（2026-12-10）

単位15、AF-02・03、SC-02〜04、AC-15-01〜04、T-15-01〜08を対象に、Webの任意項目とGoogle Booksの入力補助を実装・検証した。APIのISBN・出版日必須は維持する。仕様回答・方式の根拠は[questions.md](../../docs/design/questions.md#issue-32の追加決定と接続方式)と担当設計書を参照する。

## 手動AC

Playwright MCPによるPC 1440×1000・モバイル390×844の確認。`http://127.0.0.1:18032/`の専用UAT環境で、専用一般利用者1人・ジャンル1件を画面から作成した。Google Booksの外部応答だけを一時routerのHttp::fakeへ置き換え、アプリのRequest・Controller・DB保存・Blade・JavaScriptは実処理を通した。画面内の取得は実Google Booksの成功を示さない。

| AC | 判定 | 観測した結果・証拠 |
|---|---|---|
| AC-15-01 | 満たす | PC・モバイル各2冊をISBN・出版日空欄、同じタイトル・著者で登録。別IDとなり、詳細で両項目が「未登録」。[PC 1](01_blank_pc.png)・[PC 2](02_blank_pc.png)・[モバイル1](10_blank_mobile.png)・[モバイル2](11_blank_mobile.png) |
| AC-15-02 | 満たす | ISBNと2020-01-02を通常更新で保存した後、両欄を空にして更新。詳細で未登録、編集再表示でも両欄空。現在日付にならない。[PC](03_cleared_edit_pc.png)・[モバイル](12_cleared_edit_mobile.png) |
| AC-15-03 | 満たす | 空フォームで完全な疑似応答を取得。タイトル・著者連結・ISBN・2024-02-29・説明テキスト・画像URLを補完し、選択ジャンルを維持。タイトルを手修正して登録し、詳細にも反映。[補完PC](04_lookup_pc.png)・[保存PC](05_lookup_saved_pc.png)・[補完モバイル](13_lookup_mobile.png)・[保存モバイル](14_lookup_saved_mobile.png) |
| AC-15-04 | 満たす | 404・429・通信失敗500で指定errorを表示し、入力とジャンルを維持。認証有効のまま手入力登録・更新が成功。[失敗PC](07_lookup_error_pc.png)・[更新PC](08_manual_updated_pc.png)・[登録PC](09_manual_created_pc.png)・[失敗モバイル](16_lookup_error_mobile.png)・[更新モバイル](17_manual_updated_mobile.png)・[登録モバイル](18_manual_created_mobile.png) |

## 追加の画面観点

- 年月だけの取得日付はnullとなり、編集前の2024-02-29を維持しながら他項目を補完した。[PC](06_partial_date_pc.png)・[モバイル](15_partial_date_mobile.png)。
- T-15-07：ブラウザ側で実際のISBN取得応答の返却だけを保留し、取得待ち中の手編集・登録ボタン有効・検索ボタン無効を確認。返却を再開すると手編集したタイトルを取得結果が上書きし、ジャンルは維持した。[待機PC](20_pending_pc.png)・[後着PC](21_late_response_pc.png)・[待機モバイル](22_pending_mobile.png)・[後着モバイル](23_late_response_mobile.png)。
- 同じ応答保留中に通常の登録ボタンを押し、送信時点のタイトル・著者と空欄ISBN／出版日を保存した。後着取得内容をDBへ自動保存しない。[保存前PC](24_save_while_pending_pc.png)・[保存後PC](25_pending_saved_pc.png)・[保存前モバイル](26_save_while_pending_mobile.png)・[保存後モバイル](27_pending_saved_mobile.png)。
- 全10冊を一覧の異なる詳細リンクでも照合した。[一覧](28_all_created_mobile.png)。モバイルのdocument.scrollWidthは375、innerWidthは390で横はみ出しなし。補完フォーム画像も目視確認した。
- モバイルの最初の手動更新では、PCで保存したISBNと補完ISBNが重なり、保存が入力エラーとなった。[重複エラー](19_duplicate_isbn_mobile.png)を確認後、ISBNを空欄に修正し、通信失敗後の通常更新を完了した。取得自体は既存ISBNでも成功し、保存だけが一意性を検証する。
- 中断から約4時間半後の再開でWebセッションが失効し、編集／登録フォームへの移動がloginへ誘導されたため、入力欄待機がタイムアウトした。画面を確認して通常ログインし、未確認だった操作を再実施した。これはISBN取得専用401の手動確認ではなく、401の内部検証は自動テストへ分ける。
- コンソール記録には意図して再現した404・429・500のresource errorと、既存認証フォームのautocomplete案内があった。これらを「コンソールエラー0」とは扱わない。想定外のJavaScript例外は確認されなかった。

## 自動テスト・静的レビュー

- 最終全件：**429 tests / 11,090 assertions、46.153秒、終了0**。変更PHP12ファイルのPint成功後の最終アプリ差分で実行した。
- 関連試験：97 tests / 2,634 assertions成功。新規BookIsbnTest・OptionalBookMigrationTestの30件と、既存の書籍管理・共通基盤の更新／回帰を含む。
- T-15-01：既存値・関連・ISBN一意索引保持、複数NULL、非NULL重複拒否、NULLがあるdownの事前中止と不変、NULLがないdownと再upを使い捨てDBで確認。
- T-15-02〜04：入力境界・更新自身除外、NULLの現在日付化防止、詳細・編集・公開Resource、API POST／PUTの省略・null・空文字422と拒否前後の保存値不変を確認。レビューで空配列の拒否ケースを復元した。
- T-15-05・06：Http::fakeと実通信禁止で、固定取得先・経路ISBN優先・キー送信・timeout3/10・先頭候補・著者・説明・画像優先順・完全／不完全日付・欠落・上限超過・不正JSON／構造・404／429／500・認証先行401／400を確認。外部の本文・秘密情報を返さず、取得前後のDB不変と失敗後の通常保存を確認。
- T-15-07・08：複数POST・本人認可・既知ISBN競合・ジャンル集合との原子保存・障害時取消しを回帰確認。取得待ち／後着は上記の画面観点で補完した。
- 親の差分レビューで、API必須の維持、WebだけのNULL正規化、ISBN経路に限定した401、経路入力のFormRequest検証、固定外部URL、障害分類、日付の存在確認、Migrationの既存値・制約保持を確認した。
- `git diff --check`成功。既存引き継ぎとBlade計37ファイルは比較用SHA-256と一致し、内容を変更していない。依存追加なし。

実行は既存laravel.testコンテナ内のPHP8.5／Laravel10.50.4と、専用MySQL8.4のDB testing。`APP_ENV=testing`、専用`APP_CONFIG_CACHE`、専用`DB_HOST`、`DB_DATABASE=testing`、空`DB_URL`／`DATABASE_URL`と専用の一時資格情報を外部環境で明示し、テストの子プロセスへ継承した。既存開発DB・共有testing DBは使わない。Sailは経由せず保護対象.envを直接・間接とも読まない。

再現用コマンドはホストの一時helper `sh /tmp/bookshelf-issue32-test.sh vendor/bin/phpunit`、全件ログは `/tmp/bookshelf-issue32-all.log`。helper内の接続は削除済みの今回専用DBを指すため、そのままの再実行はできない。Pintは同じ環境で変更PHP12ファイルを明示した。

## 実接続・未確認

- 実Google Booksへ、Laravelを起動しないGuzzle単体でISBN検索をキーなしで1回送信した。応答はHTTP429、reason=rateLimitExceeded。外部サービスへ疎通したが、実サービスでの取得成功・実キー有効性は未確認。
- APIキーの設定口はconfig/services.phpと.env.exampleへ追加済み。秘密値の取得・投入は行っていない。実運用にはキー設定と成功応答の追加確認が必要。
- 開発DBへのMigration適用は未実施。指定環境の隔離DBでのみ検証した。
- カバレッジは未測定。応用全体80%以上の横断確認は単位21で扱う。Sanctumは後続Issue #33の範囲。
- この検証記録作成時点ではコミット・push・PR作成・Issueクローズは未実施。

## 後片付け

全自動テスト後に専用DBの業務8表0件を確認してから画面UATを開始した。UAT後は確認用アカウントの通常画面から今回の10冊（ID1691〜1700）とジャンル1件を削除し、書籍・ジャンル・中間表0件を確認。[ジャンル削除後](29_cleanup_mobile.png)。最後に今回作成したID・emailを限定して確認用利用者だけを削除した。users・books・genres・book_genre・reviews・favorites・review_likes・notificationsはすべて0件で、開始時の保存値と一致する。採番値は巻き戻していない。

専用MySQL `bookshelf-issue32-mysql`とUAT `bookshelf-issue32-uat`は停止し、--rmによりコンテナ・tmpfs上の一時DB／storage／セッションが削除された。既存3サービスと開発DBは維持した。画面確認用router等はGit管理外の一時ファイルで、アプリへ組み込んでいない。


## レビュー後の修正・テスト補強（2026-12-11）

先の静的レビューとテスト内容レビューの指摘に対応した。業務仕様の変更ではなく、既存の障害分類に合わせた修正と検出力の補強である。実装前にbehavior.mdへJSONの型判定、test_case.mdへ補強観点を追記した。

- 実装修正はBookIsbnControllerのみ。連想配列への変換で同じになるJSONの空配列と空オブジェクトを、生の応答構造で区別する。`items:{}`・`volumeInfo:[]`は500、正当な空結果は404、`volumeInfo:{}`は項目欠落の成功として扱う。不正構造によって既存のフォーム入力が空欄へ上書きされる問題を解消した。
- BookIsbnTestではISBN・出版日の片側だけを省略／空文字／nullにしたPOST・PUT計12通りを追加し、もう片側・全書籍列・所有者・日時・ジャンル集合・対象外データを照合する。
- 取得成功／失敗・認証／入力拒否・API422・他者拒否・原子保存の検証には、関連・無関係の2組を作り、users・books・genres・book_genre・reviews・favorites・review_likes・notificationsの8表がすべて非空であることを確認して全行全列を比較する。空表だけの不変比較を避ける。
- 不完全・欠落日付の応答には実際のタイトル・著者・説明・画像を入れ、日付だけがnullになることを検証する。JSON構造境界は文字列のraw fixtureで判定する。

### 自動検証

- 最新全件：**449 tests / 11,560 assertions、98.982秒、終了0**。この記録の初回429件は過去の結果として保持する。
- 補強対象BookIsbnTest：**49 tests / 830 assertions成功**。変更PHP2ファイルのPint、`git diff --check`成功。
- 実行環境はPHP8.5／Laravel10.50.4、専用MySQL8.4のtesting。外部環境と子プロセスでAPP_ENV=testing・専用設定キャッシュ・専用DB接続・空DB_URL／DATABASE_URLを維持し、保護対象.envを読まない。開発DB・共有testingは使用していない。
- 全件コマンド：`sh /tmp/bookshelf-issue32-strength-test.sh vendor/bin/phpunit`、ログ：`/tmp/bookshelf-issue32-strength-all.log`。専用DBは後片付け済みのため、そのままの再実行はできない。

隔離コピーへ誤実装を1種類ずつ注入し、起動失敗ではなく補強したテストのアサーションで検出した。Reflectionで8クラスの実ファイルが隔離先を参照することを確認し、元の作業ツリーへ誤実装を反映していない。

| 注入した誤実装 | 検出結果 |
|---|---|
| 出版日NULLの際にISBNも消去 | 12件中6件失敗 |
| ISBN NULLの際にジャンル同期を省略 | 12件中6件失敗 |
| ISBN取得時にレビューを誤削除 | 1件中1件失敗。reviewsと連動するreview_likesの消失を検出 |
| 不完全日付の際にタイトル・著者も消去 | 9件中8件失敗 |
| 修正前のJSON構造判定へ戻す | 7件中3件失敗。itemsの誤404とvolumeInfoの誤200を検出 |

正常対照・正常復帰はともに49件／830 assertions成功。検証後にホストとLaravelコンテナ内の隔離コピーを削除し、不在を確認した。ログは`/tmp/bookshelf-issue32-mutation-{normal,date-clears-isbn,skip-genres,delete-reviews,partial-clears-text,old-structure,restored}.log`、コマンドと終了結果は`/tmp/bookshelf-issue32-mutation-commands.jsonl`。

### 修正箇所の画面再確認

Playwright MCPでPC1440×1000・モバイル390×844を確認した。アプリ本体とBlade／JavaScriptを実行し、Google Books境界だけをGit管理外の一時routerで固定応答へ置き換えた。保存処理は今回変更していないため、初回のAC-15-01〜04の全操作は繰り返さず、修正した取得応答と入力保持に絞った。実Google Books成功の確認ではない。

| AC・追加観点 | 判定 | 観測した根拠・証拠 |
|---|---|---|
| AC-15-04関連／不正volumeInfo配列 | 満たす | 500の指定エラー。入力6項目・ジャンル選択が変化せず、検索ボタンが再び有効。[PC](30_invalid_info_pc.png)・[モバイル](35_invalid_info_mobile.png) |
| AC-15-04関連／不正itemsオブジェクト | 満たす | 404ではなく500の指定エラー。入力6項目・ジャンル維持。[PC](31_invalid_items_pc.png)・[モバイル](36_invalid_items_mobile.png) |
| AC-15-04関連／正当な該当なし | 満たす | 404の指定文言。入力6項目・ジャンル維持。[PC](32_empty_result_pc.png)・[モバイル](37_empty_result_mobile.png) |
| AC-15-03関連／正当な空volumeInfoオブジェクト | 満たす | 200。タイトル・著者・説明・画像は空欄、ISBNは検索値、出版日2020-01-02とジャンルは維持。[PC](33_empty_object_pc.png)・[モバイル](38_empty_object_mobile.png) |
| AC-15-03関連／通常の完全応答 | 満たす | 200。タイトル・著者連結・ISBN・2024-02-29・HTML除去後説明・画像URLを補完し、ジャンル維持。[PC](34_valid_result_pc.png)・[モバイル](39_valid_result_mobile.png) |

取得10操作の前後で業務8表の全保存値が一致した。想定した500×4・404×2のresource errorを記録した。最初の会員登録後の待機で遷移先を/booksと誤指定してタイムアウトしたが、スナップショットで正常な一覧（/）と認証済みを確認してから、残りの操作を実施した。

専用一般利用者とジャンル1件を画面から作成し、書籍は保存していない。ジャンルは通常画面から削除した。[削除後](40_review_cleanup_mobile.png)。利用者の最終限定削除は照合条件が一致せず未実施で、UAT終了後の業務8表COUNT0の再確認はできていない。その後、今回専用UAT・MySQLコンテナを停止し、--rmでtmpfs上のDB・利用者・セッションを削除した。自動検証からUATへの引き渡し時点では8表0件を確認済み。既存3サービスは維持し、開発DBへ書き込んでいない。

修正前に記録したPHP・テスト・Blade・引き継ぎのSHA-256比較では、今回変更したPHPはBookIsbnControllerとBookIsbnTestの2ファイルだけで、Bladeと既存引き継ぎの内容は維持した。設計書・Issue本文控え・本記録を同期する。実キー有効性・実Google Books成功・開発DBへのMigration・カバレッジは引き続き未確認。コミット・push・PR作成・Issueクローズは行っていない。
