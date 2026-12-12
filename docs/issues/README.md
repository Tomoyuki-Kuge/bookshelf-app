# 実装Issue一覧

作成日: 2026-11-19 / 最終同期日: 2026-12-12（Issue #33・34。#31・32は2026-12-10、応用9件の初回同期は2026-11-29） / 最終整理日: 2026-12-12

基本12単位と応用9単位を、1単位1件でGitHub Issueに登録した。各本文の控えをこのディレクトリに保存する。仕様の正本は[設計書](../design/README.md)とし、Issue作成は実装・受け入れ確認の完了を示さない。

## 応用9単位のIssue（2026-11-29作成）

[採用した9件案](../design/advanced-issue-plan.md)を推奨着手順で登録した。実装単位は基本1〜12に続く13〜21とし、GitHub Issue番号とは区別する。各本文に確定範囲のAC原文とT原文、未回答AQ、実装前提・確認時期を記載した。

| 応用の着手順 | 実装単位 | GitHub Issue | 本文の控え |
|---|---|---|---|
| 1 | 13 | [#30 共通基盤・応用導線を接続する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30) | [本文](13-advanced-common.md) |
| 2 | 14 | [#31 書籍一覧の検索・並び替え・条件保持を実装する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/31) | [本文](14-book-search.md) |
| 3 | 15 | [#32 ISBN・出版日を任意化しGoogle Booksの入力補助を接続する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/32) | [本文](15-optional-isbn-google-books.md) |
| 4 | 16 | [#33 書籍APIへSanctum認証と所有者制限を適用する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/33) | [本文](16-sanctum-book-ownership.md) |
| 5 | 17 | [#34 本人レビューからマイ読書レポートを集計する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/34) | [本文](17-my-reading-report.md) |
| 6 | 18 | [#35 本人の読書計画CRUD・読了・状態絞り込みを実装する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/35) | [本文](18-reading-plan-management.md) |
| 7 | 19 | [#36 本人宛て通知の一覧・既読管理を接続する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/36) | [本文](19-notification-inbox.md) |
| 8 | 20 | [#37 応用Seederのランダム化と指定読書計画6件を準備する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/37) | [本文](20-advanced-seeders.md) |
| 9 | 21 | [#38 日次のリマインダー通知と失効処理を二段階で実行する](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/38) | [本文](21-reading-plan-daily-batch.md) |

- 9件を再取得し、タイトル・本文・open状態を確認した。本文控えは取得した本文と一致する。
- acceptance.mdへAC29項目、test_case.mdへT60項目を追加した。基本AC44項目と既存の履歴・チェックは保持し、応用ACはすべて未確認とする。
- 未回答AQの案を正式採用していない。仕様保留・後続依存・未実施を区別し、回答後に担当設計と確認項目を更新する。
- 応用1が共通基盤、応用6が計画、応用7が通知一覧、応用8がSeeder、応用9が日次処理。実装前提は各本文を参照し、Seeder完成を各自動テストの必須依存にはしない。
- 今回はIssue登録と文書更新のみ。実装・自動テスト・手動UAT・DB操作は行っていない。Issue登録時点の文書差分は未コミット・未pushで、Issue本文にも当時の状態を明記している。
- 基本Issueの本文・開閉状態・チェック状態は変更していない。

## Issue #31の追加同期（2026-12-10）

Issue #31だけを、現行設計・ユーザー採用済みの検索追加仕様・同日追認された入力境界・評価順の方式補足へ同期した。GitHubから再取得して本文と[控え](14-book-search.md)の一致、タイトル・open状態・ラベル・担当者の維持を確認した。AC-14-01〜04は2026-12-10に画面確認済み、Issueはopenを維持する。この同期記録の作成時点では、設計差分はローカルで未コミット・未pushだった。実装・初回400テスト・Pint・AC4件の画面UATを完了した。テスト内容レビュー後は4点を補強し、最終401テスト・10,798アサーション成功と隔離5変異の検出・正常復帰を確認して、[検証記録](../../uat-shots/issue-31/README.md)へ保存した。他Issueの本文・控え・状態は今回変更していない。上記2026-11-29の9件の一致・確認状態は当時の履歴として読む。

## Issue #32の追加同期（2026-12-10）

Issue #32のGitHub本文と[控え](15-optional-isbn-google-books.md)を現行設計・ユーザー採用済みのAQ-09-03・04・接続／移行方式の補足へ同期した。API任意化案を除きWebのみ任意・API必須を明記し、既に確定していた取得中保存・後着応答・複数送信の保留も外した。GitHubから再取得して本文の一致と、タイトル・open状態・ラベル・担当者・マイルストーンの維持を確認した。AC-15-01〜04とT-15-01〜08は担当設計書の原文と照合済み。実装・DB適用・テスト・画面ACの完了とは区別し、チェックは未確認のまま保持する。今回の設計差分はローカルで未コミット・未push、アプリ実装の着手承認は別途とする。他Issueは更新していない。

同日の実装後、最終429テスト・11,090アサーション、Pint、PC／モバイルのAC-15-01〜04と取得待ち／後着応答を確認した。[検証記録](../../uat-shots/issue-32/README.md)と本文控えへ結果・証拠・後片付けを追記し、上記の「未確認」は同期当初の状態として保持する。実Google Booksはキーなし429の疎通のみで、実取得成功・実キー有効性・開発DBへのMigration適用は未確認。コミット・push・PR作成・Issueクローズは未実施。

## Issue #34の追加同期（2026-12-12）

ユーザーの依頼によりIssue #34の本文と[控え](17-my-reading-report.md)を現行QA・設計へ同期した。GitHubから再取得し、本文の一致とタイトル・open状態・ラベル・担当者・マイルストーンの維持を確認した。AQ-08-01〜06の古い保留記述を解消し、AC-17-01〜03とT-17-01〜06を現行原文へ同期した。ACの未確認状態を維持する。

[data.md](../design/data.md#issue-34の集計方式補足2026-12-12)のSQL選抜方式を合計・件数と多倍長演算へ更新し、集計の分離・表示型・精度境界・再集計の検証対象を補足した。今回の依頼は文書更新であり、実装着手の承認ではない。アプリ・依存・DBを変更せず、自動テスト・手動UATは実施していない。設計差分はローカルで未コミット・未pushであり、GitHubのmain上には未反映。他Issueの本文・状態は変更していない。

同日のユーザー「実装お願いします」で補足済み方式・計画への実装着手を承認され、実装後に最終全492テスト・12,754アサーションとPC／モバイルのAC-17-01〜03を確認した。[検証記録](../../uat-shots/issue-34/README.md)を保存し、Issue本文と控えへ結果・AC確認状態を追記した。前段の文書同期時点の未実施記録と区別する。Issueはopenを維持し、コミット・push・PR作成は行っていない。

同日のユーザーによるテスト補強依頼を受け、レビューの3点を補強した。最終全495テスト・12,846アサーションと隔離5変異の検出・各復元後正常対照を確認し、本文・控え・検証記録へ追記した。アプリ追加変更がなく画面UATは再実施していない。初回492件の記録と区別する。

## Issue #33の追加同期（2026-12-12）

ユーザー依頼によりIssue #33の本文と[控え](16-sanctum-book-ownership.md)を現行QA・設計へ同期した。GitHubから再取得して本文の一致と、タイトル・open状態・ラベル・担当者・マイルストーンの維持を確認した。401／403本文・管理側個別発行／更新／失効・30日期限の「仕様保留中」を解消し、複合エラー順・認証構成・期限境界・保存競合・管理手順の開発側推奨案を確定仕様と分けた。AC-16-01・02と既存T-16-01〜08の本文・未確認状態を維持し、追加検証は方式採用後の案として分離した。設計差分はローカルで未コミット・未push。今回の文書更新は実装着手の承認ではなく、アプリ・依存・DB・テスト・UATは変更・実施していない。他Issueの更新・クローズは行わない。

2026-12-12、上記文書補足の後、ユーザーの「実装お願いします」により方式の採用と実装着手を承認された。親が採用状態を設計へ先に反映し、implementerへ実装・自動テストを委任した。その後、実装・変更PHP15ファイルのPint・最終477テスト／11,971アサーション・PC／モバイルのAC-16-01／02を確認した。[検証記録](../../uat-shots/issue-33/README.md)と本文へ結果・未確認事項・後片付けを追記した。開発DB適用・実運用トークン・カバレッジは未実施、コミット・push・PR作成・Issueクローズは行っていない。

## 基本12単位の作成・同期履歴

以下は基本12単位のIssue作成・本文同期の記録。受け入れ条件44項目は、同期当時の[acceptance.md](../design/acceptance.md)本文を対象に照合した。2026-11-23に更新したGitHub Issue #1〜#12の本文と各控えを同期した。Q-18・22〜26とDB物理条件は承認済み。同期当時はQ-19の表示方針・認証7文言・ログイン入力エラーの統一が確定し、未指定の個別文言は保留、認証の未指定の上限・重複等は暫定採用だった。現在の回答状況は次節と[questions.md](../design/questions.md)を参照する。

## 現在の設計との使い分け

2026-11-28のユーザー指示により、Q-19の基本機能の暫定文言・汎用文言案は正式採用・回答済み。AQの新規文言・未承認案は引き続き保留する。応用では[AF-01〜08](../design/features.md#応用機能)、[権限/API設計](../design/permissions-api.md)、[データ設計](../design/data.md)を優先し、基本Issueに残る次の契約をそのまま現行仕様へ適用しない。

- API書き込み認証不要・送信user_id必須／移譲可は基本段階の契約。現在はauth:sanctum・Bearer認証、PUT・DELETEの所有者PolicyとPOST・PUTの認証主体user_id強制を使う。
- ISBN・出版日必須、出版日のモデル文字列受け渡しは基本段階の契約。応用ではDB NULL許容・Web任意・API必須を区別し、Bookのdateキャストを使う。
- 固定Seeder・基本13画面・応用対象外の範囲は当時のIssueの対象。現在の応用設計と、[ACの基本記録と応用差分](../design/acceptance.md#基本段階の記録と応用の確認範囲)・[Tの適用段階](../design/test_case.md#基本段階から応用へ変更した確認契約)を参照する。

基本12単位の2026-11-29の案内整理では、GitHub本文の再取得・再同期、本文控えの改稿、Issueの状態変更、実装・再検証は行っていない。以下の同期日・一致確認・残件は各記録時点の履歴として保持し、同日の応用9件の追加・同期とは区別する。

| 実装単位 | GitHub Issue | 本文の控え |
|---|---|---|
| 1. 共通データ基盤 | [#1](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/1) | [本文](01-common-data.md) |
| 2. 既存画面への接続と認証 | [#2](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/2) | [本文](02-authentication.md) |
| 3. 指定の初期データを投入できる（Seeder） | [#3](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/3) | [本文](03-seeders.md) |
| 4. 公開の書籍一覧・詳細を閲覧できる | [#4](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/4) | [本文](04-public-books.md) |
| 5. ジャンルを管理できる | [#5](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/5) | [本文](05-genres.md) |
| 6. 自分の書籍を管理できる | [#6](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/6) | [本文](06-book-management.md) |
| 7. レビューを投稿・管理できる | [#7](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/7) | [本文](07-reviews.md) |
| 8. レビューへいいねできる | [#8](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/8) | [本文](08-review-likes.md) |
| 9. お気に入りを管理できる | [#9](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/9) | [本文](09-favorites.md) |
| 10. 評価ランキングを閲覧できる | [#10](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/10) | [本文](10-ranking.md) |
| 11. 公開書籍APIを利用できる | [#11](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/11) | [本文](11-public-books-api.md) |
| 12. 基本要件を通して確認する（仕上げ） | [#12](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/12) | [本文](12-integration.md) |

2026-11-26、Issue #7の現状・検証補足・実装準備の承認を本文の控えへ追加同期した。他Issueの再同期・再検証は行っていない。

2026-11-27、Issue #12の現状・既存検証・カバレッジ初回測定と再測定待ち・残件を更新し、GitHub本文と控えの一致を確認した。AC原文・チェック状態とIssueの開閉状態は維持した。他Issueの再同期・テスト・画面操作の再実行は行っていない。

## 着手順と確認時期

各Issueの着手順は提案として記載し、実装前提と手動ACの確認前提を分けている。単位1・3の画面を使うACは後続単位の接続後に確認し、基盤・Seeder実装時には内部のテスト観点を先行する。単位12で未接続箇所と未確認ACを回収する。

公開APIはWebの認証・本人制限と区別する。ランキングや公開APIの検証用データはFactory等で独立して用意でき、レビュー投稿画面や初期Seederの完成だけを前提にしない。

## 本文同期の確認結果（2026-11-23）

- GitHub Issue #1〜#12を再取得し、本文の控え12件と一致することを確認した。
- AC全44項目の現行原文、T番号範囲、既存実装・検証履歴・後続確認と、承認済み事項／保留事項の区別を確認した。
- Issueの開閉状態とACのチェック状態は変更していない。#1〜#3の実装済み・クローズ済みと、画面依存ACの確認待ちを区別する。チェック状態は新たな手動確認の実施を示さない。
- 文書更新のみのため、アプリケーションの手動確認・自動テストは再実行していない。過去の検証結果と今回の本文同期を区別する。
