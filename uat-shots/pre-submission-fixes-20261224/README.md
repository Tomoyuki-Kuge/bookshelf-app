<!-- 提出前監査の修正範囲・実行結果・残件を記録する。 -->
# 提出前監査の最小修正と再検証（2026-12-24）

作業ブランチは`fix/pre-submission-audit`、比較元は`main`の`9f107c4`。前回監査の項目3〜8だけを対象とした。項目1・2、Blade、FormRequest、Policy、モデル、Migration、Compose、依存定義には変更がない。既存の`docs/erd.svg`削除と前回監査の未追跡フォルダーは今回のステージング対象に含めない。

## 対応と変更ファイル

| 項目 | 対応 | 変更ファイル |
|---|---|---|
| 3. API配置 | Controllerを`Api/V1`へ移動し、namespaceとルートの参照を更新。Resource・URL・ルート名・JSONは維持。移動に伴う報告書のリンク2箇所も更新 | `app/Http/Controllers/Api/BookController.php`（移動元）、`app/Http/Controllers/Api/V1/BookController.php`、`routes/api.php`、`docs/design/permissions-api.md`、`docs/acceptance-report.md` |
| 4. 型・PHPDoc | APIの5メソッドと読書計画の8メソッドに戻り値型を追加。対象2クラスの主要メソッドに引数の意味・戻り値の内容を補足。処理本体は変更なし | `app/Http/Controllers/Api/V1/BookController.php`、`app/Http/Controllers/ReadingPlanController.php` |
| 5. ORM・Collection | 既承認のレポート集計をEloquent優先原則の限定例外として明記。集計コード・精度・Collection処理は維持 | `docs/design/data.md` |
| 6. Google Books | 起動・手入力と補完利用のキー前提を区別し、検索0件404の正式文言・入力維持を短く明記。既存の取得処理とQA契約は変更なし | `README.md` |
| 7. スマホ表示 | 状態フィルターを持つ読書計画一覧の表枠だけに`overflow-x: auto`を適用。Bladeは変更なし | `resources/css/app.css`、`docs/design/screens.md` |
| 8. 構築再現性 | 通信拒否時の停止・接続許可確認・同じコマンドでの再試行を明記。利用者のターミナルでの構築再現報告（2026-12-25）と、エージェント環境の通信制限を区別して記録。シート3の必須8項目・QAメモ・Compose経由と.env保護の既存記載は維持 | `README.md` |

新規・変更ファイルには日本語のサマリコメントを付けた。既存PHPの冒頭DocBlockは維持し、文書はHTMLコメント、CSSは該当ルールのコメントで説明した。

## 自動検証

| 検証 | 成功 | 失敗 | 実行内容 |
|---|---:|---:|---|
| 関連Feature | 202テスト・4,050アサーション | 0 | PublicBooksApi、SanctumBookOwnership、ReadingPlanTest、ReadingPlanConcurrency、BookIsbn、ReadingReport。候補0件・不正入力・本人制限・競合・API入出力を含む |
| Pint | 3ファイル | 0 | 変更PHPを整形後、同じ3ファイルの`--test`成功 |
| フロントエンドビルド | 1回 | 0 | Compose経由の`npm run build`。Vite 8.3.8、4 modules transformed |
| 差分 | 成功 | 0 | `git diff --check`。移動前後のAPI Controllerは別途比較し、namespace・import・型・PHPDocだけの差分であることを確認 |

Featureの実行コマンドは以下。Composeには公開の`.env.example`を明示し、Laravelの親子プロセスは`APP_ENV=testing`と`.env.testing`、DBは`testing`、設定キャッシュは専用の一時パスを使用した。保護対象`.env`は直接・間接とも読み込んでいない。

```sh
docker compose --env-file .env.example -f compose.yaml run --rm --no-deps -T \
    -e APP_ENV=testing -e APP_CONFIG_CACHE=/tmp/bookshelf-audit-fixes-testing-config.php \
    -e DB_DATABASE=testing laravel.test sh -c \
    'test -f .env.testing && exec php artisan test --env=testing --testsuite=Feature --filter="(PublicBooksApi|SanctumBookOwnership|ReadingPlanTest|ReadingPlanConcurrency|BookIsbn|ReadingReport)"'

docker compose --env-file .env.example -f compose.yaml run --rm --no-deps -T \
    -e APP_ENV=testing laravel.test ./vendor/bin/pint --test \
    app/Http/Controllers/Api/V1/BookController.php \
    app/Http/Controllers/ReadingPlanController.php routes/api.php

docker compose --env-file .env.example -f compose.yaml run --rm --no-deps -T \
    -e APP_ENV=testing laravel.test npm run build
```

