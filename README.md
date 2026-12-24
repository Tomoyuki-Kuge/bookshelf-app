<!-- 環境構築と機能確認に必要な公開手順をまとめる。 -->
# BookShelf 書籍レビュー・管理アプリ

## 概要

書籍の登録・レビュー・評価を共有し、個人の読書状況も管理できるLaravel製Webアプリです。

- 公開機能：書籍検索・ジャンル絞り込み・並び替え、詳細・レビュー閲覧、ランキング。
- 会員機能：書籍・レビュー・ジャンルの管理、いいね・お気に入り、読書レポート、読書計画・通知。
- 外部連携：Google BooksによるISBN入力補完、書籍のJSON API。

詳しくは[機能一覧](docs/design/features.md)、[設計書](docs/design/README.md)、[受け入れ状況](docs/acceptance-report.md)を参照してください。

<details>
<summary>設計書から参照する個別仕様</summary>

### 要件定義書外の決定事項

設計書から参照される個別仕様です。元のQAと会話による追加決定・承認履歴は[questions.md](docs/design/questions.md)で管理します。以下の記載だけで実運用確認済みとは扱いません。

| 項目 | 採用している扱い |
|---|---|
| APIトークン | 開発側で利用者ごとに発行・更新・失効。有効期限は作成から30日。利用者向けの発行画面・APIは追加しない |
| 業務日と保存日時 | 業務日はAsia/Tokyo、日時はUTC保存。完了日は日本時間で表示し、日付型の期日は時差変換しない |
| 日次処理の復旧 | 停止期間に送れなかった過去分は追送せず、復旧当日分を判定。重複防止・期日を戻した場合の再送抑止・計画単位確定・初回障害時停止と通知JSONのtarget_dateは2026-12-21の承認済み補足。方式は[日次処理設計](docs/design/behavior.md#応用の日次バッチ)に従う |
| 通知タイトル | 3日前「読了予定日まであと3日です」、当日「本日が読了予定日です」、3日後「読了予定日から3日が経過しました」 |
| 通知本文 | 3日前・当日「『{書名}』の読了予定日は{期日}です。」、3日後「『{書名}』の読了予定日は{期日}でした。」。期日はY-m-d |
| 通知内容と保持 | 送信時点の書名・期日を保存し、後の変更で既存内容を更新しない。新しい順に全件表示、同日時はID降順。保持期限による自動削除なし。計画・書籍削除時は既読・未読を問わず関連通知も削除 |
| 既読操作 | 再操作でも初回read_atを保持。一覧へ戻り「通知を既読にしました。」を表示し、再描画で未読件数を更新。他タブへのリアルタイム反映は行わない |
| 計画の不存在 | 存在しない計画IDは404。既存エラー画面・文言を使用 |
| レポート表示 | 星は平均を四捨五入した整数。同平均は件数降順→ID昇順。0レビューの平均は「-」。APIの未評価値は変更しない |
| Seeder再実行 | 既存書籍の値・登録者を保持し、初回件数への復元なし。レビュー・計画は追加。いいねは今回作成したレビューだけが対象。初回指定件数の検証は新しい隔離DBで行い、既存DBを破棄しない |
| ISBN補完 | 取得中も手編集・保存でき、保存時点の画面値を使用。後着の成功応答は対象項目を上書きするため、反映後に確認して保存。検索0件は404「書籍が見つかりませんでした。」。0件・失敗時は入力を維持し手入力へ切り替え可能 |
| 計画の書籍候補0件 | 書籍一覧へ戻り「計画に登録できる書籍がありません。先に書籍を登録してください。」をerror枠へ表示。書籍登録後に作成画面へ入り直す |
| 同内容の複数POST | WebのISBN空欄を含め別要求として扱う。タイトル・著者一致だけでは拒否せず、入力されたISBNの一意性を維持 |

</details>

## ER図

[ER図を開く（ERD(AQ).svg）](<docs/ERD(AQ).svg>)

[データ設計のMermaid ER図](docs/design/data.md#er図)を参照してください。書籍・ジャンル・レビュー・お気に入り・いいね・読書計画・通知の関連を記載しています。

## 環境構築手順

Git、Docker、Docker Compose v2とインターネット接続が必要です。以下の開発環境構築は利用者が実行してください。ホストへのPHP・Composer・Node.jsの導入は不要です。

### 1. cloneと設定

```sh
git clone https://github.com/Tomoyuki-Kuge/bookshelf-app.git
cd bookshelf-app
cp .env.example .env
```

利用者が`.env`の`WWWUSER`・`WWWGROUP`を`id -u`・`id -g`に合わせ、必要なら公開ポートを調整します。別cloneがある場合は固有の`COMPOSE_PROJECT_NAME`を設定し、同時起動時はポートも分けてください。

アプリの起動・手入力保存には`GOOGLE_BOOKS_API_KEY`は不要です。ISBN補完を利用する場合は、[Google公式の識別情報要件](https://developers.google.com/books/docs/v1/using#auth)に従い、有効なAPIキーを利用者が設定してください。キーの有効性・APIの有効化・割当状況によって取得に失敗する場合も、入力を保持して手入力を続けられます。キーや外部応答の認証情報は検証記録へ含めません。

公開ポートの既定はアプリ80・MySQL 3307・phpMyAdmin 8080・Vite 5173です。`APP_PORT`変更時は`APP_URL`も合わせます。ビルド済みアセットでもVite用ポートは公開されます。

**`.env`・APIキーはコミットしません。AIエージェントは`.env`を直接・子プロセス経由とも読み書きせず、検証には後述の公開設定と`.env.testing`を使います。**

### 2. 依存関係の準備と起動

初回は`vendor/`がないため、Composeの一時サービスでSailを配置します。拡張機能の確認とLaravelのスクリプトは、起動後の通常インストールで実行します。

```sh
docker compose --env-file .env -f - run --rm bootstrap <<'YAML'
services:
    bootstrap:
        image: composer:2.11.3
        user: "${WWWUSER}:${WWWGROUP}"
        working_dir: /var/www/html
        volumes:
            - .:/var/www/html
        environment:
            COMPOSER_CACHE_DIR: /tmp/composer_cache
        command: ["install", "--no-scripts", "--ignore-platform-req=ext-*"]
YAML

docker compose --env-file .env -f compose.yaml build laravel.test
docker compose --env-file .env -f compose.yaml up -d --wait
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test composer install
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test composer check-platform-reqs --lock
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test php artisan key:generate
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test php artisan migrate --seed
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test npm ci
docker compose --env-file .env -f compose.yaml exec -T --user sail laravel.test npm run build
```

各コマンドの成功を確認してから次へ進んでください。初期データは利用者5人・ジャンル10件・書籍11冊と関連データです。[UserSeeder](database/seeders/UserSeeder.php)の利用者は共通パスワード`password`でログインできます。Seeder再実行ではレビュー・計画が追加されるため、通常の再起動では再投入しません。

制限環境で`auth.docker.io`などへの通信が拒否される場合は、失敗したコマンドで停止し、実行環境の管理者へ接続許可を確認してから同じコマンドを再実行してください。既存イメージでの起動成功は初回ビルド成功と区別します。2026-12-25に、利用者から自身のターミナルで環境構築を再現できたとの報告を受けました（利用者確認済み）。エージェント環境の通信制限とは区別します。提示されたコマンドは`docker compose up -d`・`docker compose ps`です。新規clone・初回ビルドを含む全手順の実行ログは本記録では確認していません。[過去の構築確認](uat-shots/readme-clone-check/README.md)は別の検証履歴です。

提出前の修正後テスト・画面確認と環境構築の確認履歴は[修正後の検証記録](uat-shots/pre-submission-fixes-20261224/README.md)、Google Booksの設定後の実取得・候補なし応答は[2026-12-25の実通信記録](uat-shots/google-books-live-20261225/README.md)を参照してください。

停止は`docker compose --env-file .env -f compose.yaml stop`、再起動は上記の`up -d --wait`です。`migrate:fresh`・`down -v`は既存データを破棄するため使用しません。日次処理は[バッチ設計](docs/design/behavior.md#応用の日次バッチ)に従い、別ターミナルで次を継続実行します。

```sh
docker compose --env-file .env -f compose.yaml exec --user sail laravel.test php artisan schedule:work
```

### テストと整形（`.env`を参照しない実行）

MySQL起動後、公開設定で作業ディレクトリをマウントする一時コンテナを使います。Laravelの親・子プロセスは`.env.testing`、DBは`testing`に限定します。

```sh
docker compose --env-file .env.example -f compose.yaml run --rm --no-deps -T \
    -e APP_ENV=testing -e APP_CONFIG_CACHE=/tmp/bookshelf-readme-testing-config.php \
    -e DB_DATABASE=testing laravel.test sh -c 'test -f .env.testing && exec composer test'
docker compose --env-file .env.example -f compose.yaml run --rm --no-deps -T \
    -e APP_ENV=testing laravel.test ./vendor/bin/pint --test
```

### 競合テスト用のMySQL権限

`sail`利用者に`performance_schema.data_lock_waits`のSELECTとグローバルPROCESSが必要です。[初期化SQL](docker/mysql/20-grant-test-lock-observation.sql)は新規DBボリュームで自動適用されます。既存ボリュームでは対象アカウントを確認し、管理者が同SQLを適用してください。利用者名を変更した場合はSQLと`.env.testing`も合わせます。ボリュームの再作成は不要です。

## 使用技術

| 区分 | 技術 |
| --- | --- |
| バックエンド | PHP 8.5系、Laravel 10.x、Fortify、Sanctum |
| データベース | MySQL 8.4系 |
| フロントエンド | Blade、Vite 8系、Tailwind CSS 3.4系、Alpine.js |
| 開発・検証 | Docker Compose、Laravel Sail、Node.js 24系、Composer、phpMyAdmin、PHPUnit、Laravel Pint |

根拠：[composer.json](composer.json)、[package.json](package.json)、[compose.yaml](compose.yaml)。PHP 8.5はLaravel 10の公式対応範囲外です。[採用環境と検証方針](docs/design/README.md#開発環境)を参照してください。

## 作成者

[Tomoyuki-Kuge](https://github.com/Tomoyuki-Kuge)

## APIエンドポイント一覧

| メソッド | パス | 概要・認証 | 成功時 |
| --- | --- | --- | --- |
| GET | `/api/v1/books` | 書籍一覧・検索。認証不要 | 200 |
| GET | `/api/v1/books/{book}` | 書籍詳細・レビュー。認証不要 | 200 |
| POST | `/api/v1/books` | 書籍登録。Bearer認証必須 | 201 |
| PUT | `/api/v1/books/{book}` | 書籍更新。Bearer認証・所有者本人 | 200 |
| DELETE | `/api/v1/books/{book}` | 書籍削除。Bearer認証・所有者本人 | 204 |

WebログインだけではAPI書き込みはできません。APIの登録・更新ではISBN・出版日も必須です。検索条件・入出力・トークン管理は[API設計](docs/design/permissions-api.md#公開api)、実装経路は[routes/api.php](routes/api.php)を参照してください。

## 開発環境URL

[.env.example](.env.example)とComposeの公開設定例です。ポート変更時はURLも合わせてください。

| 用途 | URL |
| --- | --- |
| アプリ | http://localhost |
| ログイン | http://localhost/login |
| 会員登録 | http://localhost/register |
| API | http://localhost/api/v1/books |
| phpMyAdmin | http://localhost:8080 |

2026-12-25に、設定キーを使用した検証環境の実ControllerでGoogle Booksの取得成功2件と候補なし404を確認しました。キー値は記録していません。**[要確認] 各自の開発環境への設定反映・URLの疎通は、今回の実通信確認とは別です。**
