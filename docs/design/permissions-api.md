# 権限・ルーティング・公開API設計

作成日: 2026-11-15 / 最終整理日: 2026-11-29

共通方針は [README.md](README.md)、機能は[features.md](features.md)、確定回答・未回答案は[questions.md](questions.md)に従う。根拠はS2・5・7・8・13とQA。2026-11-29のユーザー指示に基づき、基本APIの契約を応用AF-04のSanctum認証・所有者制限・nullableへ更新する。基本Q-18・22・23とIssueの承認は履歴として保持し、変更した範囲は応用の確定事項を優先する。Q-19の基本機能の文言は2026-11-28のユーザー指示で正式採用・回答済み。401・403のHTTP判定は今回指定の確定事項とし、新規JSON形式・文言・拒否優先順・トークン運用などの未決はAQに残す。本書の更新はコードの実装・検証完了を示さない。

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
- レポートは本人のレビュー、読書計画は本人所有、通知は本人宛てだけを対象にする。所有者・受信者IDを外部入力から選ばせない。計画の状態による操作可否はAQ-06・09の保留を維持する。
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

### Issue #4の公開閲覧接続（2026-11-23ユーザー承認）

books.showをBookController::showへ接続し、既存のbooks.indexとSC-01・02を扱う。公開閲覧に本人Policyは課さず、編集・削除表示はBookPolicy・ReviewPolicyに任せる。