全テストとカバレッジは今回再実行していない。生成された`public/build`はGit管理対象外。

## 画面UAT

Playwright MCPで、専用Composeアプリ・tmpfs上のMySQL 8.4の`testing`を使用した。通常MigrationとSeederで準備し、公開の初期利用者・山田太郎で操作した。実機の指操作ではなく、ブラウザーのviewportと横スクロール・フォーム操作による確認。

| 条件 | 判定 | 観測した根拠・証拠 |
|---|---|---|
| 390×844で全列と操作へ到達できる | 満たす | 表枠390px・内容728px、`overflow-x:auto`。横方向のホイール操作でscrollLeft338へ到達し、読了・編集・削除ボタンの右端が366px以内になった。[左側](01_plans_mobile_left.png)・[右側](02_plans_mobile_right.png) |
| 通常フォームで計画を作成・編集できる | 満たす | Clean Codeの検証用計画を期日2026-12-30で作成。右側の編集リンクから期日を12-31へ更新し、成功文言と行を確認。[作成](03_plan_created_mobile.png)・[更新](04_plan_updated_mobile.png) |
| 横スクロール後の読了・削除を実行できる | 満たす | 検証用計画の読了ボタンで完了日2026-12-24・完了表示へ変化。削除確認後に成功文言と対象行の消失を確認。[読了](05_plan_completed_mobile.png)・[削除](06_plan_deleted_mobile.png)。削除確認の追加受付ツールは、既存のダイアログハンドラーが先に承認済みのため「対象モーダルなし」を返した。後続画面と行の消失で正常完了を確認した |
| 中間幅・PC幅と対象外画面 | 満たす（今回の範囲） | 640pxでは表枠592px・内容728pxで横スクロール可能。1440pxでは表枠・内容とも1216pxで横スクロール不要。[PC](07_plans_pc.png)。ジャンル一覧は対象セレクタ0件、既存overflow-x:hiddenを維持 |

AC-18等の過去記録は更新していない。今回の限定UATを全ACの再合格とは扱わない。

## 実通信・構築の確認履歴と残件

- 2026-12-24時点では、Google BooksへのLaravel HTTPクライアントによる実通信で、APIキー未使用の9784101010014・0000000000000はともにHTTP429、`RESOURCE_EXHAUSTED`、`rateLimitExceeded`だった。取得成功・Google側の実際の0件応答・有効なAPIキーでの確認は当時未確認。0件404と手入力への継続はBookIsbnの疑似応答テストで成功している。キーの前提は[Google公式](https://developers.google.com/books/docs/v1/using#auth)を参照した。
- 2026-12-25の設定後の追加確認で、実Controllerによる取得成功2件と候補なし404を確認し、使用したキーの有効性を確認できた。前項の実取得・候補なしの未確認はこの検証範囲で解消した。認証付きHTTP・画面・保存の再確認とは区別する。[実通信記録](../google-books-live-20261225/README.md)参照。
- `docker compose --env-file .env.example -f compose.yaml build laravel.test`を再検証した。通常権限ではDockerのビルド管理領域への書き込みが拒否された。権限付き再試行でも実行環境が`auth.docker.io`を許可リスト外として拒否したため、初回ビルドは未成功。既存イメージを用いたテスト・Migration・Seeder・CSSビルド・画面確認とは区別する。
- 2026-12-25に、利用者から自身のターミナルでは環境構築を再現できたとの報告を受けた（利用者確認済み）。提示されたコマンドは`docker compose up -d`・`docker compose ps`。エージェントによる再実行やログ確認は行っていない。新規clone・初回ビルドを含む全手順の実行ログまでは未確認であり、エージェント環境での通信制限が解消したとは扱わない。

## 後片付け

検証用計画は画面から削除済み。専用Composeプロジェクト`bookshelf-audit-fixes-20261224`のコンテナとネットワークも撤去し、残存コンテナ0件を確認した。tmpfsの検証データは破棄され、既存開発用の3コンテナ・DBは維持されている。
