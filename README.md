# Bookshelf

## 何のアプリか

Bookshelfは、本を登録し、レビューと評価を共有しながら、自分の読書予定も管理できるWebアプリです。ログインせずに本を探し、会員になるとレビュー・いいね・お気に入り・読書計画を使えます。外部アプリから書籍を取得・管理するJSON APIもあります。

PHP 8.5系・Laravel 10.x・MySQL 8.4系を使い、画面はBlade、開発環境はLaravel SailとDocker Composeで構成しています。作成者：[Tomoyuki-Kuge](https://github.com/Tomoyuki-Kuge)。

## できること

[機能一覧](docs/design/features.md)の基本要件と応用機能をまとめています。

| 機能 | できること |
|---|---|
| 本を探す・読む | 公開の書籍一覧・詳細・レビューを閲覧。タイトル／著者検索とジャンル絞り込み、新着・古い順・タイトル・評価順を組み合わせ、10冊ずつ表示 |
| 本を登録・管理する | ログインして複数ジャンルを付けて登録。編集・削除は作成者本人だけ。WebではISBN・出版日は任意 |
| ISBNから入力する | 書籍登録・編集でGoogle Booksの情報を取得し、確認・修正してから保存。取得できないときは手入力で続行 |
| レビューする | 評価1〜5と1,000文字以内のコメントを投稿し、自分の投稿を編集・削除。同じ本へ複数回投稿できる |
| いいね・お気に入り | レビューのいいね、本のお気に入りを追加・解除。自分のレビューへのいいねも可能 |
| ジャンルを管理する | ログインした利用者が共通のジャンルを登録・編集・削除。本が紐付いているジャンルは削除を拒否 |
| ランキングを見る | レビューのある本の評価上位10冊を公開。平均評価・レビュー件数・書籍IDで順位を決定 |
| マイレポートを見る | 自分の全期間レビューから件数・レビューした本の冊数・平均評価・評価分布・高評価書籍／ジャンルTOP5を表示 |
| 読書計画を管理する | 本と期日を登録し、本人の計画を状態別に表示。期日変更・読了・削除、期限切れ計画の再開に対応 |
| 通知を確認する | 日次処理で期日の3日前・当日・3日後のリマインダーを作成。本人宛て通知を一覧・既読管理し、ナビに未読件数を表示 |
| APIを使う | 書籍の公開取得・検索と、Bearerトークンによる本人の書籍の登録・更新・削除 |
| 会員登録・ログイン | 新しい会員登録のほか、初期データの5人で操作を試せる |

CSV、パスワード再設定・メール認証・二要素認証、管理者向け機能は[今回作らないもの](docs/design/features.md#今回作らないもの)です。画面の確認範囲と残件は[受け入れ報告](docs/acceptance-report.md)を参照してください。モバイルのランキング・読書計画表などには表示上の残件があります。

## 動かす

### 1. cloneして設定を用意する

GitとDocker Compose v2が使えるDocker環境を用意し、Dockerを起動します。以下はmacOS・Linux、またはWindowsのWSL2上で、環境を構築する人が実行する手順です。ホストにPHP・Composer・Node.jsをインストールする必要はありません。

初回構築ではDockerイメージと依存パッケージをダウンロードするため、インターネット接続が必要です。通信が制限された端末・実行環境では、Docker Hubなどへの接続が許可されていることを管理者に確認してください。

```sh
git clone https://github.com/Tomoyuki-Kuge/bookshelf-app.git
cd bookshelf-app
cp .env.example .env
```

以降のコマンドはこのディレクトリで実行します。設定ファイル`.env`では`WWWUSER`・`WWWGROUP`をホストの`id -u`・`id -g`に合わせます。

| 設定 | 公開設定例の値・用途 |
|---|---|
| APP_URL / APP_PORT | `http://localhost` / `80`。Webポートを変えたらAPP_URLにも同じポートを付ける |
| DB_HOST / DB_PORT | `mysql` / `3306`。アプリからMySQLコンテナへの接続先 |
| DB_DATABASE / DB_USERNAME / DB_PASSWORD | `bookshelf_app` / `sail` / `password`。ローカル開発用の公開設定 |
| FORWARD_DB_PORT | `3307`。ホストからDBへ接続するときは`127.0.0.1:3307` |
| FORWARD_PHPMYADMIN_PORT | 未指定時`8080`。DB管理画面のポート |
| VITE_PORT | 未指定時`5173`。フロントエンド開発用のポート |
| GOOGLE_BOOKS_API_KEY | ISBN補完に使うAPIキー。未設定でも通常の書籍登録は手入力で行える。外部取得は利用条件・割当制限の影響を受ける |

80・3307・8080・5173番が使用中なら、対応する公開ポートを変更してください。ビルド済みアセットを使う場合もComposeはVite用ポートを公開します。設定ファイル・APIキーはGitへ追加しません。

別の場所にもこのリポジトリをcloneしている場合は、初回起動前に`.env`へ環境固有の`COMPOSE_PROJECT_NAME`（例：`bookshelf_trial`）を設定します。同じプロジェクト名だとコンテナやDBボリュームを共有します。複数環境を同時起動する場合は公開ポートも分け、以後も同じプロジェクト名を使ってください。

### 2. Sailを用意する

clone直後は`vendor/`がないため、最初のComposer実行には一時コンテナを使います。

```sh
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
    composer:2.11.3 install --no-scripts --ignore-platform-req='ext-*'
```

この段階はSailの配置が目的です。Laravelのスクリプトと拡張機能の確認を省略し、次の手順でアプリコンテナ内の通常インストールと要件確認を行います。

### 3. コンテナを起動し、初期データを入れる

上から1行ずつ実行し、成功を確認してから次へ進みます。途中でエラーになった場合は、その行で止めて原因を解消してください。

```sh
./vendor/bin/sail build laravel.test
./vendor/bin/sail up -d --wait
./vendor/bin/sail composer install
./vendor/bin/sail composer check-platform-reqs --lock
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

ビルド中に`auth.docker.io`への接続が許可リストで拒否された場合は、実行環境の管理者に通信設定の確認を依頼し、許可後に同じ`./vendor/bin/sail build laravel.test`を再実行します。既存のローカルイメージがあると、ビルド失敗後でも`up`が成功することがあります。初回構築の確認では、ビルド自体の成功を確認してください。

`--wait`でMySQLの起動を待ちます。構成はPHP 8.5系・Laravel 10.x・MySQL 8.4系・Node.js 24系・Vite・Tailwind CSS 3.4系・Alpine.jsです。バージョンと対応範囲は[composer.json](composer.json)、[package.json](package.json)、[設計書の開発環境](docs/design/README.md#開発環境)を参照してください。

初回の`migrate --seed`で、次の[初期データ](docs/design/features.md#応用の初期データ差分)を投入します。

- 利用者5人、ジャンル10件、書籍11冊。
- 各書籍に2〜4件、合計22〜44件のレビュー。新規書籍の所有者・レビュー投稿者・評価はランダムです。
- 各利用者に3〜5冊のお気に入り、各レビューに0〜3人のいいね。Seederのいいねは投稿者本人を除きます。
- 山田太郎に5件、鈴木花子に1件の読書計画。期日は投入日の日本時間を基準にしています。

既存DBでSeederを再実行すると、レビューと読書計画は追加されます。新規データを準備する初回と区別し、通常の再起動では再投入しません。`migrate:fresh`や`down -v`は既存データを破棄します。

### 4. アプリを開く・停止する

- [書籍一覧](http://localhost)：`http://localhost`
- [phpMyAdmin](http://localhost:8080)：`http://localhost:8080`。接続先サーバーは`mysql`です。

公開ポートを変更した場合はURLも合わせます。停止と次回起動は以下です。

```sh
./vendor/bin/sail stop
./vendor/bin/sail up -d --wait
```

画面のCSS・JavaScriptを開発するときは、`npm run build`の代わりに`./vendor/bin/sail npm run dev`を別ターミナルで継続実行します。ビルド済みアセットを使うときは不要です。

### 読書計画の日次処理

期限切れ更新とリマインダー通知は、日本時間の毎日20:00に行うScheduleへ登録しています。ローカルで定期実行するには、アプリ起動中に別ターミナルで次を継続実行します。

```sh
./vendor/bin/sail artisan schedule:work
```

初期データから通知を試したいときは、次のコマンドでその日の処理を手動実行できます。過去期日の進行中計画を期限切れへ更新し、その日の対象計画へ通知を作成します。投入日当日で初期計画が未変更、かつ当日の処理が未実行なら、山田太郎宛てに3種の通知を作成できます。すでに送信済みの場合は重複作成しません。

```sh
./vendor/bin/sail artisan reading-plans:daily
```

処理順は期限切れ更新→通知です。重複送信を抑止し、障害時は最初の失敗で停止します。終了コード1なら日次ログの段階・計画ID・例外種別を確認し、原因を解消して再実行します。運用の詳細は[日次バッチ設計](docs/design/behavior.md#応用の日次バッチ)を参照してください。

## ログインする

[ログイン画面](http://localhost/login)で、以下のメールアドレスと**共通パスワード`password`**を入力します。[UserSeeder](database/seeders/UserSeeder.php)が作成するローカル確認用アカウントです。

| 名前 | メールアドレス | 最初に試すこと |
|---|---|---|
| 山田太郎 | yamada@example.com | 主要5シナリオの読書計画、書籍・レビューの登録 |
| 鈴木花子 | suzuki@example.com | 自分の1件の読書計画、山田の書籍へのレビュー投稿 |
| 田中一郎 | tanaka@example.com | レビュー・いいねの追加と解除 |
| 佐藤美咲 | sato@example.com | お気に入り一覧、入力エラーの表示 |
| 高橋健太 | takahashi@example.com | 別利用者での書籍登録と本人操作 |

5人とも一般利用者です。書籍の初期所有者はランダムなので、編集・削除の確認には自分で登録した本を使ってください。[会員登録](http://localhost/register)から新しいアカウントも作れます。Seeder再実行では既存利用者の名前・パスワードを上書きしません。

Chromeで初期パスワードに関する警告ダイアログが開いた場合は、「OK」で閉じてから画面を操作してください。

## ひととおり触ってみる

書籍・ジャンルの削除時に「本当に削除しますか？」が表示されたら、対象を確認して「OK」を押します。

1. **本を探す。** ログアウト状態で書籍一覧を開きます。初期状態は1ページ目10冊・次ページ1冊です。タイトルや著者で検索し、ジャンルと並び順を変え、詳細とランキングを開きます。
2. **本を登録する。** 山田太郎でログインし、「書籍登録」でタイトル・著者・ジャンルを入力して保存します。ISBN・出版日は空欄でも登録できます。ISBN補完を使う場合は、取得後の内容を確認・修正して保存します。登録した本を編集して変更を確認します。
3. **レビューとお気に入りを使う。** 登録した本へ評価1〜5・コメントを投稿し、編集します。レビューのいいねを追加・解除し、本をお気に入りに入れて「お気に入り」から表示・解除を試します。
4. **別の利用者で開く。** 画面右上の「山田太郎」を押してメニューを開き、「ログアウト」を選びます。鈴木花子でログインし、書籍一覧から同じ本を開きます。山田の書籍・レビューの編集／削除ボタンは表示されず、自分のレビューを投稿・編集できます。
5. **ジャンルとレポートを見る。** 「ジャンル管理」で確認用ジャンルを登録・編集し、未使用のまま削除します。書籍が紐付いているジャンルは削除できません。「マイレポート」で本人レビューの件数・評価分布・TOP5を確認します。
6. **読書計画と通知を使う。** 画面右上の「鈴木花子」→「ログアウト」を選び、山田太郎でログインし直します。「読書計画」を開き、状態の絞り込みを試します。手順2の本に本日以降の期日で計画を作り、期日変更・読了を試します。投入日当日で初期6計画が未変更、かつ当日の処理が未実行なら、表示を確認してから日次処理を手動実行し、山田に3種の通知を作成できます。送信済みなら既存の通知を確認します。「通知」で内容を読み、未読を既読にします。
7. **確認用データを片付ける。** 山田で自分が作った確認用の本を削除します。その本のレビュー・いいね・お気に入り・読書計画と関連通知も削除されます。ジャンル本体は残ります。

初期計画の期限切れ更新は日次処理の実行後に反映されます。マイレポートの読了冊数はレビューした書籍の重複を除いた数で、計画の完了件数とは別です。画面ごとの受け入れ条件は[acceptance.md](docs/design/acceptance.md)、未確認・表示制約を含む結果は[受け入れ報告](docs/acceptance-report.md)にまとめています。

## 公開API

ベースURLは`http://localhost/api/v1`です。**GETは認証不要、POST・PUT・DELETEは有効なSanctum Bearerトークンが必要**です。Webへのログインだけでは書き込めません。PUT・DELETEは現在の書籍所有者に限定します。

| メソッド | パス | 内容・正常時のステータス |
|---|---|---|
| GET | `/api/v1/books` | 一覧・検索・ジャンル絞り込み・ページ指定。200 |
| GET | `/api/v1/books/{book}` | 書籍・ジャンル・全レビュー・平均評価・件数。200 |
| POST | `/api/v1/books` | 認証利用者を所有者として登録。201 |
| PUT | `/api/v1/books/{book}` | 本人の書籍とジャンル集合を更新。200 |
| DELETE | `/api/v1/books/{book}` | 本人の書籍と関連データを削除。204、本文なし |

一覧は`keyword`（タイトル・著者の部分一致）、`genre_id`、`page`、`per_page`（1〜100、既定20）を受け付けます。

```sh
curl --get 'http://localhost/api/v1/books' \
    -H 'Accept: application/json' \
    --data-urlencode 'keyword=コード' \
    --data-urlencode 'per_page=5'
```

書き込みでは`Authorization: Bearer <token>`、`Accept: application/json`、`Content-Type: application/json`を付けます。POST・PUTの必須項目は以下です。**Webと異なり、APIではISBN・出版日も必須**です。

| 項目 | 条件 |
|---|---|
| title / author | 文字列、各255文字以内 |
| isbn | 未使用の半角数字13桁の文字列。更新時は対象書籍自身を一意性検証から除外 |
| published_date | 実在する日付、`YYYY-MM-DD` |
| genres | 実在するジャンルIDのJSON整数配列、1件以上・重複なし |

`description`・`image_url`は任意です。`user_id`を送っても無視し、所有者を認証利用者へ固定します。成功JSONは`data`に入り、一覧には`links`・`meta`も付きます。未認証401、他人の更新・削除403、対象なし404、入力不正422です。完全な入力・エラー契約は[公開API設計](docs/design/permissions-api.md#公開api)を参照してください。

### APIトークンの管理

初期SeederはAPIトークンを発行しません。書き込みを使う場合は、対象環境と利用者を指定して開発側に発行を依頼します。利用者向けの発行画面・APIはありません。有効期限は作成から30日です。

管理側はコンテナ内でUserの`createToken('用途名', ['*'])`を使って個別に発行し、平文トークンは受渡し時だけ扱います。更新は新規発行と旧トークンの個別失効、失効は対象利用者の`tokens()`関連から対象IDだけを削除します。詳細は[管理手順](docs/design/permissions-api.md#issue-33のトークン管理手順案)と[認証・期限](docs/design/permissions-api.md#issue-33の認証構成期限の方式案)を参照してください。

## テストと整形

初回構築後、Sailコンテナで実行します。テストは[.env.testing](.env.testing)と[phpunit.xml](phpunit.xml)を使い、MySQLの専用DB`testing`を対象にします。接続情報を変えた場合はテスト設定も合わせてください。開発用の`bookshelf_app`をテスト対象にしません。

```sh
./vendor/bin/sail composer test
./vendor/bin/sail pint --test
```

`composer test`はtesting設定のキャッシュをクリアしてから全件を実行します。個別に実行する場合は`./vendor/bin/sail artisan test --env=testing`です。PHPを整形するときは、変更したファイルだけを指定します。

```sh
./vendor/bin/sail pint app/Http/Middleware/RedirectIfAuthenticated.php bootstrap/app.php
./vendor/bin/sail pint --test
git diff --check
```

2026-12-22の記録では、権限修正後の全テストが577件成功・18,804アサーション、続く整形後のPintが150ファイル成功です。全件テストは整形前の実行で、カバレッジは今回未測定です。実行順・条件・未確認範囲は[受け入れ報告](docs/acceptance-report.md#テスト整形環境の確認結果)を参照してください。

### 競合テスト用のMySQL権限

競合テストは`performance_schema.data_lock_waits`と`information_schema.innodb_trx`をJOINし、子プロセスが先行トランザクションのロックを待っていることを観測します。[MySQLのdata_lock_waits定義](https://dev.mysql.com/doc/refman/8.4/en/performance-schema-data-lock-waits-table.html)に従う対象表のSELECTに加え、[INNODB_TRXの参照](https://dev.mysql.com/doc/refman/8.4/en/information-schema-innodb-trx-table.html)に必要なPROCESSを使います。これはローカルの検証用権限で、PROCESSにより他セッションのトランザクション情報も参照できます。

[初期化SQL](docker/mysql/20-grant-test-lock-observation.sql)は、公開テスト設定の`'sail'@'%'`へ次の権限だけを追加します。`performance_schema.*`全体へのSELECTや、GRANT OPTIONは付けません。

```sql
GRANT SELECT ON performance_schema.data_lock_waits TO 'sail'@'%';
GRANT PROCESS ON *.* TO 'sail'@'%';
```

ComposeでこのSQLを`/docker-entrypoint-initdb.d/20-grant-test-lock-observation.sql`へ読み取り専用マウントします。[公式MySQLイメージ](https://hub.docker.com/_/mysql)は新規データディレクトリの初期化時に実行するため、新規ボリュームではSailのtesting DB準備に続いて付与されます。DB利用者名を変更する場合は、SQLのアカウントと.env.testingの接続先も合わせて変更してください。

既存ボリュームでは初期化SQLが自動再実行されません。既存の`'sail'@'%'`を確認したうえでroot接続から一度適用します。以下は.env.exampleの公開ローカル設定を使う例です。保護対象.envを読み込まず、SQLを標準入力で渡します。

```sh
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e MYSQL_PWD=password mysql mysql --user=root \
    < docker/mysql/20-grant-test-lock-observation.sql
```

GRANTはMySQLのシステムDBへ保存されるので、同じ`sail-mysql`ボリュームを再利用するコンテナ再作成後も保持されます。SQLは再適用可能で、FLUSH PRIVILEGESやDB再初期化は不要です。ボリュームを削除して適用し直す操作は行いません。

適用後はテスト用利用者の権限と両方の参照を確認し、Compose経由で全テストを実行します。

```sh
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e MYSQL_PWD=password mysql mysql --user=sail --execute="SHOW GRANTS; SELECT COUNT(*) FROM performance_schema.data_lock_waits; SELECT COUNT(*) FROM information_schema.innodb_trx;"
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e APP_ENV=testing laravel.test php artisan test --env=testing
```

### AIエージェントによる実行

上のSail手順は環境を構築・操作する人向けです。AIエージェントは[AGENTS.md](AGENTS.md)に従い、Sailや子プロセスからも保護対象.envを読まない方法を使います。起動済みコンテナでの例です。

```sh
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e APP_ENV=testing laravel.test composer test
docker compose --env-file .env.example -f compose.yaml exec -T \
    laravel.test ./vendor/bin/pint --test
```

### カバレッジ

pcovが有効な環境で測定できます。応用機能を含む目標は80%以上です。

```sh
./vendor/bin/sail php -d pcov.enabled=1 -d pcov.directory=/var/www/html/app \
    artisan test --env=testing --coverage --min=80
```

## 中身の地図

| 場所 | 役割 |
|---|---|
| [routes/web.php](routes/web.php) / [routes/api.php](routes/api.php) | 画面と書籍APIの経路 |
| app/Http/Controllers/ | 画面・APIの処理を受け付ける入口 |
| app/Actions/ | 読書計画の保存、関連削除、日次処理などの処理単位 |
| app/Http/Requests/ / app/Http/Resources/ | 入力検証とAPIのJSON出力 |
| app/Models/ / app/Policies/ | 関連データと書籍・レビュー・計画の本人制限 |
| app/Support/ | 評価順・ランキング・本人レポートの集計 |
| app/Notifications/ / app/Console/ | DB通知、日次Command、Schedule登録 |
| resources/views/ | Blade画面と共通部品。完成済み画面の保護条件はAGENTS.mdを参照 |
| database/migrations/ / database/seeders/ | テーブル定義と依存順の初期データ投入 |
| tests/Feature/ / tests/Unit/ / tests/Support/ | 機能・競合・API・初期データの自動テストと同期用処理 |
| [compose.yaml](compose.yaml) / [.env.example](.env.example) / docker/mysql/ | コンテナ構成、公開設定例、MySQLの初期化SQL |
| [docs/design/](docs/design/README.md) | 機能・画面・認可・DB・処理の正本。確認はこの案内から始める |
| [docs/acceptance-report.md](docs/acceptance-report.md) / [uat-shots/](uat-shots/) | 受け入れ状態、検証条件、出力・画面証拠 |

書籍とジャンルは多対多で、書籍にレビュー・お気に入り・読書計画が紐付きます。いいねはレビューに紐付き、通知はLaravel標準のDB通知です。列・外部キー・削除制約は[データ設計とER図](docs/design/data.md)を参照してください。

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
| ISBN補完 | 取得中も手編集・保存でき、保存時点の画面値を使用。後着の成功応答は対象項目を上書きするため、反映後に確認して保存。0件・失敗時は入力を維持し手入力へ切り替え可能 |
| 計画の書籍候補0件 | 書籍一覧へ戻り「計画に登録できる書籍がありません。先に書籍を登録してください。」をerror枠へ表示。書籍登録後に作成画面へ入り直す |
| 同内容の複数POST | WebのISBN空欄を含め別要求として扱う。タイトル・著者一致だけでは拒否せず、入力されたISBNの一意性を維持 |
