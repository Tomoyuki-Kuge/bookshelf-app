# Bookshelf 書籍レビューアプリ

## 何のアプリか

本を登録し、感想と評価を共有できるWebアプリです。書籍を複数のジャンルで分類し、レビュー、お気に入り、いいね、評価ランキングから読みたい本を探せます。ブラウザ向けのBlade画面と、外部アプリケーション向けの公開JSON APIを備えています。

作成者：[Tomoyuki-Kuge](https://github.com/Tomoyuki-Kuge)

## できること

| 機能 | 利用できること |
|---|---|
| 書籍を読む | ログインせずに一覧・詳細・レビューを閲覧。書籍一覧は10冊ずつ表示 |
| 書籍を登録・管理する | ログインして登録し、複数ジャンルを選択。編集・削除は作成者本人のみ |
| レビューする | ログインして1〜5の評価とコメントを投稿。同じ本への複数投稿ができ、自分のレビューを編集・削除できる |
| いいね・お気に入り | レビューへのいいねと書籍のお気に入りを追加・解除。自分の投稿へのいいねも可能 |
| ジャンルを管理する | ログインして登録・編集・削除。全員共通のジャンルで、書籍が紐付いている間は削除できない |
| ランキングを見る | レビューのある本の評価上位10冊を公開。未丸め平均評価の降順、レビュー件数の降順、書籍IDの昇順で順位を決める |
| 公開APIを使う | 書籍の検索・ジャンル絞り込み・ページ指定・詳細取得・登録・更新・削除 |
| マイ読書レポート | 自分の全期間レビューから件数・読了冊数・平均・評価分布・書籍／ジャンルTOP5を表示 |
| 会員登録・ログイン | 自分のアカウントを作成できるほか、初期データの5人でも動作を確認できる |

範囲の正本は[機能一覧](docs/design/features.md#機能一覧)と[応用機能](docs/design/features.md#応用機能)です。Web検索、ISBN入力補助、API認証、マイ読書レポート、読書計画・通知も設計対象に含みます。実装・確認の進捗は[受け入れ条件](docs/design/acceptance.md)を参照してください。CSVなどの[対象外](docs/design/features.md#今回作らないもの)は別途扱います。

## 要件定義書外の決定事項

2026-12-08確認の[最新QA](docs/reference/bookshelf-spec/qa.html)による追加決定のメモです。QA履歴・保留事項は[questions.md](docs/design/questions.md)、各設計の担当範囲は[設計書の正本一覧](docs/design/README.md#文書ごとの役割)を参照してください。以下は設計上の決定であり、実装・検証済みを示しません。

- APIトークンは開発側の管理手順で利用者ごとに発行・更新・失効し、有効期限は30日とします。利用者向けの発行画面・APIは追加しません。Issue #33の[管理手順案](docs/design/permissions-api.md#issue-33のトークン管理手順案)と[期限の方式案](docs/design/permissions-api.md#issue-33の認証構成期限の方式案)を文書化し、2026-12-12に方式採用・実装着手の承認を受けました。運用確認の完了とは区別します。API書き込みの利用条件と管理操作は[公開API](#公開api)を参照してください。
- 業務日は`Asia/Tokyo`とし、日時はUTCで保存します。完了日は日本時間に変換して表示し、日付型の期日は時差変換しません。
- 日次バッチの停止期間に送れなかった通知は追送せず、復旧当日分だけを判定します。追加の重複対策・部分失敗方式は元QAで開発側へ委ねられています。2026-12-21の会話で重複防止・期日を戻した場合の再送抑止・計画単位の確定と初回障害時停止、および通知JSONのtarget_date追加を補足仕様として承認しました。元QAの必須指定とは区別し、同日の後続実装依頼で行ロック・ログ・終了コード・開始時業務日固定等の提示済み方式も採用し、実装着手を承認されました（[決定記録](docs/design/questions.md#issue-38の補足追加仕様の承認2026-12-21)）。
- 通知タイトルは3日前「読了予定日まであと3日です」、当日「本日が読了予定日です」、3日後「読了予定日から3日が経過しました」。本文は3日前・当日が「『{書名}』の読了予定日は{期日}です。」、3日後が「『{書名}』の読了予定日は{期日}でした。」とし、期日は`Y-m-d`で表します。
- 通知は送信時点の書名・期日を本文等へ保存し、後の書名・期日変更でも既存内容を更新しません。通知一覧は新しい順に全件表示し、同日時はID降順。保持期限による自動削除は行わず、計画の削除時は既読・未読を問わず関連通知も削除します。書籍削除に伴う計画削除にも同じ扱いを適用します。
- 既読通知を再操作しても最初の`read_at`を保持します。操作後は一覧へ戻り「通知を既読にしました。」を表示し、再描画時に未読件数を更新します。他タブへのリアルタイム反映は行いません。
- 存在しない読書計画IDは404とし、既存のエラー画面・文言を使います。
- レポートの星表示は平均を四捨五入した整数とします。書籍・ジャンルの同平均はレビュー件数降順、さらにID昇順。レビュー0件の平均は「-」とし、APIの未評価値は変更しません。
- 応用Seederは初回件数へ戻す処理を加えません。既存書籍の値・登録者を保持し、レビュー・計画は再実行で追加されます。初回の指定件数は新しい隔離DBで確認し、既存DBを破棄しません。
- ISBN自動入力は現在のフォーム動作を採用します。取得中も手編集・保存でき、保存時はその時点の画面値を使用します。後着の成功応答は対象項目を上書きするため、結果反映後に確認して保存します。外部検索が0件・失敗でも入力を維持し、手入力へ切り替えられます。
- 読書計画の書籍候補が0件なら書籍一覧へ戻し、既存error枠に「計画に登録できる書籍がありません。先に書籍を登録してください。」と表示します。書籍登録後、計画作成画面へ入り直します。
- WebのISBN空欄登録を含め、同じ内容の複数POSTは別々の要求として扱います。タイトル・著者の一致だけでは拒否せず、入力されたISBNの一意性は維持します。

## 動かす

GitとDocker Compose v2が使えるDocker環境を用意し、Dockerを起動してください。macOS・Linuxのターミナル、またはWindowsのWSL2上のシェルで実行します。PHP・Composer・Node.jsはコンテナを使います。

| 使用技術 | このリポジトリの構成 |
|---|---|
| PHP / Laravel | PHP 8.5系 / Laravel 10.x |
| 認証・画面 | Laravel Fortify / Blade / セッション認証 |
| DB | MySQL 8.4系、InnoDB、utf8mb4 |
| フロントエンド | Node.js 24系 / Vite / Tailwind CSS 3.4系 / Alpine.js |
| 開発・検証 | Docker Compose / Laravel Sail / phpMyAdmin / PHPUnit / Laravel Pint |

バージョンは[composer.json](composer.json)、[composer.lock](composer.lock)、[package-lock.json](package-lock.json)、[compose.yaml](compose.yaml)に基づきます。PHP 8.5とLaravel 10の組み合わせの対応範囲・検証方針は[設計書の開発環境](docs/design/README.md#開発環境)を参照してください。

1. リポジトリを取得し、開発用の環境設定を用意します。以下の`.env`の準備・編集は、環境を構築する人が行う手順です。

   ```sh
   git clone https://github.com/Tomoyuki-Kuge/bookshelf-app.git
   cd bookshelf-app
   cp .env.example .env
   ```

   `.env.example`の既定値は以下です。`.env`で接続先を確認し、ポートが使用中なら`APP_PORT`・`FORWARD_DB_PORT`を変更してください。ComposeはVite用の5173番も公開するため、使用中なら`.env`に未使用の`VITE_PORT`を指定します。phpMyAdminのポートは手順3で確認します。`WWWUSER`・`WWWGROUP`は、それぞれ`id -u`・`id -g`で確認したホスト側のIDに合わせます。

   ```dotenv
   APP_URL=http://localhost
   APP_PORT=80
   DB_CONNECTION=mysql
   DB_HOST=mysql
   DB_PORT=3306
   FORWARD_DB_PORT=3307
   DB_DATABASE=bookshelf_app
   DB_USERNAME=sail
   DB_PASSWORD=password
   ```

   アプリからDBへは`mysql:3306`、ホストのDBクライアントからは`127.0.0.1:3307`に接続します。Webポートを変更した場合は`APP_URL`にもそのポートを付けます。`.env`はGitへ追加しません。

   同じリポジトリを別の場所にもcloneし、両方のフォルダ名が`bookshelf-app`の場合は、初回起動前に`.env`へ環境ごとに異なる`COMPOSE_PROJECT_NAME`を指定してください。指定しないとComposeのプロジェクト名が重なり、停止中の環境を含め、既存コンテナやDBボリュームを共有することがあります。別clone用の例です。

   ```dotenv
   COMPOSE_PROJECT_NAME=bookshelf_readme_check
   ```

   この名前は次回起動時も同じ値を使います。複数環境を同時に起動する場合は、上記の公開ポートも環境ごとに分けてください。

2. clone直後は`vendor/`とSailがないため、最初の依存インストールを一時的なComposerコンテナで行います。[このComposerイメージはPHP 8.5ベース](https://github.com/composer/docker/blob/02e6f05ae4effb867a27ea968f667c613f610249/latest/Dockerfile)です。

   ```sh
   docker run --rm \
       -u "$(id -u):$(id -g)" \
       -v "$(pwd):/var/www/html" \
       -w /var/www/html \
       -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
       composer:2.11.3 install --no-scripts --ignore-platform-req='ext-*'
   ```

   この段階だけ拡張機能の要件確認とLaravelのスクリプト実行を省略し、Sailを配置します。PHPのバージョン要件は維持し、手順4でアプリコンテナの依存・拡張機能を確認します。

3. phpMyAdminは`compose.yaml`の`services`直下、`mysql`サービスの後に以下の内容を設定済みです。公開ポートを変更する場合は、`.env`に`FORWARD_PHPMYADMIN_PORT`を指定してください。

   ```yaml
   phpmyadmin:
       image: 'phpmyadmin:latest'
       ports:
           - '${FORWARD_PHPMYADMIN_PORT:-8080}:80'
       environment:
           PMA_HOST: mysql
           PMA_USER: '${DB_USERNAME}'
           PMA_PASSWORD: '${DB_PASSWORD}'
       networks:
           - sail
       depends_on:
           - mysql
   ```

4. アプリイメージを構築し、コンテナを起動します。以降もすべてリポジトリのルートから実行します。`--wait`でMySQLの起動完了を待ち、Sail内で通常の依存インストール・アプリキー生成・初期データ投入を行います。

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

   初回は5ユーザー・10ジャンル・11冊・各書籍2〜4件（計22〜44件）のレビュー・6件の読書計画と、お気に入り・いいねを投入します。内容は[初期データ仕様](docs/design/features.md#初期データ)を参照してください。

5. [アプリ：http://localhost](http://localhost)を開きます。DB管理画面は[http://localhost:8080](http://localhost:8080)です。phpMyAdminは`.env`の`DB_USERNAME`・`DB_PASSWORD`を使ってサーバー`mysql`へ接続します。公開ポートを変更した場合は、アクセス先のURLも合わせてください。

停止は`./vendor/bin/sail stop`、次回起動は`./vendor/bin/sail up -d --wait`です。通常の再起動で初期化やSeeder再実行は不要です。`migrate --seed`を繰り返すとレビューは毎回22〜44件、読書計画は毎回6件追加されるため、初回投入と区別してください。`migrate:fresh`や`down -v`は既存データを破棄する操作です。

画面のCSS・JavaScriptを開発する場合は、ビルドの代わりに`./vendor/bin/sail npm run dev`を別ターミナルで実行し続けます。ビルド済みアセットを使う場合、Viteの常時起動は不要です。

### 読書計画の日次処理

読書計画のMigrationが適用済みの環境では、`reading-plans:daily`が期限切れ更新→通知の順に処理します。Schedule登録は日本時間の毎日20:00です。手動実行と、ローカルでScheduleを継続起動する例は次のとおりです。

```sh
./vendor/bin/sail artisan reading-plans:daily
./vendor/bin/sail artisan schedule:work
```

後者は別ターミナルで継続実行します。Scheduleの登録だけでは定期起動しません。バッチは開始時の日本時間の業務日を使い、通知の重複を抑止します。最初の障害で停止し、確定済みの計画は保持します。終了コード1の場合は日次ログの段階・計画ID・例外種別を確認し、原因解消後に同じCommandを再実行します。翌日以降の再実行で過去分を追送しません。詳細は[実装方式](docs/design/behavior.md#issue-38の実装方式と着手承認2026-12-21)を参照してください。

上記は利用者向けの実行例です。AI作業時は[AGENTS.md](AGENTS.md)の.env保護と専用testing環境の条件に従います。今回の開発DBへの適用・実時間20:00の定期起動は未確認です。

## ログインする

[ログイン画面](http://localhost/login)で、次のいずれかのメールアドレスと共通パスワード`password`を入力します。[UserSeeder](database/seeders/UserSeeder.php)が作成する初期アカウントで、5人とも一般利用者です。

| 名前 | メールアドレス | 初めに試す用途 |
|---|---|---|
| 山田太郎 | yamada@example.com | 主要5シナリオの読書計画と、自分が所有する書籍の編集・削除を確認 |
| 鈴木花子 | suzuki@example.com | 期日5日後の読書計画と、山田からの編集拒否を確認 |
| 田中一郎 | tanaka@example.com | レビュー・いいねの相互操作を確認 |
| 佐藤美咲 | sato@example.com | お気に入りや入力エラー時の表示を確認 |
| 高橋健太 | takahashi@example.com | 別の利用者による書籍登録を確認 |

管理者用アカウントはありません。[会員登録](http://localhost/register)から新しい利用者も作成できます。上記の初期アカウントと共通パスワードはローカル確認用です。

Chromeでは、この初期パスワードでのログイン後に、Google パスワード マネージャーの「パスワードを変更してください」という警告が表示される場合があります。ローカル確認中に表示されたら「OK」でダイアログを閉じてからページを操作してください。ブラウザ側のダイアログが開いている間は、ページのクリック操作が進まないことがあります。

## ひととおり触ってみる

1. ログアウト状態で書籍一覧を開き、1ページ目の10冊と次ページの1冊を確認します。本の詳細でジャンル・レビュー・いいね数を見て、ランキングも開きます。
2. 山田太郎でログインします。本を1冊お気に入りに追加し、「お気に入り」で表示を確認します。レビューへいいねを付け、もう一度押して解除します。
3. 「書籍登録」で未使用の半角数字13桁のISBN、タイトル、著者、出版日、1つ以上のジャンルを入力して登録します。説明・画像URLは任意です。登録した本の詳細から編集し、変更が反映されることを確認します。その本もお気に入りに追加します。
4. 同じ本に評価1〜5とコメントを投稿し、自分のレビューを編集します。コメントは必須で1,000文字以内です。投稿したレビューにもいいねを付けます。
5. ログアウトし、鈴木花子で同じ本を開きます。山田太郎の書籍・レビューの編集／削除ボタンが表示されず、自分のレビューは投稿・編集できることを確認します。
6. 「ジャンル管理」で新しいジャンルを作り、名前を編集します。書籍と紐付けたジャンルは削除を拒否され、未使用のジャンルは削除できます。
7. 山田太郎へ戻り、手順3で登録した確認用の本を削除します。お気に入り一覧からその本が消え、ジャンル管理ではジャンル本体が残ることを確認します。書籍と一緒にレビュー・そのいいねも削除されます。

手動の確認項目は[受け入れ条件](docs/design/acceptance.md)、確認済み範囲と残件は[受け入れ報告](docs/acceptance-report.md)を参照してください。幅390pxではランキングの件数と評価の重なり、長いジャンル名で操作列のはみ出しが記録されており、AC-12-04は未達のままです。

GitHubから別cloneを作って行った初回構築と、この道順の画面確認は[README手順の確認報告](uat-shots/readme-clone-check/README.md)に記録しています。操作環境の中断・追加操作、DB内部の未確認範囲も同報告を参照してください。

## 公開API

ベースURLは`http://localhost/api/v1`です。GETの一覧・詳細は公開です。POST・PUT・DELETEには有効なSanctum Bearerトークンが必要で、PUT・DELETEは現在の書籍所有者だけが操作できます。WebログインのCookieだけでは書き込めません。CookieとBearerを併用してもBearerの利用者を採用します。

| メソッド | パス | 概要・成功時の応答 |
|---|---|---|
| GET | /api/v1/books | 一覧・キーワード検索・ジャンル絞り込み・ページ指定。200 |
| GET | /api/v1/books/{book} | 書籍・ジャンル・全レビュー・集計値の詳細。200 |
| POST | /api/v1/books | 書籍を登録し、保存後の詳細を返す。201 |
| PUT | /api/v1/books/{book} | 書籍とジャンル集合を更新し、詳細を返す。200 |
| DELETE | /api/v1/books/{book} | 書籍と関連データを物理削除。204、本文なし |

一覧は`keyword`（タイトル・著者の部分一致）、`genre_id`、`page`、`per_page`（1〜100、既定20）を指定できます。取得例：

```sh
curl --get 'http://localhost/api/v1/books' \
    -H 'Accept: application/json' \
    --data-urlencode 'keyword=コード' \
    --data-urlencode 'per_page=5'
```

書き込みには`Authorization: Bearer <token>`を付けます。POST・PUTはさらに`Accept: application/json`と`Content-Type: application/json`を付け、JSON本文に`title`・`author`・`isbn`・`published_date`・`genres`を指定します。`genres`の要素は実在するIDのJSON整数、出版日は`YYYY-MM-DD`です。PUTも必須項目を省略できません。Webで任意のISBN・出版日もAPIでは必須です。送信`user_id`は値・型・有無を問わず無視し、保存所有者は認証利用者へ固定します。所有者を移譲する入力は提供しません。

削除以外の成功データは`data`に入り、一覧には`links`・`meta`が付きます。不正JSONは400、未認証は401、他者の更新・削除は403、存在しない書籍は404、入力不正は422です。複合エラーの順序は400→401→404→403→422で、POSTは対象・所有者判定を省きます。完全な入力・JSON構造・エラー形式は[公開API仕様](docs/design/permissions-api.md#公開api)を参照してください。

### APIトークンの管理

発行・更新・失効は開発側の管理処理で行います。対象環境と利用者を確認してから、コンテナ内で標準のUserモデルとtokens関連を使って操作します。利用者向けの追加画面・APIはありません。

1. **発行**：対象利用者をメール等で一意に特定し、`$user->createToken('用途を識別する名前', ['*'])`で個別発行します。返り値の`plainTextToken`は受渡し時だけ扱い、文書・ログ・テスト出力に残しません。DBはハッシュだけを保持します。
2. **更新**：新しいトークンを発行・確認してから、旧トークンのIDと利用者の対応を照合し、`$user->tokens()->whereKey($oldTokenId)->delete()`で旧トークンだけを失効します。切替中は新旧が有効になり得ます。全トークンの一括削除は行いません。
3. **失効**：対象利用者とトークンIDを照合して同じ個別削除を行います。以後の書き込みは401です。保存処理との競合は[採用方式](docs/design/behavior.md#issue-33の判定保存方式案)に従います。
4. **期限**：通常発行では個別expires_atを指定せず、UTCの作成日時から43,200分で無効になります。期限ちょうどを含みます。期限切れ行の定期削除は追加していません。

管理操作の再現検証は`SanctumBookOwnershipTest::test_management_rotation_individual_expiry_and_expiry_after_recheck`で、テスト用利用者への発行・更新・旧トークン401・新トークン201・ハッシュ保存・個別期限を確認します。実運用トークンの発行・受渡しとは区別します。実行条件と結果は[Issue #33の検証記録](uat-shots/issue-33/README.md)に記録します。

## テストと整形

初回セットアップが済んだコンテナで、リポジトリのルートから実行します。テストは[.env.testing](.env.testing)と[phpunit.xml](phpunit.xml)を使い、MySQL 8.4の専用DB`testing`を対象にします。MySQLの初回起動時に作成されます。既存ボリュームにない場合は、管理者が既存データを保持したまま`testing`を作成し、テスト用ユーザーの権限を設定してください。

```sh
./vendor/bin/sail composer test
```

[composer.json](composer.json)のtestスクリプトがテスト設定のキャッシュをクリアしてから全テストを実行します。接続情報を変更した環境では、実行時の環境変数でテスト用DBの接続情報を合わせてください。開発用の`bookshelf_app`をテスト対象にしません。

PHPの整形は変更したファイルを指定します。以下のパスは整形対象に置き換えてください。

```sh
./vendor/bin/sail pint app/Http/Requests/BookRequest.php
./vendor/bin/sail pint --test app/Http/Requests/BookRequest.php
git diff --check
```

pcovが有効な環境では、カバレッジも確認できます。基本要件の目標は60%超です。

```sh
./vendor/bin/sail php -d pcov.enabled=1 -d pcov.directory=/var/www/html/app \
    artisan test --env=testing --coverage --min=60
```

既存の実行結果は[受け入れ報告](docs/acceptance-report.md)に記録しています。最新の全テストは368件・9,782アサーション成功、カバレッジ97.9%は先行する362件実行時の値です。

AIエージェントは[AGENTS.md](AGENTS.md)に従い、`.env`を直接・間接に読み書きしません。Sailも`.env`を読むため、起動済みコンテナでの検証には次のCompose直接実行を使います。Laravelとテスト子プロセスは`.env.testing`を選びます。

```sh
docker compose --env-file .env.example -f compose.yaml exec -T \
    -e APP_ENV=testing laravel.test composer test
docker compose --env-file .env.example -f compose.yaml exec -T \
    laravel.test vendor/bin/pint --test app/Http/Requests/BookRequest.php
```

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

## 中身の地図

| 場所 | 役割 |
|---|---|
| routes/web.php / routes/api.php | Web画面と公開APIの経路 |
| app/Http/Controllers/ | Webの処理。Api/配下に公開書籍API |
| app/Http/Requests/ / app/Http/Resources/ | 入力検証とAPIのJSON出力 |
| app/Models/ / app/Policies/ | データの関連と書籍・レビューの本人制限 |
| resources/views/ | 完成済みBlade画面・共通部品 |
| database/migrations/ / database/seeders/ | テーブル定義と責務別の初期データ |
| tests/Feature/ / tests/Unit/ | 機能・認証・API・関連・競合・初期データ等のテスト |
| [docs/design/](docs/design/README.md) | 機能・画面・API・DB・処理・確認事項・AC・テスト観点の正本 |
| [docs/acceptance-report.md](docs/acceptance-report.md) / [uat-shots/](uat-shots/) | 受け入れ状態と、各検証回の報告・画面証拠 |
| [compose.yaml](compose.yaml) / [.env.example](.env.example) | コンテナ構成と共有する設定例 |

業務データのER図です。`book_genre`・`favorites`・`review_likes`は専用IDと組の一意制約を持つ中間表です。列・型・削除制約の詳細は[データ設計](docs/design/data.md)を参照してください。

```mermaid
erDiagram
    users ||--o{ books : 登録
    users ||--o{ reviews : 投稿
    users ||--o{ favorites : お気に入り
    users ||--o{ review_likes : いいね
    books ||--o{ book_genre : 分類
    genres ||--o{ book_genre : 分類
    books ||--o{ reviews : レビュー
    books ||--o{ favorites : 登録対象
    reviews ||--o{ review_likes : いいね対象
```
