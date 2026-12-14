# Issue #35 検証記録（2026-12-13）

単位18・AF-06・SC-15〜17・AC-18-01〜04・T-18-01〜07を対象とする。文書補足後のユーザー「実装お願いします」により計画・方式を採用し、親が設計を更新してimplementerへ実装・自動テストを委任した。[承認記録](../../docs/design/questions.md#issue-35の追加決定と方式補足2026-12-13)参照。

## 実装とレビュー

8列のreading_plans、User／Book関連、状態Enum、本人Policy、作成・更新／一覧GETのFormRequest、Controller、認証・認可付き7経路を追加した。一覧は本人・状態をDBで絞り、期日昇順→ID昇順で全件取得する。不正statusは400、未指定・空文字は全状態。所有者は認証主体へ固定し、送信user_id・status・completed_at、更新時book_idを採用しない。

SaveReadingPlanで利用者→書籍→計画を排他ロックし、現在状態・本人・期日・進行中重複を再確認する。期限切れの読了・期日変更による再開を許可し、完了後の変更・再読了はReadingPlanPolicy@updateで403。UTC保存を維持し、画面用の完了日時だけ日本時間へ変換する。

DeleteBookReadingPlans／DeleteReadingPlanNotificationsをWeb・API書籍削除と明示計画削除で共用し、関連通知と本体削除を同一トランザクションへ含める。書籍削除は他人分を含む計画CASCADEを維持する。APIの既存主体・トークンロック、失効・期限再確認は維持した。後続通知画面は仮503のまま。

親が保存順序・認可・GET検証の分離・削除範囲と取消し・既存API認証維持・日本語DocBlockをレビューした。読了Policyのupdate統一、一覧GETの専用FormRequest化、入力・日付境界と保存失敗のテスト補強を反映した。基本FKテストは基本5子テーブルに対象を限定し、元の9本の期待値を維持した。新しい2本は計画テストで確認する。

## 自動検証

PHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13。変更PHP21ファイルのPint後、最終全件は **517 tests / 13,128 assertions、1:41.823、終了0**。今回の計画対象は22件（機能10件・独立プロセスの競合12ケース）。既存495件を含む。変更PHP21ファイルの共有ツリー・テスト隔離・UAT隔離のSHA-256一致を確認した。

最終コマンドは `sh /tmp/bookshelf-issue35-test.sh vendor/bin/phpunit`。既存laravel.test内 `/tmp/bookshelf-issue35-app` の保護対象.envを含まない独立vendorコピーと、専用MySQL `bookshelf-issue35-mysql` のtesting DBを使った。子プロセスへAPP_ENV=testing・専用APP_CONFIG_CACHE・専用接続・空DB_URL／DATABASE_URLを継承した。既存開発DB・共有testing DBは初期化していない。

| 観点 | テストと結果 |
|---|---|
| T-18-01 | ReadingPlanTest::test_schema_casts_relations_and_indexes：8列・型・NULL・索引・CASCADE・関連・状態／日付／日時castを照合 |
| T-18-02 | test_guests_foreign_and_missing_ids_are_rejected_without_changes：7経路のゲスト、他人403、不在・不正ID404、保存値不変 |
| T-18-03 | test_create_candidates_empty_guidance_and_external_fields_are_ignored、test_official_validation_and_safe_old_input_and_duplicate_status：全書籍候補・0件案内・本人固定・外部入力不採用・正式文言・型安全な旧入力・進行中重複 |
| T-18-04 | test_all_own_rows_are_ordered_filtered_and_labels_are_displayed：本人31件と他人31件の混在、全件ID列・状態絞り込み・期日／ID順・不正status400・GET本文不採用。各成功操作で正式文言・フィルター解除を確認 |
| T-18-05 | test_completion_utc_tokyo_and_completed_operations_preserve_first_time：進行中／期限切れの読了、UTC保存・日本日付表示、完了編集／再読了403と日時不変 |
| T-18-06・07 | test_delete_all_states_targets_only_related_recipient_notifications、test_plan_and_web_api_book_delete_roll_back_after_notification_deletion、test_web_and_api_book_delete_cascade_all_users_and_keep_unrelated_data：全状態削除、通知の数値／数字文字列plan_id・受信者型ID限定、Web／API書籍削除、途中障害時取消し・対象外保持 |
| 日付・保存障害 | test_japan_date_boundary_safe_update_and_save_failure_preserves_all_values：日本時間23:59:59→00:00、更新時不正配列・安全な描画、作成／更新障害で全業務保存値不変 |
| 実競合12ケース | ReadingPlanConcurrencyTest::test_current_state_after_real_lock_wait：作成同士、作成と再開、二重読了、読了と更新、更新同士、削除と更新、書籍削除と更新／作成／削除、所有者再確認、検証後の実ロック待機中の日付跨ぎ、更新と削除。独立接続と実ロック待機で先後を確認 |

途中、隔離コピーのlang不足・新規FKを含めた基本テストの範囲・重なって起動した対象／全件テストのfixture干渉を修正した。以後は直列実行し、残ったfixture1組を専用接続とID・メール等の一致で限定削除して0件を確認後、上記最終全件が成功した。途中の失敗・対象実行の件数を最終件数へ加算していない。

## 画面UAT

playwright-uatスキルに従いPlaywright MCPで `http://127.0.0.1:18035` を操作した。PC1440×1000、モバイル390×844。通常ログインフォームから専用の本人PC／本人モバイルの2人へ切り替え、他人1人の計画を混在させた。IDを固定の既存利用者へ流用していない。専用DBに書籍16冊・計画16件・通知16件を準備し、画面から2件の計画を新規作成した。日付基準は日本時間2026-12-13。

| AC | 判定 | 画面で観測した根拠・証拠 |
|---|---|---|
| AC-18-01 | PCは満たす／モバイルは表示の一部未確認 | 本人6件だけ、期日昇順・同一期日B→C→GのID順、3状態表示と状態絞り込み。[PC一覧](03_list_pc.png)・[PC絞り込み](04_filter_pc.png)・[モバイル一覧](20_list_mobile.png)・[モバイル絞り込み](21_filter_mobile.png)。モバイル右側の状態列は下記制約で切れる |
| AC-18-02 | 満たす | 全書籍のタイトル昇順候補、当日期日で作成、編集は期日入力のみ、過去日・進行中重複の正式欄下エラーと旧入力、更新結果。[作成PC](06_created_pc.png)・[編集PC](07_edit_pc.png)・[過去日PC](08_past_pc.png)・[重複PC](09_duplicate_pc.png)・[候補0件PC](02_no_books_pc.png)・[作成モバイル](23_created_mobile.png)・[編集モバイル](24_edit_mobile.png)・[過去日モバイル](25_past_mobile.png)・[重複モバイル](26_duplicate_mobile.png)。候補0件は固定データ投入前にPCで確認 |
| AC-18-03 | PCは満たす／モバイルは表示の一部未確認 | 期限切れ計画の期日変更で進行中へ再開、期限切れ・進行中の両方から読了、完了日2026-12-13と成功文言、成功後フィルター解除。[再開PC](10_resumed_pc.png)・[期限切れ読了PC](11_completed_pc.png)・[進行中読了PC](17_active_completed_reset_pc.png)・[再開モバイル](27_resumed_mobile.png)・[期限切れ読了モバイル](28_completed_mobile.png)・[進行中読了モバイル](34_active_completed_reset_mobile.png)。完了済み編集403：[PC](12_completed_forbidden_pc.png)・[モバイル](29_completed_forbidden_mobile.png)。再読了403は自動テスト。モバイル完了日・状態列は下記制約で切れる |
| AC-18-04 | 一部確認／通知一覧は#36待ち | 本人計画の削除と成功文言：[PC](16_deleted_pc.png)・[モバイル](33_deleted_mobile.png)。他人編集403：[PC](13_other_forbidden_pc.png)・[モバイル](30_other_forbidden_mobile.png)。不在404：[PC](14_missing_pc.png)・[モバイル](31_missing_mobile.png)。PCは書籍詳細リンクから本人書籍を通常削除し、計画一覧から対象が消えることも確認：[PC](18_book_cascade_pc.png)。関連通知の一覧確認は#36接続後のためAC全体を合格扱いにしない |

ゲストはログインへ遷移：[PC](01_guest_login_pc.png)・[モバイル](19_guest_mobile.png)。不正statusは標準400：[PC未知値](15_bad_status_pc.png)・[モバイル配列](32_bad_status_mobile.png)。必須エラー：[PC](05_required_pc.png)・[モバイル](22_required_mobile.png)。モバイル状態選択直後の件数チェックは画面遷移前を読んで一度失敗したため、スナップショットで遷移後の期限切れ2件を再確認してから後続確認を行った。アプリの変更はしていない。

### モバイル表示の制約

提供済みBladeの表が横幅390pxに収まらず、右側の完了日・状態・操作列がoverflow-hiddenの祖先で切れる。計測時の表幅は713px、document幅は390px。Playwrightの要素操作では自動スクロールにより対象へ到達しているが、通常の初期表示・指操作ですべての列を閲覧できることは確認できない。画面全体の合格へ読み替えない。完成済みBladeの変更禁止に従い、レイアウト修正は行っていない。PC表示とバックエンドの検証結果とは区別する。

## 保存結果と後片付け

画面操作後に専用DBを読み取り、PCの完了計画764・モバイル772の明示削除、PC書籍4886経由の本人765／他人766の計画削除と対応通知4件の削除を確認した。再開762／770の状態in_progress・期日2026-12-19、期限切れ読了763／771のUTC完了日時2026-12-12 17時台と日本日付2026-12-13の対応も確認した。

利用者5894〜5896と記録した書籍ID・メール一致を確認し、今回の固定データだけを限定削除した。業務9表＋personal_access_tokensの10表は全0件。採番は巻き戻していない。専用UAT・専用MySQLコンテナと今回の匿名DBボリューム、既存laravel.test内の隔離コピーを削除した。既存laravel.test／mysql／phpmyadminの3サービスは稼働を維持した。

保護対象のBlade・参照資料・既存CODEX_HANDOFFの73ファイルは開始時ハッシュと一致。`.env`は直接・子プロセスを含め読み書きしていない。開発DBへのMigration適用は未実施。#36通知一覧・#38日次結合／横断カバレッジ、大規模性能測定は未実施。コミット・push・PR作成・Issueクローズは行っていない。

ログは `/tmp/bookshelf-issue35-final-full.log`、最終PHP hashは `/tmp/bookshelf-issue35-hashes.json`、保護対象hashは `/tmp/bookshelf-issue35-protected-hashes.json`。専用環境は後片付け済みで、helper単体では再実行できない。

## 静的レビュー後のテスト独立性の修正（2026-12-13）

ユーザー「修正おねがします」の承認により、親が[test_case.mdの修正方針](../../docs/design/test_case.md#issue-35の静的レビュー後のテスト修正2026-12-13ユーザー承認)を先に追記し、implementerへReadingPlanTestだけの修正・自動検証を委任した。初回実装時の517件と、今回の最終結果を区別する。

修正前のReadingPlanTestを、利用者・書籍・計画・通知等の既存データが入った専用testing DBで実行した。10 tests／127 assertions、終了1で4件のアサーション失敗を再現した。候補0件前提、通知全件の期待値、固定不存在plan ID 999999999とbook ID 999999の衝突が原因であり、起動・DB例外ではない。

- 候補0件は新規独立DBで通常Migrationを適用して確認し、元の接続・設定を復元後、今回の一意なDBだけを削除するテストへ分離した。既存testingの書籍を削除して0件へ合わせない。
- 通常の候補は既存候補IDを含む集合と追加A／Zの相対順を比較する。作成結果は本人・対象書籍でsole取得し、全計画のfirst()を使わない。
- Web／API書籍削除は、操作直前の全通知から対象通知IDだけを除いた期待値と全保存値を比較する。次ケースのための通知全件deleteを撤去した。
- 不存在の書籍・計画IDは現在の最大IDから準備し、存在しないことを確認して固定IDの衝突をなくした。

Pint後の非空DB確認は **11 tests／186 assertions、終了0**。親も実行前と実行後の既存10表の全保存値JSONが一致することを確認した。自身のfixtureだけを限定削除して10表0件を確認後、通常の全テストを直列で実行し、最終 **518 tests／13,143 assertions、1:39.968、終了0**。独立した0件確認を分離したため、初回より1テスト増えている。

親が修正差分・接続復元・対象限定削除と検証結果をレビューした。アプリ・DB定義・ルート・Blade・参照資料・既存CODEX_HANDOFFの159ファイルは修正開始時SHA-256と一致する。テスト共有／隔離のhash一致、Pint、git diff --checkを確認した。アプリ追加変更がないため画面UATは再実施せず、上記の初回結果・モバイル表示制約・#36通知一覧と#38日次結合の残件を維持する。

実行はPHP 8.5.12／Laravel 10.50.4／MySQL 8.4.13、専用bookshelf-issue35-reviewfix-mysqlのtesting DBと既存laravel.test内の.envを含まない独立vendorコピーを使用した。Reflectionでテスト・app・vendorの参照先が隔離配下であることとAPP_ENV=testing・専用接続・.env不存在を確認した。

最終コマンドは `sh /tmp/bookshelf-issue35-reviewfix-test.sh vendor/bin/phpunit`。ログは `/tmp/bookshelf-issue35-reviewfix-{before,nonempty-final,full}.log`、比較記録は同prefixのbefore.json／after-final.json、終了時0件はfinal-empty.json、構成はruntime.log、後片付けはcleanup-state.json。専用MySQL・今回の匿名ボリューム・隔離コピーを削除し、既存3サービスの稼働を維持した。既存開発DB・共有testing DBは初期化していない。コミット・pushは未実施。

## テスト内容レビュー後の補強（2026-12-13）

ユーザー「補強お願いします」により、親が[test_case.mdの補強方針](../../docs/design/test_case.md#issue-35のテスト内容レビュー後の補強2026-12-13ユーザー承認)を実装前に追記し、implementerへReadingPlanTestの追加2テストと自動検証を委任した。初回517件・テスト独立性修正後518件とは区別する。業務仕様・アプリの追加変更はない。

| 補強対象 | テスト・確認内容 |
|---|---|
| 認証・対象解決・認可と入力検証の順序 | test_http_refusal_precedence_and_each_request_preserves_nonempty_business_data：ゲストは対象・入力不正にかかわらずログインへ。他人／本人完了済みは有効・不正PUTとも403。不在と正常削除後の同URLのGET編集・PUT・読了・DELETEは404で再作成なし。本人未完了の不正PUTは正式項目エラー |
| HTTP入力から保存値への連携 | test_http_create_update_and_expired_resume_persist_exact_contract_values：HTTP作成・進行中の期日変更・期限切れ再開の各直後にDBを再取得し、期日2027-01-03／2027-02-04／2027-03-05、in_progress、completed_at=NULL、本人user_id、変更不可book_idを固定期待値で比較。偽造外部入力を不採用とし、正式成功文言とフィルター解除も確認 |
| 拒否ごとの副作用 | 前者の各要求直前・直後で、業務9表＋personal_access_tokensの全行・全列をID順に比較。対象と無関係の書籍・ジャンル・レビュー・お気に入り・いいね・計画・既読／未読通知・トークンを準備し、10表すべて非空を要求ごとに確認。正常削除後はその時点の保存値を基準に再取得 |

Pint後の非空DBでReadingPlanTest全件は **13 tests／728 assertions、終了0**。前提としてcommitした既存10表の全保存値は、対象実行後・変異検証後とも開始時JSONと一致し、親も比較した。自身fixtureの限定削除後、専用10表0件を確認して最終全テストを直列実行し、**520 tests／13,685 assertions、1:40.239、終了0**。追加2テストを含み、途中の対象テスト件数を最終件数へ加算していない。

隔離コピーだけに以下を1種類ずつ注入した。すべて起動エラーではなく追加したアサーションの失敗（終了1）で検出し、各復元後に同じテストの正常対照（終了0）を確認した。親が変異コード・差分・失敗内容と復元記録を確認した。

| 隔離した誤実装 | 検出した期待値との差 |
|---|---|
| PUTだけcan:updateを外して入力検証を保存時Policyより先へ進める | 他人＋不正PUTで期待403に対して302。GETの認可を外した失敗ではなく複合条件の順序で検出 |
| ControllerからActionへ渡すtarget_dateを2099-12-30へ固定する | HTTP作成後のDB期日が固定期待2027-01-03と不一致 |
| FormRequest検証前に未読通知のread_atを変更する | 本人の不正PUT直前直後の全保存値比較でnotificationsの具体差分を検出 |

変異と復元正常対照の対象は、拒否テスト1件／528 assertions、保存テスト1件／14 assertions。共有アプリへは変異を加えていない。アプリ・DB定義・ルート・Blade・参照資料・既存CODEX_HANDOFFの159ファイルは補強開始時SHA-256と一致し、共有／隔離のapp・database・routes・対象テスト87ファイルも一致した。変更PHPのPintとgit diff --checkを確認した。アプリ追加変更がないため画面UATは再実施せず、上記の初回結果・モバイル表示制約・#36通知一覧・#38日次結合の残件を維持する。

最終コマンドは `sh /tmp/bookshelf-issue35-strength-test.sh vendor/bin/phpunit`。PHP 8.5／Laravel 10／MySQL 8.4の専用testing DBと既存laravel.test内の.envを含まない独立vendorコピーを使用した。ログ・比較記録は `/tmp/bookshelf-issue35-strength-` に続くfull.log／nonempty-final.log／before.json／after-final.json／after-mutations.json／final-empty.json／hashes.json／runtime.log／mutations.py／mutations.jsonと各変異のdiff・failure.log・restored.log。専用10表0件を確認後、専用MySQL・今回の匿名ボリューム・隔離コピーを削除し、既存3サービスを維持した（cleanup-state.json）。開発DB・共有testing DBは初期化していない。コミット・pushは未実施。
