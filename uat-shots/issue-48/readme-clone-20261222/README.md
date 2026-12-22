実施日: 2026-12-22（Asia/Tokyo）

# READMEの別clone検証（Issue #48）

GitHubの`chore/handover`を新規フォルダへcloneし、READMEの「動かす」のコマンドと「ひととおり触ってみる」の道順を確認した。README・アプリコード・Composeは修正していない。

## 対象と判定範囲

- clone先: `/Users/dev/Sites/LaravelProject/bookshelf-handover-check-20261222/bookshelf-app`
- 取得元: `https://github.com/Tomoyuki-Kuge/bookshelf-app.git`
- ブランチ: `chore/handover`
- HEAD: `065645bad12fd0567c6c99f1449cf61d2badc9ee`
- ブラウザー: Playwright MCPの専用コンテキスト`readme-handover-20261222`。検証用cloneのURLだけを操作した。
- 構築は**条件付きで到達**。Sailのビルドはツール実行環境の通信制約で中断した。次の起動コマンドは既存のローカルイメージを利用して成功したため、イメージのない端末での初回構築成功とは判定しない。
- 画面の主要7段階は到達。任意のISBN外部取得、DB内部の関連行削除の全件照合は未確認。
- 自動テスト・Pint・カバレッジは今回の依頼範囲に含めず、再実行していない。

## READMEに従った設定編集

既存環境が80・3307・8080・5173番を使用していた。READMEに記載されたUID/GIDの調整・別cloneのプロジェクト名・公開ポートの変更を、新規cloneの設定に適用した。

| 設定 | 今回の値 |
|---|---|
| WWWUSER / WWWGROUP | `501` / `20`（ホストの`id -u`・`id -g`） |
| COMPOSE_PROJECT_NAME | `bookshelf_trial_20261222` |
| APP_URL / APP_PORT | `http://localhost:18080` / `18080` |
| FORWARD_DB_PORT | `13307` |
| FORWARD_PHPMYADMIN_PORT | `18081` |
| VITE_PORT | `15173` |

設定編集は公開の`.env.example`を材料にしたファイル編集用スクリプトで行った。これはREADME本文が指示する編集の実施方法であり、構築の失敗を補うための追加設定ではない。元の作業フォルダの保護対象.envは読まず、編集していない。新規cloneのキー生成はREADMEにあるArtisanコマンドで実行した。キーや設定ファイル本体は証拠へ収録しない。

## 「動かす」の実行結果

以下は実行順。コードブロック内のコマンドは変更していない。cloneだけは利用者の指定どおり`-b chore/handover`と検証先パスを指定し、READMEのclone行を実行済みとして扱った。複数行の`docker run`はREADMEどおり一つのコマンドとして実行した。

