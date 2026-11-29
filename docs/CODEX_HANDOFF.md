# Bookshelf 作業引き継ぎ（2026-11-30）

## 完了事項

- 応用9件を推奨着手順で[Issue #30〜#38](issues/README.md)として作成し、登録時に全件のタイトル・本文・open状態と本文控えの一致を確認した。実装単位13〜21へAC29項目・T60項目を追加し、基本12単位の記録・AC44項目は保持した。応用ACは全件未確認。
- 文書14ファイルを`868ad36`でコミットしてmainへpush済み。今回確認したリモートmain・ローカルmain・origin/mainは同一SHA。`docs/advanced-issue-plan`はローカル削除済みで、同名リモートブランチもない。PRは作成していない。
- 利用者が用意した応用Blade12ファイルと以前の引き継ぎ記録を、内容を変更せず`4b0d4eb`へ保存した。引き継ぎ作成時点（push前）は`chore/save-pending-changes`でmainより1コミット先行し、同ブランチは未push・リモート未作成だった。
- 今回の確認は文書リンク・番号対応・AC／T原文一致・差分と空白の静的確認。アプリの自動テスト・Pint・画面UATは実行していない。過去の[QA文言反映検証](../uat-shots/qa-error-messages/README.md)の368テスト成功と[Issue #12検証](../uat-shots/issue-12/README.md)の97.9%は、現在の応用Bladeを検証した結果ではない。

## 変更ファイル

- [応用Issue計画](design/advanced-issue-plan.md)、[設計書の案内](design/README.md)、[acceptance.md](design/acceptance.md)・[test_case.md](design/test_case.md)：推奨順と応用単位13〜21の確認項目。
- [Issue一覧・本文控え](issues/README.md)：`docs/issues/13-*.md`〜`21-*.md`に確定範囲・未回答AQ・依存関係・確認時期を記録。
- `resources/views/`のbooks・favorites・layouts/navigation、およびnotifications・reading-plans・reports：提供済み応用Bladeの保存。バックエンドの新規実装は含まない。本ファイルは今回の引き継ぎ更新。

## 未解決問題

- 応用の実装・検証は未着手。追加Bladeが参照する応用ルート・通知表・計画Model／Enum、Bookの日付キャスト等は未接続で、現在の画面動作は未検証。保存コミットを機能完成と扱わない。
- 基本機能のQ-19文言はユーザー正式採用・回答済み。応用の未回答AQは[questions.md](design/questions.md)の保留を維持し、Issue登録で推奨案を採用したとは扱わない。API認証の詳細、計画操作、日時・再通知・部分失敗等は各Issueの確認事項を参照する。
- 基本ACは43件チェック済み・AC-12-04未達を維持。ランキング重なりと長いジャンル名の表示制約はユーザー指定の現状維持で、完成済みBladeの変更禁止も継続する。詳細は[受け入れ報告](acceptance-report.md)。
- `4b0d4eb`と本引き継ぎのmain反映は未実施。push前の未コミット変更はこの引き継ぎのみで、未追跡の`.playwright-mcp/`は一時生成物としてコミット対象外。`docs/memo.md`のローカル除外は維持する。
- 今回はDB・コンテナを操作しておらず、開発DBの初期データ残存・現在の稼働状態は再確認していない。[README手順確認報告](../uat-shots/readme-clone-check/README.md)にある連続構築・追加設定等の未確認範囲は継続し、別cloneの結果を元環境へ転用しない。
- 日次ログの実連続稼働、過去の依存アドバイザリー・フック問題の再監査は未確認。ランキングの計算量・間接依存参照の制約は[behavior.md](design/behavior.md#評価ランキングの取得比較issue-10)を参照する。古い別用途ブランチとchore/handoverの整理は未実施で、今回の作業へ転用・削除していない。

## 次に行う作業

- 2026-11-30のユーザーのpush依頼により、`4b0d4eb`と本引き継ぎを保存用ブランチの公開対象とする。main反映は後続の依頼に従い、Issueクローズ・マージ・ブランチ削除は行わない。
- 採用済み計画の最初の対象は[Issue #30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（共通基盤・応用導線）。実装着手は未依頼のため、再開時に関連設計・AQ・保存済みBladeの反映状況を確認して計画を整える。今回の保存用ブランチをIssue実装へそのまま再利用しない。
- 実装・検証時も完成済みBladeと参照資料を維持し、保護対象.envを子プロセスにも読ませない構成、PHP8.5コンテナ・専用testing DBを使う。既存DBを初期化せず、ReviewSeeder再実行による追加投入に注意する。