詳細GETのbookは数字列に制限し、モデルバインディングで対象を解決する。数字IDの不存在・削除済みは404。不正形式のGETは同パスのPUT・DELETEとの照合によるLaravel標準405とし、保護経路の制約や独自応答は追加しない。create先行・GET /booksを追加しない条件を維持する。取得方式は[公開閲覧の取得](behavior.md#公開閲覧の取得issue-4)、検証範囲は[単位4の接続段階](test_case.md#issue-4の接続段階)を参照する。

### Issue #5のジャンル管理接続（2026-11-25ユーザー承認）

genresの7経路をGenreControllerへ接続し、登録・更新は共通GenreRequestを使う。全会員共通の認可を維持し、所有者・管理者PolicyやジャンルAPIは追加しない。

認証後、genreの明示バインディング内で数字列を確認して主キー検索する。不正形式・不存在・削除済みは404。whereNumberで認証前に拒否せず、ゲストはログインへ誘導する。create固定経路を先に解決し、対象なしを更新入力の不正より優先する。

取得は[ジャンルの取得](behavior.md#ジャンルの取得issue-5)、入力・戻り先は[screens.md](screens.md#ジャンル入力の接続補足issue-5)、削除・競合は[ジャンル保存の補足](behavior.md#issue-5のジャンル保存削除の補足2026-11-25ユーザー承認)に従う。

### 応用のWeb経路

以下は提供Bladeの呼出先と[screens.mdの応用画面](screens.md#応用画面の項目接続条件)を接続する設計。Webセッションの `auth` を用い、`/api/v1/books` のBearer認証とは別に扱う。通常の保護画面はゲストをログインへ誘導し、Webの変更操作はCSRFを検証する。JSONを返すISBN取得は画面遷移や保存ではなく、フォームからの補完取得である。

| メソッド | パス | ルート名／呼出先 | 認証・認可 | 正常時 |
|---|---|---|---|---|
| GET | `/books/isbn/{isbn}` | 提供JavaScriptの固定パス（名前指定なし） | Web認証。ISBNの13桁半角数字検証。書籍更新の本人認可を代替しない | 補完JSON。取得だけではDB保存しない |
| GET | `/reports` | `reports.index` | Web認証・本人のレビューのみ | SC-14 |
| GET | `/reading-plans` | `reading-plans.index` | Web認証・本人の計画のみ | SC-15 |
| GET | `/reading-plans/create` | `reading-plans.create` | Web認証 | SC-16 |
| POST | `/reading-plans` | `reading-plans.store` | Web認証。所有者を認証情報から設定 | 計画作成。遷移・文言はAQ-09-11 |
| GET | `/reading-plans/{plan}/edit` | `reading-plans.edit` | Web認証＋計画所有者。状態条件はAQ-06 | SC-17 |
| PUT | `/reading-plans/{plan}` | `reading-plans.update` | Web認証＋計画所有者。状態条件はAQ-06 | 期日更新。遷移・文言はAQ-09-11 |
| POST | `/reading-plans/{plan}/complete` | `reading-plans.complete` | Web認証＋計画所有者。失効後・再送はAQ-06 | 読了。遷移・文言はAQ-09-11 |
| DELETE | `/reading-plans/{plan}` | `reading-plans.destroy` | Web認証＋計画所有者。状態別可否はAQ-06・09 | 削除。遷移・文言はAQ-09-11 |
| GET | `/notifications` | `notifications.index` | Web認証・本人宛ての通知のみ | SC-18 |
| POST | `/notifications/{id}/read` | `notifications.read` | Web認証・通知の受信者本人のみ | 既読化。再送・遷移・文言はAQ-09-17 |

計画所有者・通知受信者の確認は一覧の抽出だけでなく、IDを指定する各操作でも行う。他人の計画・通知を読み書きできず、不存在は404。状態による403などの追加応答はAQ-06-04の未承認案であり、API書籍の所有者拒否403と同じ確定事項にはしない。計画の `user_id`・`status`・`completed_at` はフォーム入力として採用しない。固定のISBN取得・create経路を可変ID経路と誤照合しない。

ISBN取得の成功キーは `title`・`author`・`description`・`image_url`・`published_date`、失敗キーは `error` とし、提供JavaScriptへ合わせる。これは公開書籍APIの `data` 包装とは別の契約。エラー後も通常フォームで手入力・保存できる。欠落日付、補完による上書き、セッション切れを含む失敗のHTTP・文言の詳細はAQ-09と[behavior.md](behavior.md)で扱う。セッション失効時もerrorキーを返す案はAQ-09-04の保留で、公開書籍APIの401のmessage案をそのまま返すと現JavaScriptが成功扱いする恐れがある。セッション失効時の通常保存には再ログインが必要。取得成功を登録・編集の必須条件にしない。

## 公開API

### 共通契約・経路

既存の5本を維持し、GETの2本は公開、POST・PUT・DELETEは `auth:sanctum` による認証とBearerトークン必須の契約へ変更する。利用者向けトークン発行APIや、ジャンル・レビュー・お気に入り・計画・通知のAPIは今回追加しない。トークン発行・失効・有効期限の運用はAQ-04-03の未承認案を参照する。

BookResourceを使い、成功本文はdataに包む。一覧はlinks・meta、削除204は本文なし、エラーでフォームへリダイレクトしない。要求ヘッダーは `Accept: application/json`、POST・PUTは `Content-Type: application/json`。書き込みには `Authorization: Bearer <token>` を要求する。基本Q-22の成功構造・ページ仕様は維持し、NULL型と認証・認可の変更だけを応用へ反映する。

| API／機能 | メソッド・エンドポイント | 認証 | 認可・所有者 | 入力 | 成功 | 業務上のエラー |
|---|---|---|---|---|---|---|
| AP01／F-22 | GET `/api/v1/books` | 不要・公開 | 所有者で絞り込まない | 一覧クエリ | 200、書籍配列＋ページ情報 | 422 |
| AP02／F-23 | GET `/api/v1/books/{book}` | 不要・公開 | 所有者で絞り込まない | 書籍ID | 200、書籍・ジャンル・レビュー・集計 | 404 |
| AP03／F-24 | POST `/api/v1/books` | `auth:sanctum`＋有効なBearer | 既存所有者の対象なし。保存所有者は `Auth::id()` | 書籍JSON | 201、保存後の詳細と同じ構造 | 401・422 |
| AP04／F-25 | PUT `/api/v1/books/{book}` | `auth:sanctum`＋有効なBearer | BookPolicyのupdateで現在の所有者を確認。保存所有者は `Auth::id()` | 書籍ID＋書籍JSON | 200、保存後の詳細と同じ構造 | 401・403・404・422 |
| AP05／F-26 | DELETE `/api/v1/books/{book}` | `auth:sanctum`＋有効なBearer | BookPolicyのdeleteで現在の所有者を確認 | 書籍ID、ボディなし | 204、本文なし | 401・403・404 |

### Sanctum認証と所有者Policy（応用）

- POST・PUT・DELETEでBearerがない・不正・期限切れ・失効済みの場合は **401 Unauthorized**。HTMLのログイン画面へリダイレクトしない。[Laravel 10 Sanctumの公式説明](https://laravel.com/docs/10.x/sanctum#protecting-routes)ではセッションCookieとトークンの双方を認証できるため、`auth:sanctum` の指定だけでBearer限定が満たされると判断しない。Cookieのみ、Cookieと無効Bearerの組合せは401。有効Bearerの利用者BとCookieの利用者Aが異なる場合もBを認証主体とし、Policyの利用者・ `Auth::id()` をBへ一致させる。セッションGuardをどう分離するかを含む具体的なMiddleware構成は、導入するSanctumのバージョンで後続検証する。現状のリポジトリにはSanctumの依存・トークン用Model trait・標準トークンMigrationがなく、この設計の認証はまだ実装されていない。
- 認証済みでも既存書籍の `books.user_id !== Auth::id()` なら、PUT・DELETEをBookPolicyで **403 Forbidden** とする。対象不存在は404。認証・JSON構文・対象解決・Policy・入力検証が同時に失敗する場合の優先順はAQ-04-02の未承認案であり、この表だけで確定しない。現行のValidateApiJsonはグローバルMiddlewareで先行するため、未認証かつ不正JSONでは400が先になる可能性がある。401優先案の採用時にはMiddleware順序の調整と検証が必要。
- POST・PUTのボディの `user_id` は未指定・別人・不正な型・配列なども含めて無視し、必須検証や存在検証をしない。業務入力を許可した項目だけを保存に用い、保存用の `user_id` は必ず認証済みの `Auth::id()` へ強制する。PUTでは**現在の所有者を認可してから**保存値を構成し、他人の書籍を先に本人へ付け替えてPolicyを通してはならない。
- PUT・DELETEは保存トランザクション内で対象の最新行をロックして存在・所有者を再確認する。最初の認可後に対象が変わっていても、認可前の古い値のまま保存しない。拒否時は書籍・ジャンル関連・レビュー等に変更を残さない。競合と例外の詳細は[behavior.md](behavior.md)へ集約する。
- 基本Q-18の「指定user_idへの登録者変更可」は履歴であり、応用では所有者移譲の入力を提供しない。APIが公開するのは書籍のGETであり、書き込みまで公開する意味ではない。

### Issue #11の公開API接続（2026-11-27ユーザー承認）

以下は**基本段階の承認履歴**。当時はroutes/api.phpのv1/booksへAP01〜05だけを登録し、API用Controller・一覧用／保存用FormRequest・共通BookResourceを使用する方式とした。Webのauth・CSRF・本人Policy・セッションを要求せず、標準API毎分60回制限も適用せず、追加パッケージ・物理DB定義・完成済みBladeの変更は行わない条件だった。応用では前節のSanctumと所有者Policy・nullableを優先し、当時の認証不要やDB変更なしを現行の制約へ戻さない。完成済みBladeの保護、CSRFを使うWebとトークンAPIの分離は維持する。

当時はJSON本文のuser_id・genres要素をJSON整数として検証した。応用ではuser_idの型検証自体を除外し、genres要素のみ数値文字列・小数・真偽値を整数へ変換して採用しない条件を維持する。genresはJSON配列として検証し、オブジェクトと区別する。URLクエリの整数表現はJSON型検証とは区別する。出版日はNULL許容へ変更し、値がある場合にYYYY-MM-DD形式と実在日付を検証して未来日を許可する。

個別文言は[Q-19のAPI正式文言](questions.md#公開apiの正式文言)、取得・保存・例外処理は[Issue #11補足](behavior.md#issue-11の公開api取得保存例外処理2026-11-27ユーザー承認)に従う。本節は実装方式の承認記録であり、実装・検証完了を示さない。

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

AP03・04のボディ（基本Q-04・07・22と応用AF-02・04の確定条件。省略時の未決はAQ-03-01）：

| キー | JSONの型 | 条件 |
|---|---|---|
| `user_id` | 採用しない | 未指定・値・型にかかわらず無視。必須／存在の検証をせず、保存時は `Auth::id()` に強制 |
| `title` | 文字列 | 必須、255文字以内 |
| `author` | 文字列 | 必須、255文字以内 |
| `isbn` | 文字列／null | 任意（nullable）。値がある場合はハイフンなし半角数字13桁、一意。PUTでは認可済みの自身だけを除外 |
| `published_date` | 文字列／null | 任意（nullable）。値がある場合は有効な日付、未来日可。`YYYY-MM-DD` |
| `description` | 文字列／null | 任意、5,000文字以内 |
| `image_url` | 文字列／null | 任意、255文字以内、HTTP／HTTPSのURL |
| `genres` | 整数配列 | 必須、既存IDを1つ以上、重複不可 |

PUTもtitle・author・genresの必須条件は維持し、ジャンル集合は置換する。ISBNは数値化・自動変換・チェックディジット検証をしない。ISBN・出版日の物理NULL許容は[data.md](data.md#t2-books)、Bookの日付キャストとAPI表現は[data.mdのキャスト](data.md#モデルキャストとbladeへの受け渡し)に従う。両項目のPOST・PUTの省略・null・空文字をどの保存操作に対応させるかはAQ-03-01の未承認案を正本とし、nullableだけを理由に省略時の消去や維持を確定しない。

description・image_urlは従来どおりDB・APIともNULL許容。POSTの省略・null・空文字はNULL保存、PUT省略は既存値維持、明示的null・空文字はNULLへ変更する。この既存2項目の確定契約と、ISBN・出版日のAQ-03-01の保留を区別する。

### 出力定義・JSON例

Q-22の承認と4点の修正を維持し、応用でISBN・出版日のNULL型を追加した契約。ID・件数・評価は整数、平均は数値またはnullとし、表示用の文字列へ変換しない。平均は `round(..., 1)` で小数第1位へ四捨五入する。Webの表示桁数とランキングの未丸め比較は変更しない。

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

2026-11-28確認のQA 行26の指定により、値があるISBNの文字列型・桁数・重複、不正日付（APIの日付形式不正を含む）・URL・ジャンル未選択／要素不存在は[screens.mdの正式文言](screens.md#qa-行2627の正式文言2026-11-28確認)をWebと共通で使う。保存直前のジャンル消失にも同じ文言を該当genres要素キーへ返す。検索genre_idの不存在文言・採用する項目のJSON型・URLの許可スキームは変更しない。旧ISBN・出版日の必須文言は応用の任意入力に適用しない。

keyword上限の文型・ジャンル重複等も[Q-19の正式採用範囲](questions.md#基本機能の文言適用範囲)に従う。基本APIの文言を正式採用し、新規の認証・認可文言などのAQ案は未承認のまま残す。

| 条件 | HTTPステータス | 本文 |
|---|---|---|
| JSON構文不正 | 400 | message「JSONの形式が正しくありません。」 |
| 非対応メソッド | 405 | message「この操作方法には対応していません。」 |
| 想定外障害 | 500 | message「処理に失敗しました。時間をおいて再度お試しください。」 |

検証後の選択ジャンル消失は全体取消後にgenresの該当入力キーを含む422とする。文言は上記およびQ-19の採用状態に従う。基本段階の「指定した参照ユーザー消失をuser_id欄の422にする」方式は、応用の認証所有者強制には適用しない。認証主体の失効・削除が保存と競合した場合は全体を取り消し、認証と競合応答の詳細をAQ-04・[behavior.md](behavior.md)で扱う。

応用の書き込みAPIには認証由来の401・所有者制限由来の403を追加する。HTTP判定は確定済みで、**JSON本文をmessageに統一するか・次の具体文言はAQ-04-01の未承認案（※仕様保留中）**。Q-19の基本文言の正式採用から承認済みと解釈しない。

| 条件（HTTPは確定） | HTTPステータス | JSON本文の暫定案（未承認） |
|---|---|---|
| Bearerなし・無効・期限切れ・失効 | 401 Unauthorized | `{"message":"認証が必要です。"}` |
| 認証済みだが現在の書籍所有者でないPUT・DELETE | 403 Forbidden | `{"message":"この書籍を操作する権限がありません。"}` |

認証済みの有効な対象を操作する場合も、認可拒否で保存しない。基本の「対象なしを入力不正より優先」は維持するが、新しい認証を含む全体の拒否優先順はAQ-04-02の保留とする。不正JSON・非対応メソッド・障害・保存競合時の基本応答はQ-23と [behavior.md](behavior.md#例外方針) に従い、応用で追加する条件を区別する。書籍404のerrorキーと、400・405・422・500のmessageキーを混同せず、401・403の本文案も未承認のまま扱う。

## 応用の未確定事項と後続確認

Q-19の基本機能の暫定文言・汎用文言案は、2026-11-28のユーザー指示で正式採用・回答済み。今回の401・403のHTTP判定、Sanctumと所有者強制、NULL型は確定事項として反映した。新規のJSON本文・文言は [questions.md](questions.md) のAQ-04-01、拒否優先順はAQ-04-02、トークン発行・失効・有効期限はAQ-04-03の未承認案を参照する。特に有効期限30日を既定仕様にしない。

APIのPUT省略はAQ-03-01、計画の状態別認可はAQ-06、ISBN取得の例外・入力上書き・通知の既読管理はAQ-09の回答後に確定する。Q-18・19・22〜26の基本回答履歴は維持し、変更した範囲は応用を優先する。索引・ロック・Middlewareの具体方式は、確定契約と未承認の境界を保って該当機能の実装時に検討・検証する。
