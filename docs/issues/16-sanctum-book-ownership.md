## 概要と背景

GETの公開を維持し、書き込みはBearer認証・現在所有者のPolicy・認証主体への登録者固定で保護する。

- 応用の着手順: 4 / 9（実装単位16。基本1〜12は履歴として保持）
- 対象: AF-04、AP01〜05
- 現状（2026-12-12のローカル確認）: 書籍APIは全経路公開。Sanctum依存・トークンtrait・標準トークンMigrationはなく、API保存は送信user_idを検証・保存する。ValidateApiJsonはグローバルで先行する。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: API書き込みの認証・認可・保存結果はTで確認し、ブラウザGETのACだけで完了としない。応用3の後に最終入力契約を回帰確認するが、所有者制限の実装自体は応用3を必須としない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29に9件のIssueとして登録。2026-12-12のユーザー依頼により現行QA・設計へ本文を同期した。AQ-04-01・03は回答済み、AQ-04-02は開発側設計であり、旧本文の「仕様保留中」を現行の状態へ更新する。文書・本文の同期時点では追加方式を推奨案とした。その後の実装承認は後述のとおりで、検証完了とは区別する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位16へ追加した原文。2026-12-12にPC／モバイルで確認した。開発側方式と検証の詳細は下記へ分ける。

- [x] AC-16-01: ログインしていないブラウザから/api/v1/booksへアクセスすると、一覧がdata・links・meta付きのJSONで表示される。
- [x] AC-16-02: ログインしていないブラウザから存在する書籍の/api/v1/books/{id}へアクセスすると、書籍・ジャンル・レビューを含む既存形式のJSONが表示される。

確認時期: API書き込みの認証・認可・保存結果はTで確認し、ブラウザGETのACだけで完了としない。応用3の後に最終入力契約を回帰確認するが、所有者制限の実装自体は応用3を必須としない。

## スコープの切り分け

### 今回の実装範囲

- Laravel 10／PHP 8.5の指定環境で採用するSanctum依存・標準トークン管理・User traitと必要設定を整える。採用版は3.3.3で、設定・物理定義は方式案を参照する。PHP 8.5での動作は依存条件だけで保証せず実機テストで確認する。
- GET一覧・詳細は公開、POST・PUT・DELETEはauth:sanctumとBearerを必須にする。未認証・不正／期限切れ／失効トークンは401、Cookieだけの書き込みも拒否する。
- Bearerの利用者・Policyへ渡す利用者・Auth::id()を一致させる。有効Bearerと別利用者のCookieが共存してもBearer主体を採用する。
- POST・PUTのbody user_idは未指定・別人・不正型・配列を含めて無視し、必須・型・存在検証へ使わない。保存値は認証中のAuth::id()へ強制する。
- PUT・DELETEは保存済みの現在所有者をBookPolicyで先に確認し、他者は403。トランザクション内の再取得・存在／所有者再確認を行い、拒否時は保存値を変更しない。
- 既存Resource・data／links／meta、201／200／204本文なしを維持する。401はmessage=Unauthenticated.、403はerror=この操作を実行する権限がありません。とし、余計なキー・HTML遷移を付けない。管理側の個別発行・更新・失効と30日期限は確定済み。複合エラー順・競合時の扱い・期限境界は後述の採用方式に従う。

### 対象外・維持する既存動作

- 利用者向けトークン発行API、新しい業務API、CookieだけでのAPI書き込み、送信user_idによる登録者移譲は追加・許可しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-16-01 | GET公開と既存成功構造、POST201／PUT200／DELETE204本文なしを確認する。 | 正常系 | permissions-api.md |
| T-16-02 | Bearerなし・不正・期限切れ・失効、Cookieのみ／Cookie＋無効Bearerは401とし、message=Unauthenticated.、余計なキー・HTML遷移なしを確認する。 | 異常系 | permissions-api.md |
| T-16-03 | Cookieと有効Bearerの利用者が異なる場合も認証・Policy・Auth::id()をBearerの利用者へ一致させる。 | 境界値 | permissions-api.md |
| T-16-04 | 送信user_idの未指定・他人・不存在・不正型・配列を無視し、POST／PUT所有者をAuth::id()へ固定。無視する項目を422にしない。 | 異常系 | permissions-api.md |
| T-16-05 | 現在所有者以外のPUT／DELETEは指定errorの403。所有者の書換え前と保存時再取得後に認可し、拒否前後の関連保存値を比較する。 | 異常系 | permissions-api.md・behavior.md |
| T-16-06 | 管理手順によるトークン個別発行・失効・30日期限と利用者向け経路なしを確認する。複合エラー優先順は採用した開発側方式に従って検証する。 | 境界値 | AQ-04-02・03 |
| T-16-07 | 認証主体の削除／失効と保存、対象の同時変更／削除、DB障害時取消を検証し、送信user_idの参照ロックを残さない。 | 異常系 | behavior.md |
| T-16-08 | Web任意・API必須のISBN／出版日と公開Resource、既存Web認証を回帰確認する。 | 正常系 | permissions-api.md・screens.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

