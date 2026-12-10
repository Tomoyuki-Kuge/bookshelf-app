## 概要と背景

WebのISBNと既存published_dateを空欄で保存できるようにし、Google Booksによる補完と失敗後の手入力保存を接続する。公開APIのPOST・PUTでは両項目の必須を維持する。

- 応用の着手順: 3 / 9（実装単位15）
- 対象: AF-02・03、SC-02〜04、AQ-03-01・AQ-09-03・04・23・25
- 前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（単位13）のBookの日付キャスト・Resourceの日付整形は実装済み。
- 着手前（2026-12-10確認）: DBはISBN・出版日ともNOT NULL、Web/APIは必須、Web保存は無条件Carbon::parse、ISBN取得経路は未定義だった。今回のローカル実装でWeb任意化・NULL保存・ISBN取得を接続し、隔離DB・画面で確認した。開発DBへのMigration適用は未実施。
- 作業ブランチ: issue-32-optional-isbn-google-books。開始コミット: 021fdb36f32c33be02cc73738371f2db31aa91a8。

2026-12-10のユーザー回答でAQ-09-03・04の推奨案3点を採用し、その後の依頼により設計・本Issueを同期した。元QAの未指定・保留と今回の追加決定を区別する。その後にユーザーの実装着手承認を受領し、実装と自動テストをimplementerへ委任した。初回429テスト成功、PC／モバイルのAC4件確認を完了した。2026-12-11のレビュー修正・補強後は449テスト成功、取得応答の画面再確認も完了した。実Google Booksの取得成功・実キー有効性と開発DBへの適用は未確認。

## 設計の参照先