| 順 | 実行したコマンド・操作 | 実際の結果 |
|---|---|---|
| 1 | `git clone -b chore/handover https://github.com/Tomoyuki-Kuge/bookshelf-app.git /Users/dev/Sites/LaravelProject/bookshelf-handover-check-20261222/bookshelf-app` | 終了コード0。上記HEADを取得 |
| 2 | `cd bookshelf-app` | 終了コード0。親フォルダは`bookshelf-handover-check-20261222` |
| 3 | `cp .env.example .env` | 終了コード0。その後、README本文どおり上表の設定を編集 |
| 4 | READMEの`docker run --rm`によるComposer初回インストール | 終了コード0。115パッケージをインストール。PSR-4警告あり |
| 5 | `./vendor/bin/sail build laravel.test` | 通信制約で中断。権限付きで同じコマンドを再試行しても同じ結果。終了コードはツールから取得できず |
| 6 | `./vendor/bin/sail up -d --wait` | 終了コード0。新規network・DB volume・3コンテナを作成し、3サービスがHealthy |
| 7 | `./vendor/bin/sail composer install` | 終了コード0。依存追加なし、package discovery完了。PSR-4警告あり |
| 8 | `./vendor/bin/sail composer check-platform-reqs --lock` | 終了コード0。PHP 8.5.13および表示された全要件がsuccess |
| 9 | `./vendor/bin/sail artisan key:generate` | 終了コード0。`Application key set successfully.` |
| 10 | `./vendor/bin/sail artisan migrate --seed` | 終了コード0。マイグレーション8件DONE、Seeder完了 |
| 11 | `./vendor/bin/sail npm ci` | 終了コード0。116パッケージ追加、117パッケージ監査、`found 0 vulnerabilities` |
| 12 | `./vendor/bin/sail npm run build` | 終了コード0。Vite 8.3.8、4 modules transformed、356ms。manifest・CSS・JSを生成 |
| 13 | 書籍一覧とphpMyAdminをブラウザーで開く | `http://localhost:18080/`で一覧表示。`http://localhost:18081/`でMySQLへの接続表示。[phpMyAdmin画像](01_phpmyadmin.png) |
| 14 | `./vendor/bin/sail stop` | 終了コード0。検証用3コンテナがStopped |
| 15 | `./vendor/bin/sail up -d --wait` | 終了コード0。検証用3サービスがHealthy |
| 16 | `./vendor/bin/sail artisan schedule:work` | 別ターミナルで起動。`Running scheduled tasks every minute.`。日本時間20:00に日次処理のDONEを観測。検証後Ctrl+Cで停止、終了コード130 |
| 17 | `./vendor/bin/sail artisan reading-plans:daily` | 終了コード0、標準出力なし。後続の画面で期限切れ更新と山田宛て3種通知を確認 |

手順16は継続実行する指示のため、起動したまま別ターミナルで手順17へ進んだ。実際の定期実行は手動実行より後だった。`npm run dev`はREADMEが`npm run build`の代替とする任意の開発手順なので実行していない。

Composer初回コマンドは次の記載をそのまま使用した。

```sh
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
    composer:2.11.3 install --no-scripts --ignore-platform-req='ext-*'
```

Scheduleの観測出力は次のとおり。表示時刻11:00:00はUTCで、日本時間20:00:00に対応する。

```text
2026-12-22 11:00:00 Running ['artisan' reading-plans:daily] ..... 113ms DONE
⇂ '/usr/bin/php8.5' 'artisan' reading-plans:daily > '/dev/null' 2>&1
```

## 詰まった箇所・警告・書いていない操作

| 区分 | 観測した事実 | 必要なこと・今回の扱い |
|---|---|---|
| 構築の中断 | ビルドの応答取得時、ツールが`Network access to "auth.docker.io" was blocked: domain is not on the allowlist for the current sandbox mode.`を返した。権限付き再試行も同じ | 実行環境側でDocker認証サーバーへの通信が許可される必要がある。アプリやREADMEの設定不足による失敗とは判定しない。代替のビルドコマンド・イメージ設定は追加せず、記載された次の`up`を実行した |
| 検証条件の制約 | `up`はローカルにある`sail-8.5/bookshelf-app`イメージで成功 | ビルド中断を解消したとは扱わない。ローカルイメージのない環境の構築は未確認 |
| Composer警告 | `Tests\Support\SeederRandomControl`が`tests/Support/SeederRandomProcess.php`にありPSR-4に適合しないためSkipping。初回・通常installとも終了コード0 | 修正・追加コマンドは実行していない。今回の起動・道順は続行できた |
| phpMyAdmin警告 | 環境保管領域が完全に設定されておらず、一部拡張機能が無効との表示。SQLデバッグ情報取得エラー表示もあり | MySQL接続とDB一覧は表示できた。拡張機能の設定は追加していない |
| READMEに明記されていないUI操作 | ログアウトのリンクは、画面右上の利用者名ボタンを押すと現れる | 山田→鈴木、鈴木→山田の切り替え時に利用者名メニューを開いた |
| READMEに明記されていないUI操作 | ジャンル・書籍の削除で「本当に削除しますか？」の確認ダイアログが出る | 確認用データの削除、および検証用DBの紐付きジャンル削除拒否確認でOKを押した |
| 操作ツールのエラー | 再描画後の古い要素参照、CSS指定が一致しない／複数要素へ一致、状態絞り込みの画面遷移中にスナップショット取得が競合 | 最新スナップショットを取得し、そこに表示された要素参照で操作した。直接HTTP・DB更新・JavaScriptによる送信の代用はしていない。README外のアプリ操作手順として数えない |

