# Bookshelf 作業引き継ぎ（2026-11-28）

## 完了事項

- 全体受け入れ・導入案内の[PR #29](https://github.com/Tomoyuki-Kuge/bookshelf-app/pull/29)をマージ済み（Issue紐付けなし）。対象コミットは`fc0a7f8`・`68f7ffe`、マージは`5950e9c`。現在はmainで、ローカルHEADとorigin/main追跡参照の差は0／0。
- 機能一覧F-01〜28・CRUD全28行／8対象列（「—」含む）・対象外5行を静的照合。CRUDの記載漏れ5セルと現行実装の参照2セルを実装に合わせて設計へ反映。機能一覧・対象外は維持し、PHP・DB定義・完成済みBladeは変更していない。
- S3必須項目・指定8見出しでREADMEを改稿し、phpMyAdminを共有compose.yamlへ移した。別cloneのDB分離、Viteポート競合、Chromeのパスワード警告への対処も補足した。
- GitHubから別cloneしてREADMEの構築を実行。Dockerビルドは通信制限のためユーザーが同じコマンドを実行して成功。以降はSail起動・Composer・要件確認（PHP8.5.13）・キー生成・migrate --seed・npm ci（脆弱性0件）・npm run buildが終了0。別cloneのComposeプロジェクト名追加は今回のみ許可を受けて実施した。
- READMEの画面操作は登録・編集・お気に入り・いいね・別利用者・ジャンル管理・書籍削除まで確認し、報告と画像29枚を共有済み。Chromeのネイティブ警告を閉じてカード遷移できることも確認。今回の静的確認は見出し順・シェル8ブロック・ローカルリンク・Compose構文・git diff --checkが成功。
- 検証用clone・3コンテナ・専用DBボリューム・ネットワークは撤去済み。元の3コンテナは撤去確認時に停止状態、元DBボリュームと共有イメージは維持した。
- 自動テストは今回再実行なし。既存の[QA文言反映報告](../uat-shots/qa-error-messages/README.md)は368テスト・9,782アサーション成功、変更PHP7ファイルのPint成功。97.9%は先行する[Issue #12検証](../uat-shots/issue-12/README.md)の362テスト時の値で、今回の測定値ではない。

## 変更ファイル

- [README.md](../README.md)・[compose.yaml](../compose.yaml)：初回構築、初期利用者、操作案内、公開API、テスト・整形、ER図、phpMyAdmin共有設定。
- [data.mdのCRUD表](design/data.md#crud表)：F-10・14・17・18のbooks参照、F-24・25・27のreviews参照と目的の注記。
- [acceptance-report.md](acceptance-report.md)：3本の照合結果・7セルの合わせ先・既存検証実績。README改稿前の時点記録であり、後続の起動状態やGit状態を示さない。
- [README手順確認報告・画面証拠](../uat-shots/readme-clone-check/README.md)：別cloneの構築、手順別判定、追加操作、パスワード警告、環境撤去、READMEへの反映範囲。本引き継ぎだけは未コミットのローカル更新。

## 未解決問題

- 全体受け入れ完了とは判定していない。既存ACは43件チェック済み・AC-12-04未達。幅390pxのランキング重なりと長いジャンル名の操作列はみ出しは、ユーザー指定の現状維持。完成済みBladeの変更禁止も維持する。
- README手順5はタブを開き直して再開したため、全手順の追加操作なしの連続実行は未確認。後のネイティブChromeでは警告モーダルを観測・解消したが、先行Playwright停止時の原因確定にはしない。DB内部の連鎖削除・サーバー認可拒否・全AC再実行、README追記後の全構築再実行、VITE_PORT変更起動は未確認。
- Q-19の残る未指定文言は暫定採用・正式確認待ち。[questions.md](design/questions.md#q-19画面のエラー文言表示先)の正式確定範囲は維持。不正日付の通常画面操作は未確認で、既存の自動確認と区別する。
- 元の開発DBは初期データを残した状態で維持。過去の実測件数・一時Compose追加設定は[受け入れ報告](acceptance-report.md)を参照し、再利用前に現在の状態・設定の存在を確認する。clone環境の検証結果を元環境へ転用しない。
- 日次ログ・14日保持は過去の隔離・模擬検証まで。実環境の設定上書き・連続稼働、過去のフック問題・依存アドバイザリー5件の再監査・侵入試験は未確認。今回のnpm監査0件と過去の別依存の記録を混同しない。
- ランキングの候補数Bに対するO(B)メモリ・O(B log B)ソート、brick/mathの間接依存参照は維持。[behavior.mdの補足](design/behavior.md#評価ランキングの取得比較issue-10)を参照する。
- 未コミットは本引き継ぎ、未追跡は既存の`.playwright-mcp/`。マージ時に未コミット変更があったためchore/handoverの削除は保留し、ローカル・origin追跡参照が残っている。引き継ぎ文書はmain切替前後のハッシュ一致で保全を確認済み。
- `docs/memo.md`のローカル除外、Issue #21のclosed（not_planned）、既存の別用途ブランチは維持。Issue #21のクローズを可読性改善完了とは扱わない。

## 次に行う作業

- 次の作業対象は未指定。再開時はmain・Git状態と上記報告を確認し、追加の検証・仕様回答はユーザーの指定範囲で進める。マージ済みchore/handoverは新しい作業に再利用しない。
- 本引き継ぎの扱いを確定後、AGENTS.mdの削除前条件を満たすことを確認してchore/handoverの整理を行う。この引き継ぎ更新ではコミット・push・ブランチ削除を行わない。
- 元の.envを子プロセスにも読ませない検証構成、PHP8.5コンテナ・専用testing DBの使用を維持する。元の開発DBを無断で初期化せず、ReviewSeeder再実行による追加投入に注意する。