[features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

仕様の正本は設計書。以下のリンク先mainへの今回の設計差分の反映は未実施で、現時点では作業ブランチのローカル文書に記録している。計画は会話で管理し、専用の恒久計画書は増やさない。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の単位15と同期。疑似外部応答の画面UATと実サービス成功は区別する。

- [x] AC-15-01: WebでISBNと出版日を空欄にして複数の書籍を登録すると、いずれも登録でき、詳細では両項目が未登録として表示される。
- [x] AC-15-02: Webで既存書籍のISBNと出版日を空欄にして更新すると、再表示した編集フォームは空欄になり、出版日が現在日付に置き換わらない。
- [x] AC-15-03: 空の入力欄を持つ登録フォームで完全な取得情報がある13桁ISBNを検索すると、書籍情報が補完され、確認・修正してから通常の登録操作で保存できる。
- [x] AC-15-04: 認証が有効な状態で外部取得に失敗した後も、書籍情報を手入力して通常の登録・更新を完了できる。

確認方法・結果: APIのISBN・出版日必須と422はT-15-04で確認する。出版日未取得だけで自動入力全体を中止しない。取得中保存・後着応答・二重送信は[README](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/README.md#要件定義書外の決定事項)の確定条件に従う。2026-12-10に疑似外部応答のPC／モバイルUATでAC4件と取得待ち／後着の画面観点を確認し、[検証記録](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-32/README.md)へ保存した。候補・欠落値・日付・エラーの追加決定はT-15-05〜07でも確認した。実Google Booksはキーなし429の疎通のみで、実取得成功・実キー有効性は未確認。

テスト観点: [単位15](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)（T-15-01〜T-15-08）。

## スコープの切り分け

### 今回の実装範囲

- 新規Migrationでbooks.isbn・published_dateをNULL許容へ変更し、既存値・関連・列名・型・ISBN一意索引を保持する。
- Webの登録・更新はISBN／出版日の省略・空欄をNULLへ揃える。値ありの13桁半角数字・ハイフンなし・一意性・更新自身除外と、出版日の既存検証を維持する。NULLを現在日付へ補わない。
- API POST・PUTは両項目必須を維持し、省略・null・空文字は422とする。ResourceはISBNが文字列／null、出版日がY-m-d／nullの既存契約を維持する。
- Web認証付きGET /books/isbn/{isbn}を追加し、5項目の補完JSONを提供Bladeへ接続する。取得だけでは保存せず、ジャンルは変えない。通常保存は本人Policy・原子保存・既知ISBN重複の入力エラー化を維持する。
- 取得中も手編集・保存可、保存時点の画面値を使用し、後着成功応答は対象項目を上書きする。ISBN空欄を含む複数POSTは別要求として扱う。

### 今回確定した追加仕様

- ISBN検索の先頭候補を使用し、複数著者は「、」で連結。追加のISBN完全一致選別は行わない。
- 欠落したタイトル・著者・説明・画像は空欄相当で返す。説明のHTMLは表示用テキストへ変換し、画像はthumbnail、なければsmallThumbnailのHTTP(S) URLを使用。文字数超過は切り詰めず通常保存時に既存検証する。
- 出版日は実在するYYYY-MM-DDのみ。年のみ・年月のみ・欠落・無効日はnullとし、他項目を補完する。提供Bladeは出版日nullなら既存日付欄を維持する。
- 失敗はerror付きJSON。400（桁数不正／半角数字以外）・404（該当なし）・429（クォータ超過）・500（通信等の取得障害）と、当該経路専用401を適用する。文言の正本はpermissions-api.md「ISBN取得の入出力」。

### 対象外・後続

- 完成済みBlade、docs/reference/、保護対象.envは変更しない。既存データを破棄せず、表再作成・migrate:freshを使わない。
- published_atへの改名、ISBNチェックディジット検証、出版日の推測補完、取得だけでの登録、タイトル・著者一致による拒否は追加しない。
- SanctumとAPI所有者制限は[#33](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/33)、応用全体のカバレッジ80%以上の横断確認は単位21へ分ける。

## 実装方式の補足と順序

1. 設計へ追加決定・方式補足を先に反映し、ユーザーの実装計画への着手承認を受領済み。
2. 新規Migrationで既存値・索引を維持してNULL許容へ変更する。downはどちらかの列にNULLがあれば両列の変更前に中止し、補完・削除しない。NULLなしの場合だけNOT NULLへ戻す。移行・巻き戻しは書き込み停止下で扱う。
3. Web BookRequestと保存処理を変更する。APIの必須条件、BookのdateキャストとResourceの形式は維持する。
4. 専用Controllerと専用FormRequestでISBN取得を接続する。経路isbnを検証し、標準422を指定400のerrorへ変換する。認証を先行し、専用401はISBN取得経路だけへ適用する。
5. Laravel標準HTTPクライアントと導入済みGuzzleで固定Google Books URLへq=isbn:{ISBN}を送る。追加パッケージなし、接続3秒・全体10秒・自動再試行なし。APIキーの設定口をconfig/services.phpと公開設定例へ用意し、秘密値は応答・ログへ出さない。
6. Google側429と応答内で明示されたクォータ／レート制限を429へ、それ以外の非成功HTTP・通信例外・タイムアウト・JSON不正・利用できない応答構造を500へ分類する。空結果404と構造不正500を区別し、外部エラー本文を転送しない。
7. implementerが実装・自動テストを担当し、変更PHPのPint後に初回全429テスト成功。レビュー補強後の最新結果は後段を参照。親が差分レビュー・PC／モバイルUATを行い、結果を検証記録へ分けて保存した。

方式の詳細・根拠はbehavior.md「ISBN取得の接続方式（Issue #32）」とdata.md「ISBN・出版日のNULL許容への移行（Issue #32）」を参照する。方式補足を元QAの指定や実装済みの事実として扱わない。

## 検証

[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT-15-01〜08と同期。観点定義は以下、実施結果は後段と検証記録を参照する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-15-01 | ISBN・出版日のDB NULL許容、既存値・関連・一意制約保持、Web空欄と複数NULL保存を確認する。downはNULLありで変更前中止・値不変、NULLなしでNOT NULL復帰を隔離DBで確認する。 | 正常系 | data.md・screens.md |
| T-15-02 | 入力ISBNの13桁・半角数字・一意性・更新自身除外、出版日の有効日付をWeb/APIで確認する。APIは両項目必須。 | 異常系 | screens.md・permissions-api.md |
| T-15-03 | WebのNULL出版日を現在日付へ変えず、保存値・dateキャスト・ResourceのY-m-d／nullを照合する。 | 境界値 | data.md |
| T-15-04 | API POST・PUTのISBN・出版日は省略／null／空文字を422とし、PUTで保持・消去せず、拒否前後の保存値を維持する。description/image_urlの従来任意契約と区別する。 | 異常系 | permissions-api.md・AQ-03-01 |
| T-15-05 | Http::fakeと実通信禁止で成功・該当なし・通信失敗を再現し、固定取得先・ISBNクエリ・先頭候補・著者連結・説明テキスト化・画像優先順を確認する。取得前後のDB不変、失敗後のWeb手動登録・更新も照合する。 | 正常系 | behavior.md |
| T-15-06 | ISBN取得の桁数／非数字400・該当なし404・クォータ429・通信等500・未認証401の指定errorと認証先行を確認する。欠落・年／年月・無効日はnullで他項目を補完し、欠落値は空欄相当、上限超過は切詰めず保存検証する。他経路の認証応答不変も確認する。 | 異常系 | permissions-api.md・behavior.md |
| T-15-07 | 取得待ち中は手編集・保存可で、保存時点の画面値を使い、後着成功応答は対象項目を上書きする。ISBN空欄を含む同内容の複数POSTは別要求とし、タイトル・著者一致だけで拒否しない。 | 境界値 | [README](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/README.md#要件定義書外の決定事項)・AQ-09-23・25 |
| T-15-08 | 書籍・ジャンルの原子保存、既知ISBN重複だけの入力エラー化、他障害時の取消を回帰確認する。 | 異常系 | behavior.md |

- PHP 8.5／Laravel 10.50.4／MySQL 8.4のコンテナと専用testing DBを使用。APP_ENV・設定キャッシュ・DB接続を子プロセスへ継承し、保護対象.envの直接・間接読み込みを避ける。既存開発DB・共有testing DBを初期化しない。
- 外部応答はHttp::fake()と実通信禁止で再現し、取得前後のDB不変、空欄保存、拒否後の保存値不変、入力保持、通常保存と認可・競合を確認する。
- 手動ACと自動テストを分け、疑似応答UATと実Google Booksへの疎通も分ける。実接続はキーなし429のみで、実取得成功・実キー有効性は未確認。過去の合格記録を今回の結果へ転用しない。

## 実施結果・残件

- 初回自動テスト: 429 tests / 11,090 assertions、46.153秒、終了0。関連97 tests / 2,634 assertions成功。変更PHP12ファイルのPint、git diff --check成功。
- 2026-12-11レビュー補強後: 全449 tests / 11,560 assertions成功。片側だけの任意項目・他の保存列とジャンル集合・非空の業務8表の保存値・不完全日付時の他項目補完を追加検証。取得応答はJSONの空配列／空オブジェクトを区別し、不正構造を500にするよう修正。判定方法と追加結果は検証記録を参照。
- 手動: PC 1440×1000・モバイル390×844でAC-15-01〜04、取得待ち中の編集・保存、後着上書き、年月日欠落時の既存日付維持を確認。レビュー修正後は不正構造500・正当空結果404の入力保持と、正当な空情報／完全情報の補完を両画面で再確認。外部応答はUAT専用Http::fakeで再現。
- 隔離コピーへの5種類の誤実装をアサーション失敗として検出し、正常対照・正常復帰は49件／830 assertions成功。取得10操作前後の業務8表全保存値一致。詳細な件数・証拠は検証記録の2026-12-11追記を参照。
- 検証記録と40枚の画像: [uat-shots/issue-32/README.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-32/README.md)。今回のローカル差分は未コミット・未pushのため、mainの参照先への反映は未実施。
- 実Google Booksへのキーなし検索はHTTP429 / rateLimitExceeded。実サービスの取得成功・実キー有効性は未確認。キー設定口のみ用意し、秘密値は取得・投入していない。
- 開発DBへのMigration適用、カバレッジ測定は未実施。Sanctumは#33、応用全体80%以上の横断確認は単位21。
- 初回UATは10冊・ジャンル・利用者の限定削除後に業務8表0件を確認。レビュー後UATは書籍保存なし・ジャンル画面削除済み。利用者の限定削除は照合条件不一致で未実施、終了時の8表0件再確認はできていない。その後、専用UAT／MySQLコンテナとtmpfs DBを停止・自動削除した。既存3サービス・開発DBを維持した。
- 実装・設計・検証記録は未コミット・未push。既存のdocs/CODEX_HANDOFF.mdの変更と未追跡.playwright-mcp/を保持。PR作成・Issueクローズは未実施で、openを維持する。
