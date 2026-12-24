<!-- データの物理定義と集計方式を管理する。 -->
# データ設計

作成日: 2026-11-14 / S12反映日: 2026-11-15 / 最終整理日: 2026-12-22

## 範囲・根拠

基本7業務テーブルの定義と、応用の読書計画・Laravel標準通知・モデル設定・レポート集計を扱う。共通方針は[README.md](README.md)、最新QAの根拠と残件は[questions.md](questions.md#資料と回答状態)。DBのNULL許容とAPI入力の必須条件は別契約であり、APIのISBN・出版日必須は[入力定義](permissions-api.md#入力定義)に従う。設計上の物理案とQAが指定する列・削除条件を区別し、Migration・DBは今回変更しない。

### 参照資料からの反映・修正

| 対象 | 採用内容・根拠 |
|---|---|
| 物理名・列・型・キー | S12のid主キー・bigint unsigned・共通日時列。中間表も専用ID＋組のUNIQUE |
| T4の表名 | 2026-11-18のユーザー指示によりLaravel規約の `book_genre` へ変更。2026-11-19更新のS12控え 行49も同名で一致する。旧名 `books_genres` は過去の資料表記であり、現在の物理名には使わない |
| 書籍 | 単一genre_idなし、user_id・published_date・image_url、ISBN varchar(13)・画像URL varchar(255)・updated_atあり（S12 行24〜32、Q-10〜11）。応用ではISBN・出版日をNULL許容とする（AF-02・AQ-03・07） |
| レビュー・いいね | commentはtext・NOT NULL、review_likesとUNIQUE(user_id, review_id)（S12 行38・56〜61、Q-04・11） |
| ジャンル名UNIQUE | S11 DR02・Q-04でUNIQUE(name)を採用。2026-11-19更新のS12控え 行19にもUNIQUEが追記済み。全半角を区別する列照合順序と小文字化した値の式UNIQUE索引を併用する（下記） |
| 削除制約 | 書籍側CASCADE（Q-20）、ジャンル側RESTRICTは最新S12 行52に反映済み（Q-21）。ユーザー参照CASCADEもS12を採用するが、ユーザー削除機能は追加しない |

## テーブル一覧

T番号は本書内の対応番号。

| ID | 物理テーブル名 | 内容 | 根拠 |
|---|---|---|---|
| T1 | `users` | 利用者・認証情報 | S11 DR07、S12 行6〜14 |
| T2 | `books` | 書籍情報・作成者 | S11 DR01、S12 行22〜32、Q-10〜11 |
| T3 | `genres` | 全ユーザー共通ジャンル | S11 DR02、S12 行17〜21、Q-03〜04 |
| T4 | `book_genre` | 書籍とジャンルの中間行 | S11 DR03、S12 行49〜54、Q-10・21 |
| T5 | `reviews` | 書籍へのレビュー | S11 DR04、S12 行33〜40、Q-04・08 |
| T6 | `favorites` | ユーザーのお気に入り書籍 | S11 DR05、S12 行42〜47 |
| T7 | `review_likes` | ユーザーによるレビューへのいいね | S11 DR06、S12 行56〜61、Q-11 |
| T8 | `reading_plans`（追加） | 本人の読書計画・期日・状態・完了日時。列・索引・削除制約は後述の物理案 | S11 DR09、AF-06〜07、2026-11-29ユーザー指示 |
| T9 | `notifications`（追加） | Laravel標準のDB通知・受信者・内容・既読日時 | S11 DR10、AF-08、2026-11-29ユーザー指示 |
| 補助 | 既存の標準テーブルを保持 | password_reset_tokens・sessions・cache／jobs系。Sanctumトークン表の詳細はAPI設計で扱う | Q-17、AF-04、2026-11-19実装指示 |

## ER図

関係とキーだけを示し、既存7表へ今回指定の読書計画・通知2表を追加する。全列・型・NULL可否は次節。[基本段階の詳細ER図（削除前の履歴）](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/9f107c4a1a4c37e1e0e93acd51cf70f3d02de1ca/docs/erd.svg)は基本段階の控えで、今回の応用追加は本書のMermaidを参照する。物理DBではジャンル未登録の書籍を許容する。書籍のジャンル1件以上は登録・編集時の業務条件で、後続IssueのFormRequest／Validationで保証し、外部キーでは最小件数を保証しない。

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
    users ||--o{ reading_plans : 計画者
    books ||--o{ reading_plans : 計画対象
    users ||--o{ notifications : 受信者の論理関連
```

T1〜T8の各子行は親1件に属し、T8の書籍削除CASCADEはAQ-09-09で確定した。T9の受信者は多態関連であり、usersへの物理FKではない。主キーは各表のidで、T9のみUUID。複合UNIQUEはbook_genre(book_id, genre_id)・favorites(user_id, book_id)・review_likes(user_id, review_id)で、複合主キーではない。reviews(user_id, book_id)のUNIQUEは設けない。

## テーブル定義書

### 共通の読み方

- S12で未記載だったNULL条件は2026-11-19のユーザー承認を反映する。全日時列とbooks.image_url・descriptionはNULL許容とし、users.remember_tokenも既存のNULL許容を維持する。応用ではbooks.isbn・published_dateもNULL許容へ変更する。T1〜T7のその他の業務列はNOT NULLとし、T8・T9のNULL条件は各定義を参照する。
- MySQL 8.4・InnoDB、文字コードutf8mb4、基本照合順序utf8mb4_unicode_ci。ジャンル名のみ下記の比較要件を満たす列照合順序を指定する。emailは既存の基本照合順序を維持する。
- `id` は既存T1〜T7で `$table->id()` によるbigint unsigned・主キー・AUTO_INCREMENTとする。T8も同方式の物理案、T9はLaravel標準のUUID・文字列主キーで自動採番しない。
- 日時列はNULL許容・秒精度（`$table->timestamps(0)`、単独列は`timestamp(..., 0)`）・既定値NULL。アプリとMySQL接続セッションをUTC（`+00:00`）に統一し、モデルの保存形式を`Y-m-d H:i:s`に揃える。Eloquentが日時を管理し、DB側のCURRENT_TIMESTAMP既定値・ON UPDATE自動更新を付けない。業務列に独自の既定値は付けない。
- ratingはintのまま、CHECK制約は追加しない。参照IDを更新する機能は追加せず、外部キーのON UPDATEはRESTRICT。既存T1〜T7の索引はPK・UNIQUE・外部キーに必要なものとジャンル名の式UNIQUEを維持する。追加T8・T9の索引は各定義に記す。
- 業務上の文字数・形式・必須条件は[画面入力条件](screens.md#入力チェックとエラーメッセージ)、APIのJSON型・必須条件は[API入力定義](permissions-api.md#入力定義)に従う（承認根拠はQ-04・07・22）。SQL型の保存容量と入力上限は別に扱う。

### T1 `users`

根拠: S12 行6〜15、S11 DR07、F-01〜02、Q-04・17。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK。`$table->id()` |
| `name` | varchar(255) | ○ | 名前 |
| `email` | varchar(255) | ○ | UNIQUE。メールアドレス |
| `email_verified_at` | timestamp | 可（NULL許可） | S12の標準列。メール認証フローを追加する意味ではない |
| `password` | varchar(255) | ○ | パスワードのハッシュ保存 |
| `remember_token` | varchar(100) | 可（NULL許可） | S12の標準列。ログイン画面に記憶用の入力を追加しない |
| `created_at` | timestamp | 可（NULL許可） | 作成日時 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

確認用パスワードは保存しない。二要素認証用3列はS12 行15により不要。標準列を保持することと、今回の画面・機能範囲を区別する。

### T2 `books`

根拠: S12 行22〜32、S11 DR01、F-04〜09・21〜26、Q-04・07・10〜11・15、応用AF-02・AQ-03・07、2026-11-29ユーザー指示。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK。詳細・更新・削除の識別子、並び順の同日時・同点解決 |
| `user_id` | bigint unsigned | ○ | FK→`users.id`、ON DELETE CASCADE。登録者 |
| `title` | varchar(255) | ○ | タイトル |
| `author` | varchar(255) | ○ | 著者 |
| `isbn` | varchar(13) | 可（NULL許可） | UNIQUEを維持。入力時は半角数字13桁の文字列。未入力はNULLで、NULLの書籍を複数登録できる |
| `published_date` | date | 可（NULL許可） | 任意の出版日。名称は維持し、未入力を現在日付へ補完しない |
| `image_url` | varchar(255) | 可（NULL許可） | 画像URL |
| `description` | text | 可（NULL許可） | 説明 |
| `created_at` | timestamp | 可（NULL許可） | 登録日時。一覧・ジャンル内書籍の登録日時降順に使用 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時。S12 行32で追加済み |

`genre_id` は置かない。最新S12では単一ジャンル列が削除され、`created_at`・`updated_at` の両方が列挙されている。平均評価・レビュー件数の保存用列は資料にないため追加しない。

ISBNのUNIQUE索引は外さない。MySQLではNULL同士は一意制約の重複にならないため、Webの空文字をNULLへ正規化して保存する。空文字のまま複数保存して「任意」を実現しない。編集の一意性検証では、認可済みの対象書籍自身を除外し、送信された任意のIDを除外条件に使わない。APIのPOST・PUTではISBN・出版日は必須で、省略・null・空文字は入力エラーとなる（AQ-03-01）。物理NULL許容はAPI入力の任意化を意味しない。

### T3 `genres`

根拠: S12 行17〜21、S11 DR02、F-09〜14、Q-03〜04・15。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK。一覧はID昇順 |
| `name` | varchar(255) | ○ | UNIQUE。比較・索引の方式は下記 |
| `created_at` | timestamp | 可（NULL許可） | 作成日時 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

全ユーザー共通で所有者列は設けない。書籍数の保存用列は追加しない。nameはutf8mb4_binで全半角を区別し、UNIQUE(name)を保持する。英字大小の重複防止にはMySQL 8.4の式UNIQUE索引を追加する。名前の表示値は変更せず、明示的な生成列を追加しないため業務用44列を維持する。

採用するLaravel 10の構文（Schema::create内と作成後）：

```php
$table->string('name', 255)->collation('utf8mb4_bin')->unique();
DB::statement('CREATE UNIQUE INDEX genres_name_lower_unique ON genres ((LOWER(name) COLLATE utf8mb4_bin))');
```

式索引は内部的な隠し生成列を使うMySQLの機構である。[公式の関数索引仕様](https://dev.mysql.com/doc/refman/8.4/en/create-index.html)に従い、大小違いの拒否と全半角違いの保存を実DBで確認する。前後空白の除去と同じ比較式による事前検証は後続のジャンルFormRequestで実施する。

### T4 `book_genre`

根拠: 列・制約はS12 行49〜54、S11 DR03、F-06〜09・14、Q-10・12・20〜21。表名は2026-11-18のユーザー指示。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK |
| `book_id` | bigint unsigned | ○ | FK→`books.id`、ON DELETE CASCADE |
| `genre_id` | bigint unsigned | ○ | FK→`genres.id`、**ON DELETE RESTRICT（Q-21）** |
| `created_at` | timestamp | 可（NULL許可） | 作成日時 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

`UNIQUE(book_id, genre_id)`。物理名はBook・Genreの単数モデル名をsnake_case・アルファベット順で結んだ `book_genre` とする。BookとGenreの `belongsToMany` ではテーブル名の省略が可能。ジャンル選択の入力条件は[screens.md](screens.md#入力チェックとエラーメッセージ)、APIは[入力定義](permissions-api.md#入力定義)を参照する。

### T5 `reviews`

根拠: S12 行33〜40、S11 DR04、F-05・15〜18・23、Q-04・08・12・15・20。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK |
| `user_id` | bigint unsigned | ○ | FK→`users.id`、ON DELETE CASCADE。投稿者 |
| `book_id` | bigint unsigned | ○ | FK→`books.id`、ON DELETE CASCADE |
| `rating` | int | ○ | 評価。DBのCHECK制約は追加しない |
| `comment` | text | ○ | コメント。S12 行38でNOT NULLを明記 |
| `created_at` | timestamp | 可（NULL許可） | 投稿日時。登録日時降順で全件表示 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

`UNIQUE(user_id, book_id)` は設けない。同じユーザーが同じ書籍へ複数投稿できる。本人編集・削除の条件は[権限マトリクス](permissions-api.md#権限マトリクス)を参照する。

### T6 `favorites`

根拠: S12 行42〜47、S11 DR05、F-19〜20、Q-12・15・20。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK |
| `user_id` | bigint unsigned | ○ | FK→`users.id`、ON DELETE CASCADE |
| `book_id` | bigint unsigned | ○ | FK→`books.id`、ON DELETE CASCADE |
| `created_at` | timestamp | 可（NULL許可） | お気に入り追加日時。自分の登録分をこの日時の降順で表示 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

`UNIQUE(user_id, book_id)`。利用者／書籍ごとの登録状態を追加・解除で切り替える。

### T7 `review_likes`

根拠: S12 行56〜61、S11 DR06、F-18、Q-09・11〜12・20。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK |
| `user_id` | bigint unsigned | ○ | FK→`users.id`、ON DELETE CASCADE |
| `review_id` | bigint unsigned | ○ | FK→`reviews.id`、ON DELETE CASCADE |
| `created_at` | timestamp | 可（NULL許可） | 作成日時 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時 |

`UNIQUE(user_id, review_id)`。最新S12の表名・組の一意制約はQ-11と一致する。操作の認可は[権限マトリクス](permissions-api.md#権限マトリクス)を参照する。

### T8 `reading_plans`（追加）

AQ-09-18で8列、状態3値、completed_atのNULL許容を確認した。QAが参照するS12の行番号・追加定義は手元の旧控えと一致しないため、QA回答を根拠とする。以下の具体的な型は従来の物理設計案を維持し、QAで列型まで指定されたとしない。

| 列 | 設計型 | NOT NULL | キー・用途 |
|---|---|---|---|
| `id` | bigint unsigned | ○ | PK・AUTO_INCREMENT |
| `user_id` | bigint unsigned | ○ | FK→users.id。認証された計画者 |
| `book_id` | bigint unsigned | ○ | FK→books.id。ON DELETE CASCADEはAQ-09-09で確定 |
| `target_date` | date | ○ | 期日。時差変換せず日付として保存 |
| `status` | varchar(20) | ○ | in_progress / completed / expired。作成時にin_progressを設定 |
| `completed_at` | timestamp | 可 | 初回読了操作の日時。UTC・秒精度 |
| `created_at` | timestamp | 可 | 作成日時。UTC・秒精度 |
| `updated_at` | timestamp | 可 | 更新日時。UTC・秒精度 |

User／BookからreadingPlans、ReadingPlanからuser／bookを関連付ける。target_dateはdate、completed_atはdatetime、statusはReadingPlanStatusへキャストする。Enumは提供Bladeが参照するcases()・value・label()・badgeClass()・Completedを満たす。表示ラベルは[screens.md](screens.md#読書計画の共通条件と経路sc-1517)、状態遷移は[behavior.md](behavior.md#応用の読書計画の状態遷移)に集約する。

物理索引の設計案はINDEX(user_id, status)、INDEX(status, target_date)とFK用book_id。user_idの削除CASCADEと、重複する単独索引を避ける構成は既存案であり、最終DDLは実装前に検証する。UNIQUE(user_id, book_id)を付けると完了・期限切れ履歴の複数保存を妨げるため採用しない。進行中だけの同時重複保証は開発側で設計する。

期日変更履歴・期限切れ日専用列・集計保存列は追加しない。通知との削除単位は[behavior.md](behavior.md#通知の既読と削除)を参照する。

#### Issue #35の物理方式案（2026-12-13）

2026-12-13のユーザー「実装お願いします」により、本節の方式・検証計画への採用と実装着手を承認された。以下の提案・採用待ちの表現は文書補足時点の履歴であり、現在は採用済みとして実装・検証する。検証完了は別途結果を記録する。

T8の8列と既存の型案をそのままMigrationへ対応させる案を推奨する。user_id／book_idは符号なしBIGINTのFKとし、両方をON DELETE CASCADEとする。book_idのCASCADEはQA確定、user_idのCASCADE・列型の具体化は開発側提案として区別する。statusはvarchar(20)でアプリ作成時にin_progressを設定し、DBのenum型や追加列は設けない。

索引はINDEX(user_id, status)、INDEX(status, target_date)、FK用INDEX(book_id)を採用する案とする。前者は本人・状態取得と重複候補検索、後者は後続日次処理に使う。user_id先頭の複合索引がFK要件を満たすため、同じ目的の単独user_id索引を重ねない。最終DDLはMySQL 8.4で照合し、既存表の再作成を行わない。

UNIQUE(user_id, book_id)は付けず、進行中重複は[保存・排他方式案](behavior.md#issue-35の保存排他方式案2026-12-13)で制御する。状態履歴の複数保存を妨げる一意制約や、QA指定の8列を超える生成列は追加しない。方式採用・実装着手は上記の承認記録に従い、検証結果は実施後に記録する。

### T9 `notifications`（追加・Laravel標準DB通知）

根拠: S11 DR10、AF-08、2026-11-29ユーザー指示。インストール済みLaravelの `notifications.stub`・DatabaseNotification・数値morphsの標準構造に合わせる。Userは既存のNotifiableを利用し、独自の通知表・既読フラグ列を重ねて作らない。

| 列 | 型 | NOT NULL | キー・用途・条件 |
|---|---|---|---|
| `id` | char(36) | ○ | UUIDのPK。文字列・非AUTO_INCREMENT |
| `type` | varchar(255) | ○ | 通知クラスの識別子。表示用の通知タイミングとは区別する |
| `notifiable_type` | varchar(255) | ○ | 受信対象モデルの多態関連の型 |
| `notifiable_id` | bigint unsigned | ○ | 受信対象のID。本機能では利用者。型とIDの両方で本人へ関連付ける |
| `data` | text | ○ | JSON文字列を保存。標準DatabaseNotificationはarrayへキャストする |
| `read_at` | timestamp | 可（NULL許可） | NULLは未読、日時ありは既読。datetimeキャスト・UTC保存 |
| `created_at` | timestamp | 可（NULL許可） | 通知保存日時。標準timestamps、UTC・秒精度 |
| `updated_at` | timestamp | 可（NULL許可） | 更新日時。標準timestamps、UTC・秒精度 |

標準の `INDEX(notifiable_type, notifiable_id)` を持つ。`notifiable_id` はusers.idへの物理FKではなく、標準構造にユーザー・書籍・計画削除のCASCADEはない。本人の通知関連を起点に一覧・既読・`read_at IS NULL` の未読件数を取得し、他人の通知IDだけで既読更新しない。

| `data` の項目 | 扱い |
|---|---|
| `plan_id` | 関連する計画のID。AQ-09-14・15・18の関連通知削除と接続する |
| `book_title` | 送信時点の書名 |
| `timing` | three_days_before / on_due_date / three_days_after |
| `title`・`body` | 表示用見出し・本文。送信時点の期日を含む。具体文言と内容保持は[README](../../README.md#要件定義書外の決定事項) |

上記5項目はAQ-09-14の必須項目。独立したtarget_dateキーは元QAの必須指定ではなく、追加禁止でもない。下記の会話による独自追加と区別する。本文等に保存する期日と書名を、後から計画・書籍の現在値で組み立て直さない。保持方針の正本は[README](../../README.md#要件定義書外の決定事項)。UUIDの主キーは再実行時の業務重複を保証しない。追加の重複対策は[日次バッチ](behavior.md#応用の日次バッチ)、計画の明示削除・書籍経由削除に伴う通知削除は[通知の既読と削除](behavior.md#通知の既読と削除)を参照する。

#### Issue #38の通知JSON補足・追加仕様（2026-12-21・ユーザー承認）

2026-12-21に、開発側が提案した通知dataの`target_date`を重複判定用の独自追加キーとして含めることが承認された。元QAの必須5項目はそのまま維持し、本キーを元資料の必須指定とは扱わない。

| 独自追加キー | 保存内容・用途 |
|---|---|
| `target_date` | 通知作成時点の計画の期日を`Y-m-d`形式のJSON文字列で保存する。期日は時差変換しない。同一受信者・計画ID・期日・timingの重複判定に用い、計画の期日変更後も既存通知の値を変更しない |

既存の`data`列のJSONへ追加する仕様であり、notificationsテーブル自体へのカラム追加は行わない。専用重複表・一意制約等の追加も今回の承認には含めない。再送抑止とバッチの確定・停止の契約は[behavior.mdの補足](behavior.md#issue-38の補足追加仕様2026-12-21ユーザー承認)を参照する。今回の文書反映では実装・Migration変更・保存データの更新を行わない。

### 補助：標準の認証補助・管理データ

S11 DR08・S12 行63には認証補助・標準管理データの概略のみがある。Q-17の標準利用方針と2026-11-19の指示に従い、既存マイグレーションのpassword_reset_tokens・sessions・cache・cache_locks・jobs・job_batches・failed_jobsを保持する。これらは基本の業務用7表44列には含めない。

公開設定例のセッション保存先はdatabase、テストではarrayを使用する。基本段階では認証経路の接続を後続Issueとし、パスワード再設定・メール認証フロー・二要素認証を追加しない。応用の書き込みAPIはAF-04のSanctum認証へ変更する。パーソナルアクセストークンの運用は[API設計](permissions-api.md#sanctum認証と所有者policy応用)、標準トークン表の方式案は次節で扱い、本書の追加2表に混ぜない。

#### Sanctum標準トークン表の方式案（Issue #33）

2026-12-12の文書補足後、ユーザーの実装依頼により採用した。Migration作成と隔離testingでの検証を完了し、開発DBへの適用は含まない。見出しの「方式案」は既存リンク維持のため保持する。Sanctum 3.3.3の標準personal_access_tokensを補助表として追加する。業務追加2表や基本7表の集計に混ぜない。

| 列 | 標準物理定義 |
|---|---|
| id | unsigned BIGINT、主キー、自動採番 |
| tokenable_type / tokenable_id | VARCHAR(255) / unsigned BIGINT、NOT NULL、組合せ索引 |
| name | VARCHAR(255)、NOT NULL |
| token | VARCHAR(64)、NOT NULL、UNIQUE。平文ではなくハッシュを保存 |
| abilities | TEXT、NULL許容 |
| last_used_at / expires_at | TIMESTAMP、NULL許容 |
| created_at / updated_at | TIMESTAMP、NULL許容 |

[標準Migration](https://github.com/laravel/sanctum/blob/v3.3.3/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php)に従い、tokenableのポリモーフィック関連へ独自の利用者外部キーを追加しない。削除済み利用者を持つ行が残っても認証を通さない。標準定義をプロジェクト側のMigrationへ配置し、パッケージ同梱Migrationの自動読込は無効化して二重管理を避ける。新規PHPの日本語冒頭DocBlockを付ける。

期限・管理・失効の正本は[API設計の方式案](permissions-api.md#issue-33の認証構成期限の方式案)。開発DBへの適用は別途の実施指示・対象環境確認後に行う。

### Laravel標準との差分・実装時の指定

本プロジェクトのLaravel 10を基準とする。通常のモデルのテーブル名は複数形、`belongsToMany` の中間表は単数モデル名をアルファベット順で結ぶ。[公式の多対多リレーション規約](https://laravel.com/docs/10.x/eloquent-relationships#many-to-many) とインストール済みフレームワークで確認した。

| 対象 | 標準との違い・本設計での扱い |
|---|---|
| T6 `favorites` | User↔Bookの中間表の既定名は `book_user`。現行名を維持し、`belongsToMany` の第2引数に `favorites` を明示する。独立したFavoriteモデルの通常のテーブル名としては規約どおり |
| T7 `review_likes` | User↔Reviewの中間表の既定名は `review_user`。Q-11の現行名を維持し、第2引数に `review_likes` を明示する。独立したReviewLikeモデルの通常のテーブル名としては規約どおり |
| 認証補助の参照資料名 | S12の `password_resets` は旧称。現在の `config/auth.php` と既存マイグレーションは `password_reset_tokens`。標準利用時はこの名前に合わせ、参照資料の旧称を新規テーブル名として採用しない |

中間表の日時は [withTimestamps()](https://laravel.com/docs/10.x/eloquent-relationships#retrieving-intermediate-table-columns) で自動管理する。専用id＋組のUNIQUEを保持し、独自Pivotモデルは追加しない。User・Book・Genre・Reviewの保存日時形式は`Y-m-d H:i:s`とする。出版日はDBのdate型を維持し、応用では次のdateキャストを使う。基本段階のQ-25の文字列受け渡しからの変更であり、APIの`YYYY-MM-DD`／nullの表現は維持する。

### モデルキャストとBladeへの受け渡し

Bookの設計は `published_date => date` とする（2026-11-29ユーザー指示）。既存のfillable・関連は維持し、既存castsがあれば統合する。以下はキャストの設計例。Issue #30でModel・Resourceへ反映し、[検証結果](../../uat-shots/issue-30/README.md)を記録した。

```php
protected $casts = [
    'published_date' => 'date',
];
```

- 非NULLは日付オブジェクトとして提供Bladeの `format('Y-m-d')` へ渡す。NULLはNULLのままとし、フォームの空欄・詳細の「未登録」分岐を使う。無条件の `Carbon::parse(null)` で現在日付へ変換しない。
- APIのpublished_dateは、Resource等の出力境界で `Y-m-d` またはnullへ明示変換する。dateキャストの追加によって、既存APIを時刻付きISO日時へ変えない。ISBNも文字列またはnullを維持する。
- Issue #30でBookのdateキャストとBookResourceの日付整形を実装。DBのNULL許容とWebの空欄保存はIssue #32で扱い、モデル単体のNULL確認をDB・入力の任意化完了としない。API入力ではISBN・出版日をPOST・PUTとも必須とし、省略・null・空文字を保持／消去へ対応させない（AQ-03-01）。

### ISBN・出版日のNULL許容への移行（Issue #32）

2026-12-10のユーザー依頼による実装設計の補足。新規Migrationでbooks.isbn・published_dateのNULL許容だけを変更し、既存値・列名・型・ISBN一意索引・他の制約を保持する。導入済みLaravelのMySQLネイティブ列変更を使い、DBAL追加・表の再作成・既存データの初期化は行わない。移行前の既存行・関連と索引を用意し、移行後の値不変・複数NULL・非NULL重複拒否を専用testing環境で確認する。

downはどちらかの列にNULLがある場合、両列の変更前に明示的に中止する。空文字や現在日付による補完、行削除は行わない。NULLがない場合のみ両列をNOT NULLへ戻す。移行・巻き戻し中は書き込みを停止した運用を前提とし、事前NULL確認とDDLの間の並行書き込みを許さない。MySQLのDDLは通常のDMLトランザクションと区別し、実行・失敗時の列状態と既存値を確認する。これは方式の記録であり、Migration実装・開発DB適用・検証完了を示さない。

実装後の追記: 2026-12-10にMigrationを追加し、専用の使い捨てDBで既存値・索引保持、NULL有無によるdownの分岐、再upを検証した。開発DBへは未適用。[検証記録](../../uat-shots/issue-32/README.md)を参照する。

## 評価ランキングの集計と比較

2026-11-26ユーザー依頼による設計補足。Q-14・F-21・SC-11の確定要件を満たすため、実装計画の比較方式を補強する。今回の依頼は設計・検証観点の補足であり、機能実装への着手承認や検証完了を示さない。

- レビューがある書籍を対象に、書籍ID・タイトル・著者・画像URLと、レビューの評価合計・件数を単一の集計SELECTで取得する。レビュー全行をPHPへ展開せず、書籍と集計値を同じ読み取り時点で揃える。表示用平均・順位の保存列、キャッシュ、期間別条件は追加しない。
- 比較する2冊の評価合計をS_A・S_B、件数をN_A・N_Bとし、S_A×N_BとS_B×N_Aを整数として比較する。等しい場合だけ件数降順、さらに書籍ID昇順で比較する。件数は対象条件により正であり、平均の除算結果・表示値・浮動小数点数を順位比較に使わない。
- MySQLの整数AVGには有限の小数精度があり、withAvg()の結果をそのまま順位比較へ使うと、異なる平均が同値になり得る。PHPの通常の整数乗算も桁あふれ時に浮動小数点へ変わるため使わず、整数文字列を維持して導入済みbrick/math 0.12.3のBigIntegerで交差積・件数・IDを比較する。追加インストールやcomposer.json・composer.lockの変更は行わない。既存の間接依存を直接参照するため、将来の依存更新時には同ライブラリの存在と互換性も確認する。
- 全候補の集計結果をPHPで並べてから上位10冊を選び、キーを0から振り直して既存Bladeへ渡す。先にAVG・ID等で10冊へ絞らない。順位比較に必要な全候補を取得するため、候補書籍数Bに対して取得メモリはO(B)、並べ替えはO(B log B)を見込む。二重の総当たりSQLを避ける方式であり、大規模化時のDB内選抜の最適化は今回に含めない。
- Bladeへ渡すreviews_countは集計件数、reviews_avg_ratingは評価合計／件数から得た表示用の値とする。BigRationalから表示用の数値へ変換し、DBの有限桁AVGを経由した二重丸めを避ける。この表示用変換を順位比較へ戻さず、小数2桁／1桁と星の表示は既存Bladeに任せる。
- リクエストごとに再集計する。投稿・評価更新・レビュー削除・書籍削除後の再表示で順位を更新し、最後のレビューがなくなった書籍は対象から除外する。上位の除外時には11番目の候補を繰り上げる。集計障害を空ランキングや入力エラーとして扱わず、既存の安全な共通500応答へ渡す。

選定根拠は[Q-14の回答要約](questions.md#回答済み決定済みの要約)、[SC-11](screens.md#その他の画面の差分)、composer.lockと導入済みvendor/brick/math/src/BigInteger.php・BigRational.php。MySQLの精度は[8.4のAVG実装](https://github.com/mysql/mysql-server/blob/8.4/sql/item_sum.cc)と[div_precision_increment](https://dev.mysql.com/doc/refman/8.4/en/server-system-variables.html#sysvar_div_precision_increment)を参照する。実環境の設定値やPHP 8.5での今回の処理の動作は、実装後の検証で確認する。

## 書籍一覧の評価順（Issue #31）

2026-12-10の補足依頼による方式設計。SC-01の未丸め平均降順と、同平均ID降順・未評価末尾を実現する。既存ランキングの件数降順→ID昇順とは別の比較器とし、RankingOrderをそのまま流用・変更しない。テーブル・保存列・Migrationは追加しない。

- 検索・ジャンル条件を適用した全候補について、レビューの評価合計と件数を書籍単位で集計する。レビュー全行をPHPへ取得せず、ジャンル中間行とのJOINで件数を水増ししない。レビュー0件の書籍も候補に残す。
- 評価あり同士は導入済みbrick/mathのBigIntegerで合計×相手件数の交差積を比較し、平均降順とする。同平均なら書籍ID降順だけで比較し、件数を優先しない。件数0は評価ありの後ろへ置き、未評価同士はID降順とする。0による除算は行わない。
- 全候補を比較した後で要求ページの10件を切り出し、LengthAwarePaginatorへ総件数・要求ページ・有効なGET条件を渡す。SQLの有限桁AVG・表示用小数・星・事前LIMITで候補を選ばない。
- 表示する評価あり書籍のreviews_avg_ratingは、BigRationalで合計／件数から表示用数値へ変換する。表示丸めは既存Bladeへ任せ、未評価はnullとする。表示値を順位比較へ戻さない。
- 候補数Bに対して取得メモリO(B)、比較O(B log B)。ページ内のgenresを一括取得して既存Bladeへ渡す。大規模データ向けのDB内選抜・索引追加・キャッシュは今回の範囲外とし、リクエストごとに再集計する。失敗を空結果へ置き換えず既存の安全な500応答へ渡す。

根拠は[既存ランキングの精度上の制約](#評価ランキングの集計と比較)、[SC-01](screens.md#sc-01-書籍一覧)、composer.lockの導入済みbrick/math 0.12.3。追加パッケージ・依存更新は不要。2026-12-10に実装し、T-14-02で精度差・同値順・未評価・ページ境界・再集計を確認した。[検証結果](../../uat-shots/issue-31/README.md)を参照する。

## マイ読書レポートのSQL集計

根拠: AF-05・AQ-08、2026-11-28・29ユーザー指示。集計元はログイン利用者本人が投稿したreviews。各SQLの `:user_id` は認証情報からバインドする。本人の全期間レビューを、表示時点の書籍・ジャンルとともに毎回再集計する（AQ-08-05・06）。集計履歴・保存列・期間指定を追加しない。変更・削除後は次回結果へ反映する。

### Issue #34の集計方式補足（2026-12-12）

ユーザーの「issueの更新と設計書の補足」依頼により、確定済みのAF-05・AQ-08-01〜06を満たす方式を補足する。文書補足後、同日のユーザー「実装お願いします」により、この方式と補足済み計画の採用・実装着手の承認を受領した。検証完了とは区別する。従来のSQL例のAVG・HAVING・ORDER BY・LIMITによる選抜を、SQLの合計・件数取得とPHPの正確な比較へ更新する。平均という業務上の意味や順位条件は変更しない。

- Webのauthミドルウェアを維持し、ReportControllerが認証利用者を取得して集計クラスへ渡す。集計クラスはQuery Builderで基本サマリー・評価分布・書籍別・ジャンル別を分離して取得し、Collection等でSC-14の表示用データへ変換する。送信user_id・期間条件から集計主体や対象を変更しない。
- シート3行19のEloquent優先原則に対し、本レポートの結合・集約は2026-12-12に採用したQuery Builder方式を例外として扱う。取得後のCollection処理と正確な平均比較を維持し、この例外を他機能へ広げない。
- 基本サマリー・評価分布はreviewsだけを対象にし、書籍集計にもbook_genreをJOINしない。所属ジャンルへ展開するのはジャンル集計だけとする。レビュー全行をPHPへ展開せず、DBで集約する。
- MySQLの整数AVGの有限桁では、異なる平均が同値になったり、4未満が4へ丸められたりするため、選抜・順位には評価合計Sと件数Nを使用する。書籍の対象判定はS >= 4×N（N > 0）、平均比較はS_A×N_BとS_B×N_Aの比較で行い、等しい場合だけ件数降順→対象ID昇順とする。PHPの通常整数乗算や浮動小数点の比較ではなく、導入済みbrick/math 0.12.3のBigIntegerで整数文字列を扱う。
- 両TOP5とも全候補の正確な比較後に最大5件を選び、キーを0から振り直す。SQLの有限桁AVG・表示値・事前LIMITで候補を選ばない。書籍B件・ジャンルG件の候補に対し、取得メモリO(B+G)、比較O(B log B + G log G)を見込む。大規模性能は未測定であり、DB内選抜の最適化・索引追加・キャッシュは今回の範囲外とする。
- 平均の表示値はBigRationalの合計／件数から変換し、DBの有限桁AVGを経由しない。書籍の星は有理数からHALF_UPで小数0桁に丸めた整数とする。基本サマリー・ジャンル平均の小数1桁表示は既存Bladeへ渡す数値に変換し、表示結果を選抜・順位へ戻さない。0件の平均はnullを渡し、既存Bladeの「-」分岐を使う。

根拠はAQ-08の確定回答、[既存ランキングの精度上の制約と依存](#評価ランキングの集計と比較)、composer.lockと導入済みvendor/brick/math/src/BigInteger.php・BigRational.php・RoundingMode.php。追加パッケージ・依存更新は行わない。以下のSQLは取得の設計例で、今回DBで実行・検証した結果ではない。

### 基本サマリー

```sql
SELECT
    COUNT(*) AS total_reviews,
    COUNT(DISTINCT book_id) AS books_read,
    SUM(rating) AS rating_sum
FROM reviews
WHERE user_id = :user_id;
```

同じ本への複数投稿は総レビュー数にすべて含め、読了冊数だけbook_idの重複を除く。平均はrating_sum／total_reviewsで本人全レビューのAVGと同じ意味になる。読書計画のcompleted件数や本人が登録したbooksの件数へ置き換えない。book_genreとのJOINは行わず、複数ジャンルによる水増しを防ぐ。0件時のSQL結果は件数0・合計NULLであり、除算せず表示用平均をnullとする。画面の「-」への対応は[SC-14](screens.md#sc-14-マイ読書レポート)を参照し、未評価を平均0点として集計に戻さない。

### 評価分布

```sql
SELECT rating, COUNT(*) AS review_count
FROM reviews
WHERE user_id = :user_id
GROUP BY rating
ORDER BY rating;
```

評価は既存の整数1〜5。結果を表示用の1〜5の区分へ対応付け、投稿がない区分も整数の件数0で用意する。総件数は基本サマリーのtotal_reviewsと一致する。特定の本の最新レビュー1件へ絞る処理は入れない。

### 高評価書籍TOP5

```sql
SELECT b.id, b.title, b.author, b.image_url,
       scored.rating_sum, scored.review_count
FROM books AS b
JOIN (
    SELECT book_id, SUM(rating) AS rating_sum,
           COUNT(*) AS review_count
    FROM reviews
    WHERE user_id = :user_id
    GROUP BY book_id
) AS scored ON scored.book_id = b.id;
```

本人の全レビューから書籍単位の合計・件数を求め、集計後に正確な平均4以上で絞る。集計前にratingが4未満のレビューを除かない。GROUP BY後にbooksの表示情報を接続することで、同じ本を重複掲載せず、MySQLのONLY_FULL_GROUP_BYにも沿う構造とする。

[上記の比較方式](#issue-34の集計方式補足2026-12-12)により未丸め平均降順→本人のレビュー件数降順→書籍ID昇順で最大5件を選ぶ（AQ-08-01・02）。星へ変換した値を順位へ戻さない。表示変換は[SC-14](screens.md#sc-14-マイ読書レポート)を参照する。

### ジャンル別評価傾向TOP5

本人のレビューを対象にジャンル別の合計・件数を求め、正確な平均の高い順で最大5件とする。AQ-08-03の回答に従い、1件のレビューを各所属ジャンルへ1件ずつ計上する。

```sql
SELECT g.id, g.name, SUM(r.rating) AS rating_sum,
       COUNT(*) AS review_count
FROM reviews AS r
JOIN book_genre AS bg ON bg.book_id = r.book_id
JOIN genres AS g ON g.id = bg.genre_id
WHERE r.user_id = :user_id
GROUP BY g.id, g.name;
```

件数はレビュー投稿数であり、書籍数ではない。book_genreのUNIQUE(book_id, genre_id)を前提に、同じレビューを同一ジャンルへ二重に数えない。複数ジャンル間では同じレビューをそれぞれ数えるため、ジャンル別件数の合計は総レビュー数を超え得る。書籍平均を再平均する方式へ変更しない。同点はレビュー件数降順→ジャンルID昇順（AQ-08-02）。書籍の平均4以上条件をジャンルへ適用しない。0件表示は[SC-14](screens.md#sc-14-マイ読書レポート)を参照する。

SQLの列名は集計用とし、[SC-14のレポート画面](screens.md#sc-14-マイ読書レポート)の `$stats` 内の `summary`・`rating_distribution`・`top_rated_books`・`genre_ratings` へ対応付ける。評価分布は値を1〜5の順に並べた0始まりのCollection、高評価書籍の `rating` は表示用の整数、ジャンルの `count` はreview_countから整数へ対応させる。基本統計の件数・冊数も整数とし、両TOP5は連続キーのリストにする。SQLの合計・件数と、画面の平均・星数を別の値として扱う。

## 外部キーと親削除時の動作

| 子の列 | 参照先の親 | ON DELETE | 根拠 |
|---|---|---|---|
| `books.user_id` | `users.id` | CASCADE | S12 行24 |
| `reviews.user_id` | `users.id` | CASCADE | S12 行35 |
| `favorites.user_id` | `users.id` | CASCADE | S12 行44 |
| `review_likes.user_id` | `users.id` | CASCADE | S12 行58、Q-11 |
| `reviews.book_id` | `books.id` | CASCADE | S12 行36、Q-20 |
| `favorites.book_id` | `books.id` | CASCADE | S12 行45、Q-20 |
| `book_genre.book_id` | `books.id` | CASCADE | S12 行51、Q-20 |
| `review_likes.review_id` | `reviews.id` | CASCADE | S12 行59、Q-11・20 |
| `reading_plans.book_id` | `books.id` | CASCADE | AQ-09-09。所有者が別の計画も含む |
| `book_genre.genre_id` | `genres.id` | **RESTRICT** | S12 行52、Q-12・21 |

**確定した採用理由：** Q-20の物理削除・関連行削除に合い、アプリのコード量と参照・保守負担を抑えられるためCASCADEを使う。書籍削除はレビュー→いいねまで連鎖し、お気に入り・ジャンル中間行も消す。ジャンル本体・ユーザーは残す。レビュー単独削除はそのいいねだけを消す。

**実装時の注意：**

- 他利用者の関連行も物理削除され、通常操作では復元不可。本人認可・削除確認はアプリで行う。古いURLで削除済み対象を開くと404。
- FKを有効にし、各段の連鎖とレビュー単独削除を検証する。多件数では削除時間・ロックに注意し、今回の非同期削除・件数上限は追加しない。
- CASCADEされた子・孫のEloquent削除イベントは前提にしない。ファイル・外部連携・将来のキャッシュ／検索同期は別設計。
- ジャンルはアプリで事前確認し、確認後の紐付け追加もDBのRESTRICTで拒否して同じ確定文言を返す。ユーザー削除は機能外だが、DBで行えば表の制約による広い連鎖が発生する。

## CRUD表

以下は基本段階のF-01〜28のCRUDを保持する。応用で変わる所有者・読書計画・通知・レポートは後述の応用CRUDを優先する。

C=作成、R=参照・存在／一意性検証・本人判定・集計・応答作成用の取得、U=更新、D=削除、D連=DBのCASCADE、C/D=トグル。共通認証・ナビ・リダイレクト先の別機能の取得は重複計上しない。—は業務操作なし、未確定は未指定、対象外は単一業務CRUDへ分類しない意味。現行実装の業務処理に伴う参照を反映し、SQL本数・JOIN方式は定めない。

| 機能 | users | books | genres | book_genre | reviews | favorites | review_likes | 認証補助（詳細未確定） |
|---|---|---|---|---|---|---|---|---|
| F-01 会員登録 | RC | — | — | — | — | — | — | 未確定 |
| F-02 ログイン | R | — | — | — | — | — | — | 未確定 |
| F-03 ログアウト | — | — | — | — | — | — | — | 未確定 |
| F-04 書籍一覧 | — | R | R | R | R | — | — | — |
| F-05 書籍詳細・レビュー閲覧 | R | R | R | R | R | R | R | — |
| F-06 書籍登録 | — | RC | R | C | — | — | — | — |
| F-07 書籍編集 | — | RU | R | RCD | — | — | — | — |
| F-08 書籍削除 | — | RD | — | D連 | D連 | D連 | D連 | — |
| F-09 ジャンル紐付け | — | R | R | RCD | — | — | — | — |
| F-10 ジャンル一覧 | — | R | R | R | — | — | — | — |
| F-11 ジャンル詳細 | — | R | R | R | — | — | — | — |
| F-12 ジャンル登録 | — | — | RC | — | — | — | — | — |
| F-13 ジャンル編集 | — | — | RU | — | — | — | — | — |
| F-14 ジャンル削除 | — | R | RD | R | — | — | — | — |
| F-15 レビュー投稿 | — | R | — | — | C | — | — | — |
| F-16 レビュー編集 | — | R | — | — | RU | — | — | — |
| F-17 レビュー削除 | — | R | — | — | RD | — | D連 | — |
| F-18 レビューへのいいね | — | R | — | — | R | — | R・C/D | — |
| F-19 お気に入り登録・解除 | — | R | — | — | — | R・C/D | — | — |
| F-20 お気に入り一覧 | — | R | — | — | — | R | — | — |
| F-21 評価ランキング | — | R | — | — | R | — | — | — |
| F-22 API書籍一覧 | — | R | R | R | R | — | — | — |
| F-23 API書籍詳細 | R | R | R | R | R | — | — | — |
| F-24 API書籍登録 | R | RC | R | C | R | — | — | — |
| F-25 API書籍更新 | R | RU※ | R | RCD | R | — | — | — |
| F-26 API書籍削除 | — | RD | — | D連 | D連 | D連 | D連 | — |
| F-27 初期データ投入 | RC | RC | RC | RCD | RC | RC | RC | — |
| F-28 基本テスト | 対象外 | 対象外 | 対象外 | 対象外 | 対象外 | 対象外 | 対象外 | 対象外 |

- F-06・07とF-09の中間行操作は重複。紐付け更新は追加C・解除Dで、独立画面は作らない。
- F-05のfavorites・review_likes参照は状態・件数表示。F-20にジャンル・レビュー参照は加えない。
- F-10・14のbooks参照は、現行のbooksリレーションによる書籍数集計・紐付き有無の確認を反映する。
- F-14のDは紐付きなしの場合のみ。拒否時はgenres・book_genreとも削除しない。F-25のRU※は基本段階の書籍・登録者更新を表す。応用ではAF-04を優先し、Policyで現在の所有者を確認して送信user_idを無視し、保存値はAuth::id()へ固定する。
- F-17・18のbooks参照は、操作前の親書籍の存在確認・共有ロックを含む。
- F-24・25のreviews参照は、保存と同じトランザクション内で行う応答用のレビュー取得・件数・平均集計。投稿者名の取得はusersのRに含める。
- F-27はfirstOrCreate・sync・create・syncWithoutDetachingと依存先の参照を含む。reviewsのRはいいね対象のサンプル照合、Cはレビュー投入を表す。レビュー事前削除や既存ユーザー・ジャンル・書籍の値更新は加えない。F-28の準備・後片付けを業務CRUDへ展開しない。

### 応用のCRUD差分

基本の表へ加える責務を示す。認証・共通ナビの取得は基本表と同様に個別CRUDへ重複計上せず、以下で必要なものだけ示す。

| 機能 | users | books | genres・book_genre | reviews | reading_plans | notifications |
|---|---|---|---|---|---|---|
| AF-01 検索・並び替え | — | R | R | R（平均評価） | — | — |
| AF-02 任意項目の登録・編集 | — | RC／RU | 既存F-06・07・09を維持 | — | — | — |
| AF-03 ISBN情報取得 | — | —（取得のみで保存しない） | — | — | — | — |
| AF-04 認証書き込みAPI | R（保存直前の主体確認・応答用投稿者取得） | RC／RU／RD | 既存の保存・解除 | 応答用R・書籍削除のD連 | 書籍削除時のR・D連 | 書籍経由で関連通知をアプリ側削除（D） |
| AF-05 本人の読書レポート | — | R | R | R（本人の集計元） | — | — |
| AF-06 計画一覧・作成・編集・読了・削除 | R（保存・削除時の利用者行ロック） | R | — | — | RCUD（許可はpermissions-api.md） | 計画明示削除のD |
| AF-07 日次通知・期限切れ更新 | R（通知先の計画所有者） | R（通知用書名） | — | — | RU | RC（既存通知の重複確認・通知作成） |
| AF-08 通知一覧・未読件数・既読 | — | — | — | — | — | RU |
| F-08 Web書籍削除の応用追加分 | — | 既存F-08を維持 | 既存F-08を維持 | 既存F-08を維持 | R・D連 | D（関連通知のアプリ側削除） |
| F-27 応用Seederの追加分 | R（計画者の取得） | R（計画対象書籍の取得） | — | — | C（指定6計画の追加） | — |

AF-06のusers参照は共通認証ではなく、計画操作を直列化するための業務処理として計上する。AF-07のusers参照は通知先の取得、notificationsのRは既読を含む送信済み通知の確認を表す。F-08とAF-04の書籍削除は、どちらも関連計画を取得・ロックして通知を削除した後、書籍削除による計画CASCADEを行う。F-27の追加分は基本表のCRUDと併せて読む。APIトークンの保存直前の再取得は標準補助表personal_access_tokensのRであり、詳細は[APIの判定と保存](behavior.md#応用apiの判定と保存)に従う。

書籍削除による計画CASCADEと、それに伴う関連通知削除は確定済み。通知には計画への物理FKがないため、[behavior.mdの削除単位](behavior.md#通知の既読と削除)に従ってアプリ側で処理する。日次処理の順序・部分失敗・再実行は[behavior.md](behavior.md#応用の日次バッチ)だけで定義する。

## 埋まらなかった箇所

2026-11-19の承認により、DB構成・NULL・日時・採番・比較方式は上記の共通定義へ反映した。既存password_reset_tokens・sessions・cache・jobs系の標準補助テーブルを保持し、新しい認証フローは追加しない。公開設定例のセッション保存先はdatabase、テストではarrayを使用する。既存テーブルの日時精度・NULL条件を維持し、既存データを削除・再作成しない。

books.isbn・published_date・description・image_urlのNULL許容は上記の物理定義に従う。APIの省略・null・空文字の扱いは[入力定義](permissions-api.md#入力定義)、Webの空欄は[入力チェック](screens.md#入力チェックとエラーメッセージ)を参照する。Issue #1では物理定義を検証する。

API更新の登録者変更（Q-18）、JSON詳細・検索とページ（Q-22）、保存競合・障害（Q-23）は2026-11-22確認のQA回答をpermissions-api.md・behavior.mdへ反映した。これは基本段階の反映記録であり、応用では本書のNULL許容・追加2表・キャストを優先する。APIの所有者変更はAF-04の認証利用者強制へ置き換える。Q-19の基本文言の採用履歴と応用AQの現在の回答状態はquestions.mdを参照する。


### 応用の残る確認と反映範囲（2026-12-08）

業務決定と開発側の物理設計案を区別する。既存値・UNIQUEを維持し、NULL許容への移行でもデータの破棄・再作成を前提にしない。残る物理・保存方針は[questions.mdの残件](questions.md#未確定事項の確認先一覧)を参照する。今回の変更は文書のみで、DBや過去の検証結果を変更しない。
