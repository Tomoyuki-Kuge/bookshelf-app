# Issue #31 書籍一覧の検索・並び替えの検証

確認日: 2026-12-10（JST） / ブランチ: `issue-31-book-search` / 開始コミット: `8d539389ef2d0c0000e692cc432b3de5a166021d`

ユーザー承認済みの計画・追加仕様・入力境界を設計へ反映してから実装した。実装担当による自動テストとPint、親による差分レビューとPlaywright MCPでの画面確認を実施した。Blade・参照資料・依存パッケージは変更していない。

## 手動AC

PCは1440×1000、モバイルは390×844。専用一般利用者・2ジャンル・18冊・17レビューを隔離環境だけに作成した。検索語「検索確認」とジャンルAの一致対象14冊のうち、奇数番号はタイトル一致、偶数番号は著者一致。除外4冊は、検索語一致・ジャンル不一致2冊、ジャンル一致・検索語不一致2冊である。作成日時は番号順、対象14番のみ未評価とした。

| AC | 判定 | 観測した結果・証拠 |
|---|---|---|
| AC-14-01 | 満たす | フォームからキーワードとジャンルAを選んで検索し、14件中10冊・2ページ目4冊を表示。タイトル一致と著者一致の両方を含み、除外4冊は混入しない。[PC](01_search_pc.png)・[モバイル](08_search_mobile.png)。専用利用者のログイン後も同じ対象を確認した。[認証済みPC](12_member_search_pc.png) |
| AC-14-02 | 満たす | newestは番号14→5、oldestは1→10、titleはタイトル昇順。ratingは番号9・4・13・8・3・12・7・2・11・6、2ページ目は1・10・5・14で未評価14が末尾。同評価もID降順。[newest](01_search_pc.png)・[oldest](03_oldest_changed_page1_pc.png)・[title](04_title_pc.png)・[rating](05_rating_pc.png)・[未評価末尾](06_rating_unrated_pc.png)。モバイルでも[oldest](10_oldest_mobile.png)・[title](10_title_mobile.png)・[rating](10_rating_mobile.png)の同順序を確認 |
| AC-14-03 | 満たす | ページリンクで2ページ目へ移動後にブラウザ再読込。keyword・genre・sort・page=2をURLで保持し、フォームの3入力と番号4→1の4冊を維持。[PC](02_page2_reload_pc.png)・[モバイル](09_page2_reload_mobile.png)。DOMから実対象ID列も照合 |
| AC-14-04 | 満たす | 2ページ目でoldestへ変更して検索するとpageなしURLで1ページ目に戻る。検索語変更でも1冊に再絞り込み。[変更後PC](03_oldest_changed_page1_pc.png)・[検索語変更](13_changed_keyword_pc.png)。リセットでクエリなし一覧・空keyword・ジャンルすべて・newestへ戻り、PCでは18件中10冊を表示。[PC](07_reset_pc.png)・[モバイル](11_reset_mobile.png) |

モバイルの2ページ目で横はみ出しがないこともDOMで確認した。ブラウザのエラーコンソールは0件だった。画面UATは通常のフォーム・リンク操作と表示内容の読み取りで行い、API書き込みや認可拒否の直接送信は行っていない。

## 自動テストとレビュー

- 最終の全自動テスト: **400 tests / 10,406 assertions、45.540秒、終了0**。新規26件を含み、既存374件も回帰確認した。
- 変更PHP7ファイルのPint成功。`git diff --check`成功。
- 新規 `BookSearchTest` と `BookRatingOrderTest` がT-14-01〜05を検証する。OR／ANDとページ分割前の絞り込み、4ソートと同値順、GET復元・リンク、先頭ゼロの2ページ目、256文字検索、空白・記号・全半角・大小、ID／page上限と異常応答、連続Web／APIのtrim回帰を含む。
- ratingは交差積による正確な平均比較、同平均ID降順、未評価末尾を確認。DBの有限桁AVGで同値になり得る実レビューの平均差、巨大な集計値の単体比較、評価変更・削除後の再集計も検証した。
- 親の差分レビューで、検索値のバインド、ソート列の固定対応、描画前の不正型拒否、十進文字列によるID上限判定、巨大pageのoffset演算回避、一覧GETの4項目限定の空白保持、他経路・APIへの副作用防止を確認した。
- 最初の全件実行で既存 `PublicBookBrowsingTest` が1件失敗した。ページリンクのXPathが`?page=`に固定され、`sort=newest`追加後の`&page=`を拾えないためだった。実対象ID・件数は正常であり、クエリ順に依存せずpage値を確認するようテストを修正した。Pint後の最終差分で上記400件成功を確認した。

実行は既存の`bookshelf-app-laravel.test-1`内の `php vendor/bin/pint <変更PHP7ファイル>` と `php vendor/bin/phpunit`。APP_ENV=testing、専用APP_CONFIG_CACHE、DB_CONNECTION=mysql、DB_HOST=bookshelf-issue31-mysql、DB_PORT=3306、DB_DATABASE=testing、専用一時資格情報、空のDB_URL／DATABASE_URLを外部環境で明示し、子プロセスへ継承した。全件ログはホストの `/tmp/bookshelf-issue31-all.log` に保存した。Sailは使わず、保護対象.envを直接・間接とも読み込まない。

## 実行環境と後片付け