Sanctum標準のトークン管理データを扱う。reading_plans・notificationsの業務追加2表と区別し、管理側の個別発行・更新・失効、30日期限は確定済み。標準トークン表の方式案と業務追加2表を混同しない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 方式補足・残る確認事項（2026-12-12）

### 確定済みの仕様

AQ-04-01・03のエラー本文と管理運用、AQ-03-01のAPI POST／PUTのISBN・出版日必須は現行QAで確定済み。HTTPの401／403、Bearer限定・所有者固定を保留へ戻さない。根拠は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。

### 開発側の方式（2026-12-12に採用・実装着手承認）

- 判定順は400→401→404→403→422とし、既存の正規化前JSON検査を維持する。未認証＋不正JSONは400。未知の経路・非対応メソッドを一律401にしない。POSTは対象解決・現在所有者確認を省く。
- Sanctum 3.3.3、sanctum.guard=[]、provider=users、SPA用ミドルウェアなし、sanctum.routes=falseを採用する。Webセッション認証を維持し、User trait・標準トークン表を導入する。
- 保存時は利用者→トークン→書籍→ジャンルID順にロック・再確認する。先行する主体削除・失効は401、書籍削除は404、所有者変更は403。保存側先行なら削除・失効側を待機させる。送信user_idの参照ロック・項目エラーは残さない。
- 期限案は作成日時から43,200分、期限ちょうどで無効。入口と保存時の再確認で判定し、再確認通過後の時間経過では保存を取り消さない。
- 管理手順案は標準createTokenで個別発行し、更新は新規発行と旧トークンの個別削除で行う。発行・更新・失効の手順を記録し、実運用トークンの発行や秘密値の文書保存は行わない。

詳細の正本は[behavior.md「Issue #33の判定・保存方式案」](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md#issue-33の判定保存方式案)、[permissions-api.md「認証構成・期限の方式案／管理手順案」](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md#issue-33の認証構成期限の方式案)、[data.md「Sanctum標準トークン表の方式案」](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md#sanctum標準トークン表の方式案issue-33)。追加検証案はtest_case.mdの単位16を参照する。設計差分はローカルで未コミット・未pushのため、上記mainリンクへ今回の補足が反映されるのは公開後となる。

文書補足後、2026-12-12のユーザー「実装お願いします」により補足方式を含む計画の採用・実装着手を承認された。親が必要な設計更新を先に行い、implementerへ実装・自動テストを委任し、親が差分レビュー・画面UATを担当する。開発DBへのMigration適用は別途の指示・対象環境確認後に行う。

文書同期時点では実装・パッケージ追加・DB操作・テスト・画面UATは実施していなかった。実装依頼後の結果は別途追記する。その後の実装・検証結果は次節を参照する。

## 実装・検証結果（2026-12-12）

- Sanctum 3.3.3・標準トークン表・Bearer限定認証・現在所有者Policy・認証主体への所有者固定を実装した。管理手順・期限・保存時の再確認と競合処理は採用方式へ対応する。
- 初回実装では変更PHP15ファイルのPint後、477 tests／11,971 assertionsが成功（86.315秒、終了0）。独立プロセスの実並行11ケース、PUT／DELETEの模擬再確認、期限境界、個別発行・更新・失効、Web回帰を含む。共有ツリーと隔離実行コピーのハッシュ一致・実クラスの参照先も確認した。
- AC-16-01・02は未ログインのPC／モバイルで確認。公開GET前後の業務8表全保存値一致、通常Webログイン・本人更新・他者の書籍操作ボタン非表示も確認した。書き込みの認証・認可は自動検証へ区別する。
- 完了根拠は[検証記録・証拠画像](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/uat-shots/issue-33/README.md)。記録・設計・アプリ差分はローカル未コミット・未pushで、mainリンクには公開後に反映される。
- 検証用利用者・書籍・関連を限定削除し、業務8表＋トークン表0件を確認。専用コンテナ・匿名DBボリューム・隔離コピーを削除した。既存3サービスと開発DBは維持し、共有vendorは同一lockへ同期した。
- 開発DBへのMigration適用、実運用トークン発行、カバレッジ測定は未実施。Composerの既存6パッケージ48 advisoriesの全体再監査も今回行っていない。
- コミット・push・PR作成・Issueクローズは行っていない。

## テスト内容レビュー後の補強（2026-12-12）

ユーザー依頼により、POSTの保存前再確認、DELETE実削除後の取消し、接続IDによる実ロック待機観測、非空の関連・無関係データの全保存値比較を補強した。仕様・アプリ・Bladeの追加変更はない。

変更PHP9ファイルのPint後、最終481 tests／12,501 assertionsが成功（91.943秒、終了0）。隔離コピーへPOST再確認省略・DELETEトランザクション省略・対象ロック省略・無関係通知の誤削除を各1種類ずつ注入し、すべてアサーション失敗で検出した。各注入後に復元し、正常復帰も確認した。共通ヘルパーの既存呼出先を含む回帰結果・条件・ログは上記検証記録へ追記した。画面UATは初回結果を維持し、今回再実施していない。
