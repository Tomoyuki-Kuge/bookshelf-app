<!-- APIの配置・認可・入出力契約を管理する。 -->
# 権限・ルーティング・公開API設計

作成日: 2026-11-15 / 最終整理日: 2026-12-22

共通方針は[README.md](README.md)。本書はエンドポイント・認可・API入力／応答を正本として管理する。根拠と最新QAの回答状態は[questions.md](questions.md#資料と回答状態)。状態遷移・保存・バッチはbehavior.md、画面文言はscreens.md、DB・キャストはdata.mdを参照する。設計更新は実装・検証済みを示さない。

## 権限マトリクス

○=利用可、△=条件付き、×=その経路を提供しない。一般会員のみで管理者区分なし。

| 機能 | ゲスト（Web） | 認証済み利用者（Web） | API利用者 |
|---|:---:|:---:|:---:|
| F-01 会員登録 | ○ | × | × |
| F-02 ログイン | ○ | × | × |
| F-03 ログアウト | × | ○ | × |
| F-04 書籍一覧 | ○ | ○ | × |
| F-05 書籍詳細・レビュー閲覧 | ○ | ○ | × |
| F-06 書籍登録 | × | ○ | × |
| F-07 書籍編集 | × | △ | × |
| F-08 書籍削除 | × | △ | × |
| F-09 ジャンル紐付け | × | △ | × |
| F-10 ジャンル一覧 | × | ○ | × |
| F-11 ジャンル詳細 | × | ○ | × |
| F-12 ジャンル登録 | × | ○ | × |
| F-13 ジャンル編集 | × | ○ | × |
| F-14 ジャンル削除 | × | △ | × |
| F-15 レビュー投稿 | × | ○ | × |
| F-16 レビュー編集 | × | △ | × |
| F-17 レビュー削除 | × | △ | × |
| F-18 レビューへのいいね | × | ○ | × |
| F-19 お気に入り登録・解除 | × | △ | × |
| F-20 お気に入り一覧 | × | △ | × |
| F-21 評価ランキング | ○ | ○ | × |
| F-22 API書籍一覧 | × | × | ○ |
| F-23 API書籍詳細 | × | × | ○ |
| F-24 API書籍登録 | × | × | △ |
| F-25 API書籍更新 | × | × | △ |
| F-26 API書籍削除 | × | × | △ |
| F-27 初期データ投入 | × | × | × |
| F-28 基本テスト | × | × | × |
| AF-03 ISBN書籍情報取得 | × | ○ | × |
| AF-05 マイ読書レポート | × | △ | × |
| AF-06 読書計画CRUD・読了 | × | △ | × |
| AF-08 通知一覧・既読 | × | △ | × |

- 書籍の編集・削除はBookPolicyでbooks.user_id、レビューはReviewPolicyでreviews.user_idとログインIDが一致する場合のみ。GET編集・PUT更新・DELETEごとに判定し、画面の操作表示も一致させる。書籍作成者も他人のレビューは操作不可。
- Webの作成者・投稿者・お気に入り・いいね利用者は認証情報、対象は経路から決める。送信されたuser_id・book_id・review_idによる差し替えは採用せず、書籍更新では作成者、レビュー更新では投稿者と投稿先を維持する。いいねは本人限定のReviewPolicyを適用しない。
- F-09は登録時または本人の書籍編集時に付随する操作。F-14は書籍紐付きなし、F-19・20は自分の登録分のみ（書籍所有者でなくても可）。
- 認証済みで認証画面へ来た場合は `/`。APIのGET一覧・詳細は公開。API書き込みは有効なSanctum Bearerトークンを持つ利用者だけが行え、PUT・DELETEは現在の書籍所有者に限定する。WebへのログインだけではAPI書き込みの認証を満たさない。
- レポートは本人のレビュー、読書計画は本人所有、通知は本人宛てだけを対象にする。所有者・受信者IDを外部入力から選ばせない。計画の状態別操作可否は[読書計画と通知の認可](#読書計画と通知の認可)に従う。
- F-27・28は開発要件で利用者向け経路なし。実行環境の権限は未指定。○でも対象存在・入力検証を行う。複数レビュー・自分へのいいねは可。

### Issue #6の書籍管理接続（2026-11-25ユーザー承認）

books.store・edit・update・destroyをBookControllerへ接続し、登録・更新は共通BookRequestで検証する。既存のルート名・HTTPメソッドと上記認可を維持する。応用ではISBN・出版日のnullableとISBN取得を追加し、基本段階の必須条件は適用しない。処理方式は[書籍保存の補足](behavior.md#issue-6の書籍保存障害処理の補足2026-11-25ユーザー承認)を参照する。

### Issue #7のレビュー管理接続（2026-11-26ユーザー承認）

reviews.store・edit・update・destroyをReviewControllerへ接続し、投稿・更新はReviewRequestで検証する。既存経路と上記認可を維持し、[レビュー保存の補足](behavior.md#issue-7のレビュー保存削除の補足2026-11-26ユーザー承認)に従う。レビューAPI・独立投稿画面・回数制限は追加しない。

### Issue #8のレビューいいね接続（2026-11-26設計補足）

reviews.likeをReviewLikeControllerへ接続し、既存POST・ルート名・authを維持する。認証後に対象レビューを解決する。業務入力項目がないため専用FormRequestは追加しない。[いいね保存の補足](behavior.md#issue-8のレビューいいね保存競合処理の補足2026-11-26設計補足)と[表示・遷移](screens.md#sc-02-書籍詳細)に従う。いいねAPI・独立画面・追加パッケージ・DB定義の変更は行わない。実装・検証の完了を示すものではない。

## Webルーティング一覧

保存後の結果表示は [screens.md](screens.md#操作結果とエラーの扱い)、例外処理はbehavior.md。{book}・{genre}・{review}は主キー。

### Issue #2の接続段階（2026-11-20ユーザー承認）

Fortifyの自動ルート登録を無効にし、下表の認証5経路だけを接続する。パスワード再設定・確認・変更、メール認証、二要素認証、プロフィール変更等の追加経路は公開しない。標準機能と独自検証の分担は[認証処理](behavior.md#認証処理issue-2)、遷移・試行制限の表示は[screens.md](screens.md#認証の接続補足issue-2)を参照する。

この段階では `/` とGET `/books/create` の実データ読み取りだけを接続し、一覧は既存の順序・10件ページ分割・ジャンル・平均評価、登録フォームは既存ジャンルを渡す。その他の業務経路は下表の名前・引数・メソッド・認証と本人Policyを持つ骨組みとし、一時的な501を返す。501は開発中の未実装であり、完成仕様やQ-23の障害応答を変更しない。業務機能・API・Seederの完成は後続Issueで扱う。検証範囲は[単位2の接続段階](test_case.md#issue-2の接続段階)を参照する。

| メソッド | パス | ルート名／担当 | 機能 | 利用条件 | 正常時の画面・移動先 |
|---|---|---|---|---|---|
| GET | `/register` | `register` | F-01 | ゲスト向け | SC-13 |
| POST | `/register` | Fortify登録処理 | F-01 | ゲスト向け | 自動ログイン後 `/` |
| GET | `/login` | `login` | F-02 | ゲスト向け | SC-12 |
| POST | `/login` | Fortifyログイン処理 | F-02 | ゲスト向け | 元の保護ページ、なければ `/` |
| POST | `/logout` | `logout` | F-03 | 認証 | セッション破棄後 `/login` |
| GET | `/` | `books.index` | F-04 | 公開 | SC-01、10件/ページ |
| GET | `/books/create` | `books.create` | F-06・09 | 認証 | SC-03 |
| POST | `/books` | `books.store` | F-06・09 | 認証 | 登録した書籍詳細 |
| GET | `/books/{book}` | `books.show` | F-05 | 公開 | SC-02 |
| GET | `/books/{book}/edit` | `books.edit` | F-07・09 | 認証＋BookPolicy本人判定 | SC-04 |
| PUT | `/books/{book}` | `books.update` | F-07・09 | 認証＋BookPolicy本人判定 | 更新した書籍詳細 |
| DELETE | `/books/{book}` | `books.destroy` | F-08 | 認証＋BookPolicy本人判定 | `/` |
| GET | `/genres` | `genres.index` | F-10 | 認証 | SC-06 |
| GET | `/genres/create` | `genres.create` | F-12 | 認証 | SC-08 |
| POST | `/genres` | `genres.store` | F-12 | 認証 | ジャンル一覧 |
| GET | `/genres/{genre}` | `genres.show` | F-11 | 認証 | SC-07、10件/ページ |
| GET | `/genres/{genre}/edit` | `genres.edit` | F-13 | 認証 | SC-09 |
| PUT | `/genres/{genre}` | `genres.update` | F-13 | 認証 | ジャンル一覧 |
| DELETE | `/genres/{genre}` | `genres.destroy` | F-14 | 認証＋紐付きなし | ジャンル一覧 |
| POST | `/books/{book}/reviews` | `reviews.store` | F-15 | 認証 | 対象書籍詳細 |
| GET | `/reviews/{review}/edit` | `reviews.edit` | F-16 | 認証＋ReviewPolicy本人判定 | SC-05 |
| PUT | `/reviews/{review}` | `reviews.update` | F-16 | 認証＋ReviewPolicy本人判定 | 対象書籍詳細 |
| DELETE | `/reviews/{review}` | `reviews.destroy` | F-17 | 認証＋ReviewPolicy本人判定 | 対象書籍詳細 |
| POST | `/reviews/{review}/like` | `reviews.like` | F-18 | 認証 | 対象書籍詳細 |
| POST | `/books/{book}/favorites` | `favorites.toggle` | F-19 | 認証、自分の登録分 | 操作元の書籍詳細／お気に入り一覧 |
| GET | `/favorites` | `favorites.index` | F-20 | 認証、自分の登録分 | SC-10、10件/ページ |
| GET | `/ranking` | `ranking.index` | F-21 | 公開 | SC-11、最大10冊 |

- 一覧は `/` を採用しGET /booksは追加しない。POST /booksは登録用。固定のcreateパスは可変パスより先に解決し、GETで変更しない。
- 認可・入力IDの扱いは[権限マトリクス](#権限マトリクス)に従う。
- favorites.toggleの操作元・ページ補正は[screens.mdのSC-10](screens.md#その他の画面の差分)を参照する（Q-24）。

### 運用・開発用の補助経路

業務ルートとは別に、現行構成には以下の補助経路が登録される。CRUD表の業務操作やSC画面番号には含めない。

| メソッド | パス | 担当・ルート名 | 用途・利用条件 |
|---|---|---|---|
| GET | `/up` | RouteServiceProviderのClosure（名前なし） | 稼働確認。Web認証を要求せず、本文`OK`を返す。DBの接続確認は行わない |
| GET | `/_ignition/health-check` | Laravel Ignition・`ignition.healthCheck` | 開発用の診断補助。パッケージの利用条件に従う |
| POST | `/_ignition/execute-solution` | Laravel Ignition・`ignition.executeSolution` | 開発用の解決処理。パッケージの利用条件に従う |
| POST | `/_ignition/update-config` | Laravel Ignition・`ignition.updateConfig` | 開発用の設定処理。パッケージの利用条件に従う |

Ignitionの上記パスは既定の接頭辞`_ignition`の場合。2026-12-22に`.env.example`を使った起動で登録を確認した。パッケージが読み込まれる環境で登録され、RunnableSolutionsEnabledミドルウェアの判定により、`app.debug`が無効なら404、明示設定`ignition.enable_runnable_solutions`があればその値、それ以外はlocal／development環境でのみ利用可能となる。登録されていることと、各環境で実行可能であることを区別する。今回、各補助処理は実行していない。

### Issue #4の公開閲覧接続（2026-11-23ユーザー承認）

books.showをBookController::showへ接続し、既存のbooks.indexとSC-01・02を扱う。公開閲覧に本人Policyは課さず、編集・削除表示はBookPolicy・ReviewPolicyに任せる。

詳細GETのbookは数字列に制限し、モデルバインディングで対象を解決する。数字IDの不存在・削除済みは404。不正形式のGETは同パスのPUT・DELETEとの照合によるLaravel標準405とし、保護経路の制約や独自応答は追加しない。create先行・GET /booksを追加しない条件を維持する。取得方式は[公開閲覧の取得](behavior.md#公開閲覧の取得issue-4)、検証範囲は[単位4の接続段階](test_case.md#issue-4の接続段階)を参照する。

### Issue #5のジャンル管理接続（2026-11-25ユーザー承認）

genresの7経路をGenreControllerへ接続し、登録・更新は共通GenreRequestを使う。全会員共通の認可を維持し、所有者・管理者PolicyやジャンルAPIは追加しない。

認証後、genreの明示バインディング内で数字列を確認して主キー検索する。不正形式・不存在・削除済みは404。whereNumberで認証前に拒否せず、ゲストはログインへ誘導する。create固定経路を先に解決し、対象なしを更新入力の不正より優先する。

取得は[ジャンルの取得](behavior.md#ジャンルの取得issue-5)、入力・戻り先は[screens.md](screens.md#ジャンル入力の接続補足issue-5)、削除・競合は[ジャンル保存の補足](behavior.md#issue-5のジャンル保存削除の補足2026-11-25ユーザー承認)に従う。

### 応用のWeb経路

以下は提供Bladeの呼出先と[screens.mdの応用画面](screens.md#応用画面の項目接続条件)を接続する設計。Webセッションの `auth` を用い、`/api/v1/books` のBearer認証とは別に扱う。通常の保護画面はゲストをログインへ誘導し、Webの変更操作はCSRFを検証する。JSONを返すISBN取得は画面遷移や保存ではなく、フォームからの補完取得である。

#### Issue #30の仮接続（2026-12-06ユーザー承認）

共通ナビの描画に必要なGET `/reports`・`/reading-plans`・`/notifications`の3経路を、それぞれ既定の名前付きルートで先行定義する。Webの`auth`を適用し、通常のブラウザ操作ではゲストをログインへ誘導、認証済みはLaravel標準の503応答とする。専用Blade・新規文言・空の業務データを返す仮画面は追加しない。

この503は後続機能が未接続である間の一時応答であり、最終的な正常応答ではない。#34でreports、#35でreading-plans、#36でnotificationsを各実機能へ置き換える。本Issueでは共通ナビ描画・未読件数・認証を確認し、遷移先の機能完成やACを合格扱いにしない。他の応用経路・書き込み操作は先行公開しない。

#### Issue #34のレポート接続（2026-12-12ユーザー承認）

GET `/reports`（`reports.index`）をReportControllerへ置き換え、Webセッションの`auth`で認証した本人のレビューだけを集計する。利用者ID・期間をクエリから選択せず、本人の全期間を表示する。集計・表示の詳細は[data.md](data.md#マイ読書レポートのsql集計)・[SC-14](screens.md#sc-14-マイ読書レポート)に従う。集計障害を0件の正常表示へ置き換えず、既存の安全な共通500応答へ渡す。`/reading-plans`・`/notifications`の仮503は担当Issueまで維持する。

#### 最終的な経路契約

| メソッド | パス | ルート名／呼出先 | 認証・認可 | 正常時 |
|---|---|---|---|---|
| GET | `/books/isbn/{isbn}` | `books.isbn`（提供JavaScriptは固定パスを使用） | Web認証。ISBNの13桁半角数字検証。書籍更新の本人認可を代替しない | 補完JSON。取得だけではDB保存しない |
| GET | `/reports` | `reports.index` | Web認証・本人のレビューのみ | SC-14 |
| GET | `/reading-plans` | `reading-plans.index` | Web認証・本人の計画のみ | SC-15 |
| GET | `/reading-plans/create` | `reading-plans.create` | Web認証 | SC-16 |
| POST | `/reading-plans` | `reading-plans.store` | Web認証。所有者を認証情報から設定 | 計画作成。遷移・文言はAQ-09-11 |
| GET | `/reading-plans/{plan}/edit` | `reading-plans.edit` | Web認証＋ReadingPlanPolicy@update。completedは拒否 | SC-17 |
| PUT | `/reading-plans/{plan}` | `reading-plans.update` | Web認証＋ReadingPlanPolicy@update。completedは拒否 | 期日更新。遷移・文言はAQ-09-11 |
| POST | `/reading-plans/{plan}/complete` | `reading-plans.complete` | Web認証＋ReadingPlanPolicy@update。expired可・completed拒否 | 読了。遷移・文言はAQ-09-11 |
| DELETE | `/reading-plans/{plan}` | `reading-plans.destroy` | Web認証＋計画所有者。全状態で可 | 削除。遷移・文言はAQ-09-11 |
| GET | `/notifications` | `notifications.index` | Web認証・本人宛ての通知のみ | SC-18 |
| POST | `/notifications/{id}/read` | `notifications.read` | Web認証・通知の受信者本人のみ | 既読化。再送・遷移・文言はAQ-09-17 |

### 読書計画と通知の認可

Webセッションのauthを使い、通常の保護画面はゲストをloginへ誘導する。計画所有者・通知受信者は認証情報と対象の関連で決め、クライアントのuser_idを採用しない。IDを指定する各操作でも本人を確認する。

| 対象 | 認可・拒否 |
|---|---|
| 計画一覧 | 本人所有の計画のみ |
| 計画作成 | 認証利用者の計画として作成。status・completed_atを外部入力で指定させない |
| GET編集・PUT更新・POST読了 | ReadingPlanPolicy@update。本人かつcompleted以外。expiredの読了・期日変更を許可。完了後の再読了も403 |
| 計画削除 | 本人のみ、全状態で可 |
| 存在しない計画ID | 404。既存のエラー画面・文言に合わせる（AQ-06-04で今回決定） |
| 通知一覧・既読 | 本人宛て関連を起点に取得・更新。他人の通知を表示・更新せず、不存在は404 |

他人の計画操作は403。計画の期日不正・進行中重複は認可403ではなく入力項目エラーとし、表示先・文言は[screens.md](screens.md#読書計画の共通条件と経路sc-1517)。通知の対象解決の方式案は次節に分ける。再既読時の日時保持と計画不存在404の追加決定は[プロジェクトREADME](../../README.md#要件定義書外の決定事項)へ記録した。

### Issue #36の通知対象解決方式案（2026-12-15）

以下はQAの明示指定ではなく、文書補足時点では開発側の推奨案だった。2026-12-15のユーザー「実装お願いします」により本方式の採用・実装着手が承認された。検証完了とは区別する。GET・POSTともWeb認証を維持し、既読対象は認証利用者の`notifications()`関連（受信者のmorph型とID）からUUIDで解決する。全通知から取得して受信者を外部入力で選ぶ方式は使わない。

UUIDの形式を確認してから検索し、本人関連で対象が見つからない他人宛て・別morph型・不存在・削除済みのIDは404とする案を推奨する。不正形式も404とし、数値への強制変換はしない。これは本人関連からの対象解決を具体化する方式案で、他人の通知への404が仕様書に明記されているという意味ではない。送信されたuser_id・read_at・dataは更新値として採用しない。既読処理と再送は[保存方式案](behavior.md#issue-36の既読更新方式案2026-12-15)を参照する。

### ISBN取得の入出力

GET /books/isbn/{isbn}はWeb認証付きの補完取得。保存はしない。成功JSONの最上位にtitle・author・published_date・description・image_urlを返し、公開書籍APIのdata包装と区別する。失敗は提供JavaScriptが読むerrorキーで返す。

| 条件 | HTTP | error本文 |
|---|---|---|
| ISBNが13桁でない | 400 | ISBNは13桁で入力してください。 |
| 13文字だが半角数字以外を含む | 400 | ISBNは半角数字で入力してください。 |
| 該当書籍なし | 404 | 書籍が見つかりませんでした。 |
| Google Booksのクォータ超過 | 429 | 取得回数の上限に達しました。時間をおいて再度お試しください。 |
| API通信エラー・その他の取得障害 | 500 | 書籍情報を取得できませんでした。手入力するか、時間をおいて再度お試しください。 |
| ISBN取得時にWeb認証が失効・未認証 | 401 | ログインの有効期限が切れました。再度ログインしてください。 |

AQ-09-04に従い、形式不正を422、外部障害等を502／503／504に変更しない。2026-12-10のユーザー追加決定により、非数字400・429／500の文言・ISBN取得専用401のerrorと文言を確定した。認証判定を先に行い、未認証も同じ401とし、公開API用のmessage形式や他のWeb経路へ転用しない。成功時のtitle・author・description・image_urlは文字列またはnull、published_dateは実在するYYYY-MM-DD文字列またはnullとする。取得値の欠落はフォームの空欄相当へ接続し、出版日nullでは既存の出版日欄を維持する。候補選定・著者連結・取得値と外部障害の分類・FormRequestの400変換は[behavior.md](behavior.md#isbn取得の接続方式issue-32)と[取得結果の扱い](behavior.md#応用のgoogle-books連携と手動入力へのフォールバック)を参照する。取得失敗後もWeb認証が有効な場合に手動保存でき、認証失効時は再ログインが必要。

## 公開API

### 共通契約・経路

シート3行5に従い、API Controllerは`App\Http\Controllers\Api\V1`（`app/Http/Controllers/Api/V1/`）へ配置する。共通の`BookResource`・`BookCollection`は`App\Http\Resources`に維持し、URL・ルート名・JSON構造は変更しない。

既存の5本を維持し、GETの2本は公開、POST・PUT・DELETEは `auth:sanctum` による認証とBearerトークン必須の契約へ変更する。利用者向けトークン発行APIや、ジャンル・レビュー・お気に入り・計画・通知のAPIは今回追加しない。トークンの運用は[Sanctum認証と所有者Policy](#sanctum認証と所有者policy応用)に従う。

BookResourceを使い、成功本文はdataに包む。一覧はlinks・meta、削除204は本文なし、エラーでフォームへリダイレクトしない。要求ヘッダーは `Accept: application/json`、POST・PUTは `Content-Type: application/json`。書き込みには `Authorization: Bearer <token>` を要求する。基本Q-22の成功構造・ページ仕様を維持する。物理NULL許容と、POST・PUTでISBN・出版日を必須とする入力契約を区別する。

| API／機能 | メソッド・エンドポイント | 認証 | 認可・所有者 | 入力 | 成功 | 業務上のエラー |
|---|---|---|---|---|---|---|
| AP01／F-22 | GET `/api/v1/books` | 不要・公開 | 所有者で絞り込まない | 一覧クエリ | 200、書籍配列＋ページ情報 | 422 |
| AP02／F-23 | GET `/api/v1/books/{book}` | 不要・公開 | 所有者で絞り込まない | 書籍ID | 200、書籍・ジャンル・レビュー・集計 | 404 |
| AP03／F-24 | POST `/api/v1/books` | `auth:sanctum`＋有効なBearer | 既存所有者の対象なし。保存所有者は `Auth::id()` | 書籍JSON | 201、保存後の詳細と同じ構造 | 401・422 |
| AP04／F-25 | PUT `/api/v1/books/{book}` | `auth:sanctum`＋有効なBearer | BookPolicyのupdateで現在の所有者を確認。保存所有者は `Auth::id()` | 書籍ID＋書籍JSON | 200、保存後の詳細と同じ構造 | 401・403・404・422 |
| AP05／F-26 | DELETE `/api/v1/books/{book}` | `auth:sanctum`＋有効なBearer | BookPolicyのdeleteで現在の所有者を確認 | 書籍ID、ボディなし | 204、本文なし | 401・403・404 |

### Sanctum認証と所有者Policy（応用）

- POST・PUT・DELETEでBearerがない・不正・期限切れ・失効済みの場合は **401 Unauthorized**。HTMLのログイン画面へリダイレクトしない。[Laravel 10 Sanctumの公式説明](https://laravel.com/docs/10.x/sanctum#protecting-routes)ではセッションCookieとトークンの双方を認証できるため、`auth:sanctum` の指定だけでBearer限定が満たされると判断しない。Cookieのみ、Cookieと無効Bearerの組合せは401。有効Bearerの利用者BとCookieの利用者Aが異なる場合もBを認証主体とし、Policyの利用者・ `Auth::id()` をBへ一致させる。具体的なguard構成は下記のIssue #33方式に従い、Sanctum 3.3.3で検証した。2026-12-12にIssue #33でSanctum依存・User trait・標準トークンMigrationとBearer限定認証を実装・検証した。[検証記録](../../uat-shots/issue-33/README.md)参照。開発DBへの適用とは区別する。
- 認証済みでも既存書籍の `books.user_id !== Auth::id()` なら、PUT・DELETEをBookPolicyで **403 Forbidden** とする。対象不存在は404。異常が重なった際の評価順はQAでは指定されていない。開発側でMiddleware・Policy・FormRequestの順を設計する。具体的な順序をQA確定事項とせず、[behavior.md](behavior.md#応用apiの判定と保存)で扱う。
- POST・PUTのボディの `user_id` は未指定・別人・不正な型・配列なども含めて無視し、必須検証や存在検証をしない。業務入力を許可した項目だけを保存に用い、保存用の `user_id` は必ず認証済みの `Auth::id()` へ強制する。PUTでは**現在の所有者を認可してから**保存値を構成し、他人の書籍を先に本人へ付け替えてPolicyを通してはならない。
- 保存時の対象再確認・排他・取消は[behavior.md](behavior.md#応用apiの判定と保存)へ集約する。
- 基本Q-18の「指定user_idへの登録者変更可」は履歴であり、応用では所有者移譲の入力を提供しない。APIが公開するのは書籍のGETであり、書き込みまで公開する意味ではない。

トークン発行・更新・失効は開発側の管理手順として記録する。利用者向けの追加経路は設けない。期限等の追加決定は[プロジェクトREADME](../../README.md#要件定義書外の決定事項)へ集約する（AQ-04-03）。実際の発行やトークン値の文書保存は今回行わない。

#### Issue #33の認証構成・期限の方式案

2026-12-12の文書補足後、ユーザーの実装依頼により以下の設定・起算点・処理中の期限判定を採用し実装着手を承認された。Bearer限定・30日期限のQA確定仕様と開発側の方式決定を区別する。検証完了は別途記録する。見出しの「方式案」は既存リンク維持のため保持する。

- `laravel/sanctum`は3.3.3を採用する。[公式依存定義](https://github.com/laravel/sanctum/blob/v3.3.3/composer.json)のLaravel 10・PHP制約と既存Laravel 10.50.4を照合した。PHP 8.5での動作保証は依存制約だけで判断せず、承認後に指定環境で依存解決・全テストを確認する。
- `HasApiTokens`と標準PersonalAccessToken・`auth:sanctum`を使用する。`sanctum.guard=[]`でWebセッションへのフォールバックをなくし、guardのproviderをusersへ限定する。APIへSPA用ミドルウェアを導入せず、`sanctum.routes=false`で自動CSRF Cookie経路も公開しない。Webの既定guardとFortifyのセッション認証は維持する。
- 有効期限はトークンのUTC作成日時`created_at`から43,200分（30×24時間）。`sanctum.expiration=43200`を用い、通常発行では個別`expires_at`を指定しない。DBのexpires_at列は標準どおり保持する。個別期限付きトークンは標準の追加制限も適用し、期限延長による全体30日上限の回避は許さない。
- 入口と保存時ロック取得後の再確認で、現在時刻が作成日時＋43,200分以上なら401。保存時の再確認を通過した処理は、コミットまでに時刻上の期限へ到達しても完了させる。コミット時の追加期限判定や自動取消は設けない。失効・主体削除との順序は[保存方式案](behavior.md#issue-33の判定保存方式案)で定義する。
- 30日期限の直前・ちょうど・直後、入口通過後かつ保存時再確認前の期限到達、再確認後の期限到達を固定時刻で検証する。Cookieのみ・無効Bearer併用・別人Cookie併用を実トークンで検証し、Sanctum::actingAsだけを根拠にBearer処理の確認済みとしない。

#### Issue #33のトークン管理手順案

AQ-04-03の管理者による個別発行・更新・失効と手順の記録は確定事項。以下は2026-12-12の実装依頼により採用した手順で、実装後に動作確認する。実際のトークン発行・秘密値の文書保存は行わない。管理専用の新規HTTP経路は追加しない。

1. 対象環境と対象利用者を管理側で確認する。管理処理はコンテナ内で実行し、AIによる検証は保護対象.envを含まない隔離環境・testing DBに限定する。
2. 発行はUserの標準createTokenを使い、用途を識別できる名前で対象利用者へ個別発行する。abilitiesは標準の`['*']`を用い、今回の5経路では新しい権限階層・abilities判定を追加せず、Bearer認証と所有者Policyで制限する。平文は受渡しに必要な時だけ扱い、Issue・文書・ログ・テスト出力へ保存しない。
3. 更新は期限の延長ではなく新規発行と旧トークンの個別失効で行う。新トークンの確認後に旧トークンを失効し、切替完了までは両方が有効になり得る。利用者の全トークンを一括失効しない。
4. 失効は対象利用者との対応を確認したトークンIDの行を標準tokens関連から削除する。以後の書き込みが401になることを確認する。進行中の保存との競合は[保存方式案](behavior.md#issue-33の判定保存方式案)に従う。
5. 期限切れは行を削除しなくても認証で拒否する。定期削除・Scheduleの追加は今回の必須範囲へ含めない。最終的な実行例と結果は実装後に公開設定だけで再現可能な形でREADMEへ記録する。

### Issue #11の公開API接続（2026-11-27ユーザー承認）

以下は**基本段階の承認履歴**。当時はroutes/api.phpのv1/booksへAP01〜05だけを登録し、API用Controller・一覧用／保存用FormRequest・共通BookResourceを使用する方式とした。Webのauth・CSRF・本人Policy・セッションを要求せず、標準API毎分60回制限も適用せず、追加パッケージ・物理DB定義・完成済みBladeの変更は行わない条件だった。応用では前節のSanctumと所有者Policyを優先し、当時の認証不要やDB変更なしを現行の制約へ戻さない。完成済みBladeの保護、CSRFを使うWebとトークンAPIの分離は維持する。

当時はJSON本文のuser_id・genres要素をJSON整数として検証した。応用ではuser_idの型検証自体を除外し、genres要素のみ数値文字列・小数・真偽値を整数へ変換して採用しない条件を維持する。genresはJSON配列として検証し、オブジェクトと区別する。URLクエリの整数表現はJSON型検証とは区別する。公開APIの出版日は必須を維持し、YYYY-MM-DD形式と実在日付を検証して未来日を許可する。

個別文言は[API正式文言](permissions-api.md#公開apiの正式文言)、取得・保存・例外処理は[Issue #11補足](behavior.md#issue-11の公開api取得保存例外処理2026-11-27ユーザー承認)に従う。本節は実装方式の承認記録であり、実装・検証完了を示さない。

### 入力定義

AP01のクエリ（Q-07・22の確定条件）：

| キー | 型・必須 | 条件 |
|---|---|---|
| `keyword` | 文字列・任意 | 255文字以内。タイトルまたは著者の部分一致 |
| `genre_id` | 整数・任意 | 実在するジャンルID |
| `page` | 整数・任意 | 1以上。省略時1 |
| `per_page` | 整数・任意 | 1〜100、省略時20 |

keywordは前後空白を除去し、空なら検索条件なし。英字大小は区別せず全角半角は区別し、`%`・`_` は通常の文字として部分一致させる。タイトルOR著者を括り、ジャンル条件とANDで結ぶ。登録日時降順・同日時ID降順、存在しないgenre_idは422。比較・エスケープの具体方式は開発側で実装時に確認する。

検索結果なしは200＋空配列。最終ページを超える正のpageも200＋空配列で、current_pageは要求値を維持し、from/toはnull、last_pageは実際の最終ページ（全体0件なら1）とする。0件のpage=1ではcurrent_page/last_pageは1、totalは0、from/to・prev/nextはnull。リンクへkeyword・genre_id・per_pageの適用中の条件を引き継ぐ。Webのお気に入りの補正とは区別する。

AP03・04のボディ（Q-04・07・22、AF-04、AQ-03-01の最新回答）：

| キー | JSONの型 | 条件 |
|---|---|---|
| `user_id` | 採用しない | 未指定・値・型にかかわらず無視。必須／存在の検証をせず、保存時は `Auth::id()` に強制 |
| `title` | 文字列 | 必須、255文字以内 |
| `author` | 文字列 | 必須、255文字以内 |
| `isbn` | 文字列 | POST・PUTとも必須。ハイフンなし半角数字13桁、一意。PUTは認可済みの自身を除外 |
| `published_date` | 文字列 | POST・PUTとも必須。有効な実在日付、未来日可。`Y-m-d` |
| `description` | 文字列／null | 任意、5,000文字以内 |
| `image_url` | 文字列／null | 任意、255文字以内、HTTP／HTTPSのURL |
| `genres` | 整数配列 | 必須、既存IDを1つ以上、重複不可 |

PUTもtitle・author・isbn・published_date・genresを必須とし、ジャンル集合は置換する。ISBN・出版日の省略・null・空文字は422であり、既存値保持や消去の入力にはしない（AQ-03-01）。ISBNを数値化・自動変換・チェックディジット検証しない。

description・image_urlは従来どおり任意。POSTの省略・null・空文字はNULL保存、PUT省略は既存値保持、明示的null・空文字はNULLへ変更する。WebのISBN・出版日の空欄NULLとは区別する。

### 出力定義・JSON例

Q-22の承認と4点の修正を維持する。WebでNULL保存できるため、GET等の出力ではISBN・出版日にnullを許す。API書き込みの必須条件を緩める意味ではない。ID・件数・評価は整数、平均は数値またはnullとし、表示用の文字列へ変換しない。平均は `round(..., 1)` で小数第1位へ四捨五入する。Webの表示桁数とランキングの未丸め比較は変更しない。

| 定義 | キー・型・配置 |
|---|---|
| 共通書籍 | id:整数。title・author:文字列。isbn・published_date・description・image_url:文字列またはnull。genres:配列、各要素はid:整数・name:文字列。average_rating:数値またはnull、review_count:整数。未評価はnull・0 |
| AP01（200） | data:共通書籍の配列。最上位にlinks・meta。レビュー配列は含めない |
| AP02（200） | data:共通書籍1件＋reviews配列。レビューはid:整数・user_name:文字列・rating:整数1〜5・comment:文字列・created_at:日時文字列。0件は[]、登録日時降順・同日時ID降順で全件 |
| AP03（201）・AP04（200） | data:保存後の共通書籍1件＋reviews配列。AP02と同じBookResource・構造で、投稿者・平均・レビュー件数も返す |
| AP05（204） | 本文なし。dataや成功文言も返さない。削除済みIDへの再削除は404 |
| links | 最上位オブジェクト。first・last:ページURL文字列、prev・next:URL文字列またはnull。端では該当の前後リンクをnullとする |
| meta | 最上位オブジェクト。current_page・last_page・per_page・total:整数、from・to:整数またはnull、path:文字列。totalは全体件数、from/toはページ内の先頭／末尾の通し番号 |

出版日はNULLならnull、非NULLならdateキャスト済みの値を時差変換せずYYYY-MM-DDへ明示整形し、Carbonの日時JSON文字列をそのまま公開しない。レビューのcreated_atはISO 8601・UTC・秒単位（例：`2026-11-18T00:00:00Z`）。POST・PUTは保存後に `$book->load(['genres', 'reviews.user'])->loadCount('reviews')->loadAvg('reviews', 'rating')` し、詳細と共通のBookResourceで返す。公開キーは `review_count` であり、Eloquent内部の `reviews_count` 属性と区別して対応付ける。

投稿者メール等の要件外の個人情報は返さない。AP05の物理削除・CASCADE範囲は [data.md](data.md#外部キーと親削除時の動作) を参照。

AP01の構造例（該当1冊、相対URL）：

```json
{
  "data": [{
    "id": 1, "title": "吾輩は猫である", "author": "夏目漱石", "isbn": "9784101010014",
    "published_date": "1905-01-01", "description": "書籍の説明です。", "image_url": null,
    "genres": [{"id": 1, "name": "小説"}], "average_rating": 4.5, "review_count": 2
  }],
  "links": {"first": "/api/v1/books?genre_id=1&per_page=1&page=1", "last": "/api/v1/books?genre_id=1&per_page=1&page=1", "prev": null, "next": null},
  "meta": {"current_page": 1, "from": 1, "last_page": 1, "path": "/api/v1/books", "per_page": 1, "to": 1, "total": 1}
}
```

### 公開APIの正式文言

keyword型不正は「検索キーワードは文字列で入力してください。」、255文字超は「検索キーワードは255文字以内で入力してください。」（Q-19）。送信user_idを無視する応用APIでは旧必須文言を返さない。書籍の共通文言は[screens.md](screens.md#書籍入力の正式文言)を参照する。

### エラーの返し方

FormRequestに分離しmessages()で日本語を定義する（S8）。422はmessageとerrors、errorsは項目名→メッセージ文字列配列とする。genres.0等の配列要素キーも使用する。

```json
{
  "message": "入力内容に誤りがあります。",
  "errors": {"title": ["タイトルは必須です。"], "isbn": ["ISBNは13桁で入力してください。"]}
}
```

書籍不存在の404は、詳細・更新・削除とも次の形式とする。

```json
{"error": "書籍が見つかりませんでした。"}
```

ISBN重複は「そのISBNは既に使用されています。」、不正な検索genre_idは「指定したジャンルが存在しません。」とし、いずれも422。基本段階の不正user_id向け文言「指定したユーザーが存在しません。」は履歴として保持し、応用で無視するuser_idの型・値・欠落には返さない。その他のQ-22確定文言（2026-11-22確認、[承認記録](questions.md#q-22公開apiの入出力表現)）：

| 条件 | 確定文言 |
|---|---|
| pageの不正 | ページ番号は1以上の整数で指定してください。 |
| per_pageの不正 | 1ページの件数は1〜100の整数で指定してください。 |
| genresの型不正 | ジャンルは配列で指定してください。 |
| 採用するID項目の型不正 | {項目名}は整数で指定してください。応用で無視するuser_idには適用しない |

2026-11-28確認のQA 行26の指定により、値があるISBNの文字列型・桁数・重複、不正日付（APIの日付形式不正を含む）・URL・ジャンル未選択／要素不存在は[screens.mdの正式文言](screens.md#qa-行2627の正式文言2026-11-28確認)をWebと共通で使う。保存直前のジャンル消失にも同じ文言を該当genres要素キーへ返す。検索genre_idの不存在文言・採用する項目のJSON型・URLの許可スキームは変更しない。APIのISBN・出版日必須文言は従来どおり適用し、Webの任意入力には適用しない。

keyword上限の文型・ジャンル重複等も[画面文言の適用範囲](screens.md#基本機能の正式文言)に従う。認証・認可の新規応答は下記のAQ-04-01確定形式を使う。

| 条件 | HTTPステータス | 本文 |
|---|---|---|
| JSON構文不正 | 400 | message「JSONの形式が正しくありません。」 |
| 非対応メソッド | 405 | message「この操作方法には対応していません。」 |
| 想定外障害 | 500 | message「処理に失敗しました。時間をおいて再度お試しください。」 |

検証後の選択ジャンル消失は全体取消後にgenresの該当入力キーを含む422とする。文言は上記およびQ-19の採用状態に従う。基本段階の「指定した参照ユーザー消失をuser_id欄の422にする」方式は、応用の認証所有者強制には適用しない。認証主体の失効・削除が保存と競合した場合は全体を取り消し、認証と競合応答の詳細をAQ-04・[behavior.md](behavior.md)で扱う。

応用の401・403はAQ-04-01で次の形式に修正確定した。エラー本文を単一のmessage形式へ統一せず、HTTPごとのキーを維持する。data・errorsやHTMLリダイレクトを付けない。

| 条件 | HTTP | JSON本文 |
|---|---|---|
| Bearerなし・無効・期限切れ・失効 | 401 | {"message":"Unauthenticated."} |
| 認証済みで書籍所有者以外のPUT・DELETE | 403 | {"error":"この操作を実行する権限がありません。"} |

401・403・対象なし404・入力不正422の各結果は確定。異常が重なった際の全体優先順はAQ-04-02で開発側検討とされた。基本の対象なし404を入力不正より優先する既存方針と、新しい認証を含む全組合せの設計を区別し、[behavior.md](behavior.md#応用apiの判定と保存)に従う。

## 応用の未確定事項と後続確認

残件の正本は[questions.md](questions.md#未確定事項の確認先一覧)。回答が保留・開発側検討とした事項を一律に確定済みにしない。ISBN取得のセッション切れはIssue #32、APIの複合エラー順はIssue #33の追加決定・採用方式を優先する。通知の再既読はQAで確定済み。2026-12-08のQA反映は文書のみだったが、その後のIssue #33で認証を実装・検証した。