- PHP 8.5／Laravel 10.50.4／専用MySQL 8.4を使用。専用MySQLは`bookshelf-issue31-mysql`、tmpfs・ホストポート公開なし、既存Docker network内のみ。DB名はtestingで共有testing DB・開発DBへ接続していない。
- UATは別の一時コンテナ`bookshelf-issue31-uat`で、`http://127.0.0.1:18031/`を使用。ソースは読み取り専用マウント、APP_ENV=testing、専用一時設定キャッシュ・storage・fileセッションで既存ポート80のサービスと分離した。
- 全自動テストの終了・DB空確認後にUATデータを作成し、試験とUATのDB操作を重ねていない。
- UAT後、今回の書籍・ジャンル・利用者だけを限定削除し、users・books・genres・book_genre・reviews・favorites・review_likes・notificationsの全保存値が開始時と一致することを照合した。全8表0件。採番値は巻き戻していない。
- 一時コンテナ2台を停止し、--rmによりコンテナ・tmpfs上の一時DB／storage／セッションが除去されたことを確認した。既存サービス・ボリューム・開発DBは維持する。

## 未実施・対象外

- カバレッジ測定は未実施。応用全体80%以上の横断確認は実装単位21で扱う。過去の測定値を今回の結果にしていない。
- この検証記録の作成時点では、コミット・push・PR作成・Issueクローズは未実施。公開後の状態は対応PRを参照する。
- 大規模データの性能測定、DB内での評価順選抜の最適化は対象外。ratingの全候補集計は取得メモリO(B)、比較O(B log B)の設計上の制約を維持する。

## テスト内容レビュー後の補強（2026-12-10）

ユーザー承認に基づき`tests/Feature/BookSearchTest.php`を補強した。業務仕様・アプリ本体・Blade・依存は変更していない。画面UATは再実施しておらず、上記の初回400件・手動AC記録と分ける。

| 指摘 | 補強した検証 |
|---|---|
| 複合検索がoldestだけで、rating／titleの条件無視を見逃す | 同じ13冊の一致対象と26冊の除外対象で、4ソート×ゲスト／会員×2ページを確認。固定番号の期待ID列・総件数13・ページ内件数・実カードリンク・フォーム・ページリンクを比較 |
| タイトル順と日時順が同じ結果になるデータ配置 | AAA・CCC・MMM・ZZZのタイトル、登録日時、IDが異なる順序になる固定データへ変更。同名12冊のID降順とページ境界も保持 |
| ratingでの平均表示が一律4.0でも検出できない | 5.0・4.5・13/3・2.5・1.0・未評価の各カードについて、元の評価から独立に決めた平均、小数1桁、星、未評価の非表示をDOMと属性で比較 |
| 不正クエリ拒否後に1冊の属性しか比較しない | 関連／無関係な2組を作成し、業務7表とnotificationsの全8表が非空であることを確認。400各リクエストの直前／直後に全行・全列を主キー順で取得し、属性変更と行削除の両方を比較 |

変更テスト1ファイルのPint後、専用MySQL 8.4のtestingで最終全テスト **401 tests / 10,798 assertions、45.726秒、終了0**。補強対象BookSearchTestは **26 tests / 779 assertions、終了0**。

### 誤実装の検出確認

保護対象.envを含めない隔離コピーに限って、次の誤実装を1種類ずつ注入した。App／Tests／DatabaseのPSR-4と最適化classmapを隔離先へ対応させ、Controller・Request・Model・TestCase・CreatesApplication・Factoryの実ファイルが隔離コピーであることをReflectionでも確認した。元ソースへ誤実装は入れていない。

| 注入した誤実装 | 検出した失敗 |
|---|---|
| rating分岐で検索・ジャンル条件を無視 | 複合検索の総件数39と期待13の不一致。1件中1 failure |
| title分岐で検索・ジャンル条件を無視 | 複合検索のページID列の不一致。1件中1 failure |
| titleを登録日時昇順→ID降順で代用 | タイトル順の期待ID列と不一致。1件中1 failure |
| ratingの評価あり表示を4.0に固定 | 平均4.0と期待5.0の不一致。1件中1 failure |
| 不正型400を返す前にbook_genreの関連行を削除 | 全8表snapshotの不一致。11ケース中3 failures。不正型3ケースで検出 |

すべてPHPUnitのアサーション失敗として検出し、起動エラー・例外による中断とは区別した。隔離コピーの正常対照は26件・779アサーション成功。これら5種類の検出は、他のあらゆる誤実装を網羅したことを意味しない。

証跡ログ（ホストの一時ファイル、Git管理対象外）:

- 最終全件: `/tmp/bookshelf-issue31-strength-all.log`
- 隔離正常対照: `/tmp/bookshelf-issue31-strength-normal.log`
- 変異: `/tmp/bookshelf-issue31-strength-{rating-filter,title-filter,title-date,rating-display,reject-write}.log`

今回も既存laravel.test内で実行し、APP_ENV=testing、専用APP_CONFIG_CACHE、DB_HOST=bookshelf-issue31-strength-mysql、DB_DATABASE=testing、専用一時資格情報、空のDB_URL／DATABASE_URLを子プロセスへ継承した。通常ソースと隔離ソースの試験を直列実行し、共有testing DB・開発DBに接続していない。

変異を取り除いた最終正常対照も **26 tests / 779 assertions、終了0**（`/tmp/bookshelf-issue31-strength-normal-restored.log`）。終了時の全8表0件と、隔離コピー・archive・bootstrap・変異runner・生成helperの除去を確認した。専用MySQLも停止・自動削除済み。既存3サービスは稼働を維持した。

元のアプリ・ルート・config・DB定義・Blade・依存・既存引き継ぎの124ファイルは、補強前後でSHA-256が一致した。恒久的なPHP変更はBookSearchTest.phpだけ。正確な実行コマンドと変異別filter・終了結果はホストの `/tmp/bookshelf-issue31-strength-commands.txt` に保持した。Pintは同じAPP_ENV・専用APP_CONFIG_CACHEを指定した既存コンテナ内で行い、全件試験は専用DB環境を追加して `php vendor/bin/phpunit` を実行した。
