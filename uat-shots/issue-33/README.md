# Issue #33 検証記録（2026-12-12）

単位16・AF-04・AP01〜05・AC-16-01／02・T-16-01〜08を対象に、Sanctum 3.3.3によるBearer限定認証と所有者制限を実装・確認した。方式採用・実装承認の根拠は[questions.md](../../docs/design/questions.md#issue-33の方式補足2026-12-12)。QA確定仕様と開発側の方式決定を区別する。

## 変更とレビュー

- GET一覧・詳細を公開のまま維持し、POST・PUT・DELETEへauth:sanctumを適用。sanctum.guardを空配列、providerをusersとし、Cookieだけ・Cookie＋無効Bearerを拒否する。SPA用ミドルウェアと自動CSRF Cookie経路は有効にしない。
- PUT・DELETEは入口のBookPolicyとトランザクション内の再取得後に現在所有者を認可する。POST・PUTの送信user_idを完全に無視し、認証利用者へ所有者を固定する。APIのISBN・出版日必須、既存Resource・201／200／204本文なしを維持する。
- 主体→トークン→書籍→ジャンルID順のロックと再確認を実装。先行主体削除・失効401／対象削除404／所有者変更403、既知ISBN重複とジャンル消失422、想定外障害500と全体取消を確認した。
- 期限再確認は主体・トークン共有ロック後、書籍更新ロック取得前。作成から43,200分ちょうどで無効となる。再確認後の時刻経過は保存完了を許す。
- 標準トークンMigrationをプロジェクト側で管理し、パッケージのMigration自動読込を無効化。composer.lockの差分はSanctum追加のみで、既存依存・開発依存の更新／削除はない。
- 親の差分レビューを受け、未指定・実在別人のuser_id、Cookie主体の書籍を別人Bearerで拒否する方向、DELETE再確認、物理定義・再migrate保持を補強した。日本語冒頭DocBlock、設定、許可項目だけの保存、例外応答を確認した。

## 自動検証

- 初回実装時の全件：**477 tests / 11,971 assertions、86.315秒、終了0**。その後の補強結果は末尾に分けて記録する。
- 変更PHP15ファイルだけのPint成功後に実行。共有作業ツリーと隔離実行コピーの15ファイルSHA-256一致を確認した。
- ReflectionClassでAPI BookController・User・SanctumBookOwnershipTestの実ファイルが隔離コピー配下であることを確認した。
- 新規SanctumBookOwnershipTestの31件と既存API・Web回帰を含む。追加途中の実行結果を最終件数へ加算しない。

| T | 主な検証・根拠 |
|---|---|
| T-16-01 | PublicBooksApiTest・BasicWorkflowTest、公開GET／201／200／204本文なし・Resource・検索・ページ |
| T-16-02 | SanctumBookOwnershipTest::test_invalid_bearer_never_writes、全書き込みでBearerなし・不正・期限切れ・失効・Cookieのみ・Cookie＋無効Bearerの401と厳密JSON、業務8表不変 |
| T-16-03・04 | test_bearer_controls_policy_and_saved_owner、未指定・別人・不存在・null・不正型のuser_id無視、別人Cookie共存、Auth::id()・保存所有者一致、Cookie本人の書籍に別人Bearerで403、主体以外のユーザー参照ロックなし |
| T-16-05 | test_public_reads_and_error_priority・test_rechecks_after_validation、PUT／DELETEの入口・再取得後の現在所有者確認、拒否後の業務保存値不変 |
| T-16-06 | 400→401→404→403→422、未知経路・405のAllow保持、30日期限直前／ちょうど／直後、保存前・再確認後の期限到達、標準表の物理定義・再migrate保持、個別発行・更新・失効 |
| T-16-07 | PublicBooksApiConcurrencyTestで先行変更7ケース（更新・書籍削除・ISBN・ジャンル・主体削除・トークン失効・所有者変更）と保存側先行4ケース（利用者・ジャンル・トークン・書籍の削除待機）を独立プロセスとSQL待機同期で実並行確認。PUT／DELETEの模擬再確認とDB障害取消も別に検証 |
| T-16-08 | BookIsbnTest・BasicWorkflowTest等でWeb任意／API必須、公開NULL型、既存Web認証・所有者制限を回帰確認 |

拒否時は非空の業務8表（users・books・genres・book_genre・reviews・favorites・review_likes・notifications）の全列比較を含む。トークンのlast_used_at更新は業務保存と区別する。競合の前提変更後は比較基準を取り直す。

最終全件コマンドは`sh /tmp/bookshelf-issue33-test.sh vendor/bin/phpunit`。PHP 8.5／Laravel 10.50.4／MySQL 8.4、専用MySQLのtesting DBを使用した。保護対象.envを含まない隔離コピー、APP_ENV=testing、専用APP_CONFIG_CACHE、専用接続、空DB_URL／DATABASE_URLを外部環境で固定し、子プロセスにも継承した。Sailは経由せず、開発DB・共有testing DBを使用しない。隔離環境は検証終了後に後片付けしたため、helperだけでの再実行はできない。

トークン管理の独立スクリプト`/tmp/bookshelf-issue33-management.php`も公開testing設定で成功。発行・更新・個別失効後の応答201→201→401→201→201（新・無関係トークンが有効）を照合し、平文を出力せずfixtureをrollbackした。実運用のトークン発行・受渡しは行っていない。共有vendorも同一lockからcomposer install --no-scriptsで同期し、保護対象.envを読まないtesting環境でpackage:discoverとクラス／guardの登録を確認した。依存同期後のPHP15ファイルは最終テスト時ハッシュと一致する。

## 画面UAT

Playwright MCPで専用URL `http://127.0.0.1:18033/`、PC1440×1000・モバイル390×844を確認した。専用testingの空状態から、Factoryで利用者2人・書籍／ジャンル／レビュー各1件と関連を用意し、認証Cookieがない状態からGETを開いた。外部API置換や業務処理の差替えは行っていない。

| AC | 判定 | 観測した根拠・証拠 |
|---|---|---|
| AC-16-01 | 満たす | 未ログインの一覧GETでdata・links・meta、用意した書籍1件・レビュー件数1・平均4を確認。[PC](01_public_index_pc.png)・[モバイル](03_public_index_mobile.png) |
| AC-16-02 | 満たす | 未ログインの詳細GETで書籍・ジャンル・レビュー本文／投稿者・集計、ISBNと出版日のnullを確認。[PC](02_public_detail_pc.png)・[モバイル](04_public_detail_mobile.png) |

公開GET4画面の前後で、業務8表の全保存値がfixture作成直後と一致した。JSONは画面の原文とJSON.parseした値の両方で照合した。書き込みの401／403・競合は上記自動テストの根拠であり、ブラウザGETのACをその代わりにしない。

追加回帰として通常フォームから所有者でログインし、ISBN・出版日が空欄の書籍をタイトル変更して更新した。成功文言と未登録表示を確認。[モバイル](05_owner_web_update_mobile.png)・[PC](06_owner_web_update_pc.png)。別利用者へログインし直すと書籍の編集リンク／削除フォームは0件で、本人レビューの編集リンクは残る。[PC](07_other_user_pc.png)・[モバイル](08_other_user_mobile.png)。他者の削除要求を画面外から直接送る操作は行っていない。本人更新操作はモバイル幅で行い、PCでは保存後の表示を確認した。

## 後片付け・未確認事項

- 専用一般利用者の通常画面で今回の書籍ID3291とジャンルID1957を削除。[削除後](09_cleanup_pc.png)。書籍・ジャンル・中間表・レビュー・お気に入り・いいねが0件であることをDBで確認した。
- 今回作成した利用者ID3616／3617とemailを照合し、該当利用者・今回の通知UUIDだけを限定削除した。終了時の業務8表＋personal_access_tokensは全0件で、開始時の空状態へ戻った。採番は巻き戻していない。
- Blade36ファイルと既存CODEX_HANDOFF.mdの比較用SHA-256は変更前後で一致。アプリコードは変更したが完成済みBlade・参照資料は変更していない。
- 開発DBへのMigration適用、実運用トークンの発行、カバレッジ測定は未実施。応用全体のカバレッジ横断確認は単位21で扱う。
- Composer依存取得では既存6パッケージに48件のadvisory表示があった。今回既存依存の更新や全体再監査は行わず、動作テスト通過と区別する。
- 専用bookshelf-issue33-uat／bookshelf-issue33-mysqlと専用匿名DBボリュームを削除し、ホスト・既存Laravelコンテナ内の隔離コピーを除去した。既存3サービスは維持した。
- ログ根拠は`/tmp/bookshelf-issue33-final.log`、Pintは`/tmp/bookshelf-issue33-pint.log`・`pint2.log`、Composer／管理処理要約は`/tmp/bookshelf-issue33-command-results.txt`、最終PHPハッシュは`/tmp/bookshelf-issue33-php-hashes.json`。
- コミット・push・PR作成・Issueクローズは行っていない。

## レビュー後のテスト補強（2026-12-12）

ユーザーの補強依頼に基づき、仕様を変更せず次の4点を補った。

- POSTでも入口認証・入力検証後に主体削除／トークン失効／期限到達を発生させ、厳密な401本文と前提変更後の業務8表全保存値不変を確認する。
- DELETEの削除後イベント内で、本体・中間表・レビュー・お気に入り・いいねの実削除を確認してから例外を起こす。安全な500本文と業務8表の全保存値復元を照合する。
- 共通ロック観測を、子プロセスがstderrへ通知する接続IDとMySQLの実待機関係の照合へ変更した。performance_schema.data_lock_waitsのENGINE_TRANSACTION_IDをinformation_schema.innodb_trxへ結び、要求側・先行側の接続IDと要求SQLを確認する。MySQL 8.4の暗黙ロックではTHREAD_ID経由で正しい先行接続を特定できないケースがあったため、トランザクションIDを用いる。SQLの存在だけで成功させる代替処理はない。
- 競合fixtureへ関連・無関係の独立したデータ一式を準備し、業務8表が非空であることを明示した。拒否・取消し・正常更新後の全保存値、保存側先行時の確定値、限定削除後の元の状態を比較する。

正常対照268 tests／5,990 assertions、変異復元後25 tests／631 assertionsが成功。変更PHP9ファイルのPint後、**最終全481 tests／12,501 assertions、91.943秒、終了0**を確認した。今回増えた4件と、共通ヘルパーを使う書籍・レビュー・お気に入り・いいねの回帰を含む。途中の実行件数を最終件数へ加算していない。

誤実装は保護対象.envを含まない隔離コピーだけへ1種類ずつ注入し、各実行後に復元した。以下はすべて起動エラーではなくアサーション失敗（終了1）で検出した。

| 注入した誤実装 | 検出した差異 |
|---|---|
| POSTの保存前再確認を省略 | 主体削除・失効・期限の3件で期待401に対して500／201／201となり失敗 |
| DELETEのトランザクションを省略 | 削除後の500応答でも、削除前の全保存値へ戻らず失敗 |
| 対象書籍のロックを省略 | 要求接続から先行接続への実ロック待機関係を観測できず失敗 |
| 正常更新時に無関係な通知を削除 | 業務8表の全保存値比較で不一致を検出 |

実行環境はPHP 8.5／Laravel 10.50.4／MySQL 8.4、専用bookshelf-issue33-strength-mysqlのtesting DB。隔離コピーはホスト・Laravelコンテナ内の/tmp/bookshelf-issue33-strength-appを使用した。APP_ENV=testing・専用APP_CONFIG_CACHE・専用DB接続・空DB_URL／DATABASE_URLを子プロセスへ継承した。最終コマンドは`sh /tmp/bookshelf-issue33-strength-test.sh vendor/bin/phpunit`。共有ツリーと隔離コピーのPHP21ファイルのハッシュ一致とReflection参照先を確認した。

補強開始時に記録したアプリ・設定・ルート・DB定義・Blade・composer・既存引き継ぎファイルの127ファイルはSHA-256一致。今回の補強によるアプリ・Bladeの追加変更はなく、画面UATは再実施していない。上記の初回画面確認と区別する。

ログ根拠は`/tmp/bookshelf-issue33-strength-{baseline,restored,pint,final}.log`、各変異の`strength-mutation-*.log`、一覧`/tmp/bookshelf-issue33-strength-mutations.json`、実行コマンド`/tmp/bookshelf-issue33-strength-commands.txt`、最終PHPハッシュ`/tmp/bookshelf-issue33-strength-final-hashes.json`。カバレッジ測定・開発DBへのMigration適用・実運用トークン発行・コミット・pushは行っていない。

補強検証の終了時も専用DBの業務8表＋personal_access_tokensは全0件だった。専用MySQL・匿名DBボリューム・ホスト／コンテナ内の隔離コピーを削除し、既存3サービスの稼働維持を確認した。後片付け根拠は`/tmp/bookshelf-issue33-strength-cleanup.log`、参照先は`/tmp/bookshelf-issue33-strength-reflection.log`。専用環境は削除済みのため、helperだけでは再実行できない。