READMEにない依存追加、chmod、キャッシュクリア、手動GRANT、DB再初期化等の構築手順は実行していない。作業用の設定ファイル編集・状態確認・証拠保存は行った。設定値の変更自体はREADME本文に記載済みである。今回の到達範囲では追加の構築手順が必要だった事実は確認されなかったが、ビルド未完了のため初回構築全体で追加手順不要とは断定しない。

## 「ひととおり触ってみる」の結果

判定は画面で観測できた範囲に限定する。操作の対象書籍は山田が今回作ったID12、レビューは山田ID30・鈴木ID31、確認用ジャンルはID11、確認用計画はID7だった。IDを固定して操作せず、表示されたリンクから辿った。

| 道順 | 判定 | 観測した根拠・証拠・未確認範囲 |
|---|---|---|
| 1. 本を探す | 満たす | ゲストの1ページ目10冊・合計11件、2ページ目1冊を確認。[1ページ目](02_books_page1.png)・[2ページ目](03_books_page2.png)。タイトル「猫」＋小説＋タイトル順で1件、著者「夏目漱石」＋小説＋評価順で2件。[タイトル検索](04_title_search.png)・[著者検索](05_author_search.png)。[詳細](06_guest_detail.png)と[ランキング10冊](07_ranking.png)をリンクから開けた |
| 2. 本を登録する | 満たす（手入力の道順） | 山田の初期メール・passwordでログイン。タイトル・著者・技術書だけを入力し、ISBN・出版日空欄で登録。[入力](08_book_form_blank_isbn.png)・[登録成功／未登録表示](09_book_created.png)。タイトルを編集し更新成功。[編集結果](10_book_updated.png)。任意のISBN外部取得は使っていない |
| 3. レビューとお気に入り | 満たす | 評価4・コメントで投稿、コメント編集成功。[投稿](11_review_posted.png)・[編集](12_review_updated.png)。いいね0→1→0。[追加](13_review_liked.png)・[解除](14_review_unliked.png)。お気に入り追加後の一覧に対象本を確認し、そのカードの解除操作で対象が消えた。[追加](16_favorite_added.png)・[一覧](17_favorites_list.png)・[解除](18_favorite_removed.png)。[追加前の状態](15_before_favorite.png)も保持 |
| 4. 別の利用者で開く | 満たす（画面の本人制限） | ログアウトして鈴木でログインし、同じ本を一覧から開いた。山田の書籍・レビューの編集／削除が非表示。[他者表示](19_other_user_controls.png)。鈴木自身は評価3で投稿・コメント編集できた。[投稿](20_suzuki_review_posted.png)・[編集](21_suzuki_review_updated.png)。直接の他者更新・削除リクエストによる403は今回未確認 |
| 5. ジャンルとレポート | 満たす（画面） | 鈴木で未使用の確認用ジャンルを登録・改名・削除。[登録](22_genre_created.png)・[改名](23_genre_updated.png)・[削除](24_genre_deleted.png)。本が2冊紐付く技術書への削除操作は「このジャンルには書籍が紐付いているため削除できません。」と拒否し、行が残った。[拒否](36_linked_genre_rejected.png)。この拒否確認は道順7の片付け後に補足実施。本人レポートは総レビュー6・読了6・平均2.5、評価分布1/2/2/1/0件、書籍TOP5枠に1冊、ジャンルTOP5枠に5ジャンルを表示。[レポート](25_suzuki_report.png)。内部集計の独立再計算は未実施 |
| 6. 読書計画と通知 | 満たす（今回の送信済み分岐） | 山田に切替え、初期5計画と期限切れ1件の絞り込みを確認。[全件](26_initial_plans.png)・[絞り込み](27_plan_filter_overdue.png)。対象本へ期日12/23で作成、12/24へ変更、読了して完了日12/22を確認。[作成](28_plan_created.png)・[変更](29_plan_updated.png)・[完了](30_plan_completed.png)。動かす手順で日次処理済みなので再実行せず、既存の3日前・当日・3日後通知を確認。[3種通知](31_notifications_unread.png)。3日後通知を既読にし、成功文言・未読表示消滅・バッジ3→2を確認。[既読結果](32_notification_read.png)。DBのread_at値は未照合 |
| 7. 確認用データを片付ける | 満たす（書籍・計画・ジャンルの画面確認） | 山田で確認用の本を削除し、一覧に削除成功を表示。[削除](33_book_deleted.png)。対象計画が消えて山田の初期5計画だけになり、技術書ジャンル本体が残り冊数3→2になった。[計画](34_plan_cleanup.png)・[ジャンル](35_genres_preserved.png)。レビュー等のDB内部の関連行削除は未照合。いいね・お気に入りは道順3で解除済み、対象本の通知は未生成のため、それらの削除連鎖の実測結果とはしない |

