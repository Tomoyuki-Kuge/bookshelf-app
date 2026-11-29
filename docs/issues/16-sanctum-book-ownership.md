## 概要と背景

GETの公開を維持し、書き込みはBearer認証・現在所有者のPolicy・認証主体への登録者固定で保護する。

- 応用の着手順: 4 / 9（実装単位16。基本1〜12は履歴として保持）
- 対象: AF-04、AP01〜05
- 現状（2026-11-29のローカル確認）: 書籍APIは全経路公開。Sanctum依存・トークンtrait・Migrationはなく、API保存は送信user_idを検証・保存する。ValidateApiJsonはグローバルで先行する。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: API書き込みの認証・認可・保存結果はTで確認し、ブラウザGETのACだけで完了としない。応用3の後に最終入力契約を回帰確認するが、所有者制限の実装自体は応用3を必須としない。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位16へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-16-01: ログインしていないブラウザから/api/v1/booksへアクセスすると、一覧がdata・links・meta付きのJSONで表示される。
- [ ] AC-16-02: ログインしていないブラウザから存在する書籍の/api/v1/books/{id}へアクセスすると、書籍・ジャンル・レビューを含む既存形式のJSONが表示される。

確認時期: API書き込みの認証・認可・保存結果はTで確認し、ブラウザGETのACだけで完了としない。応用3の後に最終入力契約を回帰確認するが、所有者制限の実装自体は応用3を必須としない。

## スコープの切り分け

### 今回の実装範囲

- Laravel 10／PHP 8.5の指定環境で採用するSanctum依存・標準トークン管理・User traitと必要設定を整える。具体版は開発側で互換性を確認する。
- GET一覧・詳細は公開、POST・PUT・DELETEはauth:sanctumとBearerを必須にする。未認証・不正／期限切れ／失効トークンは401、Cookieだけの書き込みも拒否する。
- Bearerの利用者・Policyへ渡す利用者・Auth::id()を一致させる。有効Bearerと別利用者のCookieが共存してもBearer主体を採用する。
- POST・PUTのbody user_idは未指定・別人・不正型・配列を含めて無視し、必須・型・存在検証へ使わない。保存値は認証中のAuth::id()へ強制する。
- PUT・DELETEは保存済みの現在所有者をBookPolicyで先に確認し、他者は403。トランザクション内の再取得・存在／所有者再確認を行い、拒否時は保存値を変更しない。
- 既存Resource・data／links／meta、201／200／204本文なしを維持する。401／403本文、JSON検査との優先順とトークン運用は回答後に確定する。

### 対象外・維持する既存動作

- 利用者向けトークン発行API、新しい業務API、CookieだけでのAPI書き込み、送信user_idによる登録者移譲は追加・許可しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-16-01 | GET公開と既存成功構造、POST201／PUT200／DELETE204本文なしを確認する。 | 正常系 | AF-04・permissions-api.md |
| T-16-02 | Bearerなし・不正・期限切れ・失効、Cookieのみ、Cookie＋無効Bearerを401とし、HTMLログインへ遷移しない。本文はAQ-04-01回答後に確定する（※仕様保留中）。 | 異常系 | AF-04・AQ-04-01 |
| T-16-03 | Cookieの利用者と有効Bearerの利用者が異なる場合も、認証・Policy・Auth::id()をBearerの利用者へ一致させる。 | 境界値 | permissions-api.md |
| T-16-04 | user_idの未指定・他人・不存在・不正型・配列を無視し、POST／PUTの登録者をAuth::id()へ固定する。無視する項目自体を422にしない。 | 異常系 | AF-04 |
| T-16-05 | 現在所有者以外のPUT／DELETEを403とし、所有者を書き換える前と保存時再取得後に認可する。拒否前後の関連を含む保存値を比較する。 | 異常系 | AF-04・behavior.md |
| T-16-06 | 認証・不正JSON・不存在・Policy・入力不正が重なった優先順と401／403本文、トークン運用を回答後に確定する（※仕様保留中）。 | 境界値 | AQ-04-01〜03 |
| T-16-07 | 認証主体の削除／失効と保存、対象の同時変更／削除、DB障害の取消を検証し、無視するuser_idの参照ロックを残さない。 | 異常系 | behavior.md |
| T-16-08 | 単位15のnullable入力と公開Resource、既存Webセッション認証を回帰確認する。 | 正常系 | AF-02・04 |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

Sanctum標準のトークン管理データを扱う。reading_plans・notificationsの業務追加2表と区別し、トークン運用の未回答部分は確定しない。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

AQ-04-01〜03（※仕様保留中）：401／403のJSON本文と新規文言、認証とJSON構文等の拒否優先順、トークン発行・失効・有効期限の運用。PUT省略はAQ-03-01を参照する。HTTPの401／403・Bearer限定・所有者固定は確定済み。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