## 終了時の状態

- 今回登録した書籍・ジャンルは画面から削除済み。対象計画の消滅を確認した。レビューの関連行をDBから取得して確認する追加コマンドは実行していない。
- 初期計画は日次処理で期限切れ更新され、山田の初期通知3件中1件は既読、未読2件の状態を残した。これは今回の検証結果であり初回投入直後ではない。
- `schedule:work`はCtrl+Cで停止済み。検証用の3コンテナと専用ボリュームは保持し、アプリは`http://localhost:18080/`で稼働した状態を残した。ボリューム削除・migrate:freshは実行していない。
- 元の環境の3コンテナも起動状態を維持。検証用DBは`bookshelf_trial_20261222_sail-mysql`として別に作成された。
- 新規cloneの`git status --short --branch`は`## chore/handover...origin/chore/handover`のみで、追跡対象の変更なし。
- 元の作業フォルダには、この報告とスクリーンショットだけを追加。README・アプリ・Blade・設計・Composeは変更していない。今回の記録は未コミット・未push。

## 後続の修正依頼への対応（2026-12-22）

上記は修正前READMEの検証記録として保持する。利用者の修正依頼を受け、同じ検証用cloneで`./vendor/bin/sail build laravel.test`を権限付きで再実行したが、`auth.docker.io`が実行環境の許可リストにないという同じツールエラーで中断した。通信制約は未解消で、ビルド成功には判定を変更していない。

元の作業フォルダのREADMEへ次を追記した。

- 初回構築にインターネット接続が必要なことと、通信制限のある環境での確認先。
- 各コマンドの成功を確認してから次へ進み、エラー時には停止すること。
- `auth.docker.io`への通信拒否時は環境管理者へ確認し、許可後に同じビルドコマンドを再実行すること。既存イメージでの起動成功とビルド成功を区別すること。
- 利用者名メニューからのログアウト、鈴木から山田への切り替え、削除ダイアログの確認操作。

READMEの構築コマンドとComposeは変更していない。追記したUI操作は上記の画面検証で実際に使った操作である。文書差分・見出し順・空白を静的確認し、アプリの自動テストや画面UATは再実行していない。通信許可リストの変更には、このリポジトリ外の実行環境側での対応が必要である。

## clone検証環境の片付け（2026-12-22）

利用者の掃除依頼により、検証専用プロジェクト`bookshelf_trial_20261222`の3コンテナ、DBボリューム`sail-mysql`、ネットワーク`sail`を削除した。プロジェクトのラベルで再確認し、コンテナ・ボリューム・ネットワークはいずれも0件だった。

検証用親フォルダ`/Users/dev/Sites/LaravelProject/bookshelf-handover-check-20261222`を別cloneごと削除し、パスの不存在を確認した。検証に使ったブラウザーの2タブも閉じた。元の環境の3コンテナは起動状態を維持している。

元リポジトリのREADME修正、本報告、36枚の画面証拠は保持した。上記の「終了時の状態」の稼働中・clone保持は検証終了時点の記録であり、この片付け後の状態ではない。
