## 概要と背景

本人の読書計画を作成・一覧・期日編集・読了・削除できるようにし、状態別の絞り込みを接続する。

- 応用の着手順: 6 / 9（実装単位18。基本1〜12は履歴として保持）
- 対象: AF-06、SC-15〜17
- 現状（2026-11-29のローカル確認）: 計画Bladeはあるが、reading_plans表・Model・Enum・Policy・Controller・経路は未実装。BladeはReadingPlanStatusのcases／Completed／label／badgeClassを参照する。
- 実装の前提: [#30](https://github.com/Tomoyuki-Kuge/bookshelf-app/issues/30)（応用1／実装単位13）
- 確認時期・データ準備: 通常作成・期日変更・削除等の具体的な入力と許可状態はAQ回答後に準備する。日次処理の完成を待たず固定計画で検証し、自動失効は応用9で確認する。
- 設計: [features.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/features.md)、[screens.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/screens.md)、[permissions-api.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/permissions-api.md)、[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)、[behavior.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/behavior.md)、[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)

2026-11-29のユーザー承認による9件のIssue登録。未回答AQの推奨案を採用したものではなく、実装・検証の完了も示さない。新規AC／Tはローカルのacceptance.md・test_case.mdへ追記した原文で、文書差分は本登録時点で未コミット・未push。本文に下記の確認項目を収録する。

## 受け入れ条件（AC）

[acceptance.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/acceptance.md)の実装単位18へ追加した原文。すべて未確認とし、未回答条件と後続依存は下記の確認事項・検証へ分ける。

- [ ] AC-18-01: 本人と他人の計画を用意してログインすると、一覧には本人の計画だけが表示され、状態フィルターを選ぶと対応する本人の計画に絞り込まれる。
- [ ] AC-18-02: 確定した入力条件を満たす書籍と期日で計画を登録し、編集画面で期日を変更すると、本人の計画として一覧へ反映され、編集では対象書籍を変更する入力欄が表示されない。
- [ ] AC-18-03: 本人の進行中の計画で「読了する」を実行すると、完了状態になり、完了日が表示される。
- [ ] AC-18-04: 本人が削除できる状態の計画で削除を実行すると一覧から消え、他人の計画の編集URLへ直接アクセスしても操作できない。

確認時期: 通常作成・期日変更・削除等の具体的な入力と許可状態はAQ回答後に準備する。日次処理の完成を待たず固定計画で検証し、自動失効は応用9で確認する。

## スコープの切り分け

### 今回の実装範囲

- reading_plansとUser／Bookの関連、ReadingPlan、状態3値のEnum、本人Policy、FormRequest、Controller・全7経路を追加する。物理詳細・外部キー削除はAQ回答後に確定する。
- 一覧は認証利用者の計画だけとし、statusのGET絞り込みを接続する。作成はbook_idとtarget_date、編集は期日だけで書籍は変更しない。
- 所有者は認証情報から決め、送信されたuser_id・status・completed_atを保存指定に使わない。各操作で本人を確認し、不存在は404とする。
- 通常の進行中からの読了でcompletedへ変更して完了日時を記録する。失効後の読了／再開・完了後の操作・二重読了と日時の詳細はAQ回答後に確定する。
- 入力エラーは日本語で欄下に表示して旧入力を保持する。書籍候補・日付制約・進行中重複・成功文言・戻り先は未回答AQを先に解決する。
- 日次の自動失効・通知生成は応用9へ分ける。期限境界・日時の基準は共通AQ-05と整合させる。

### 対象外・維持する既存動作

- 任意状態の直接入力、完了取消・失効後の再開等の未承認操作、計画完了に伴うレビュー自動作成を追加しない。
- 完成済みBladeとdocs/reference/の控えを変更しない。応用で変更を指定していない基本契約を維持する。

### 検証

対応する[test_case.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/test_case.md)のT原文を以下に収録する。API書き込み・内部制約・競合は手動ブラウザACと区別する。

| ID | 何を確かめるか | 区分 | 元になった設計書 |
|---|---|---|---|
| T-18-01 | 計画の物理定義・関連・日付／日時／Enumキャストを設計と照合する。未承認の列・削除連動はAQ-09-09・18回答後に確定する（※仕様保留中）。 | 正常系 | data.md・AQ-09-09・18 |
| T-18-02 | ゲストの保護、本人一覧、各ID操作の本人認可・不存在404と、送信user_id／status／completed_atを採用しないことを確認する。 | 異常系 | AF-06・permissions-api.md |
| T-18-03 | 書籍と期日の必須・存在・有効日付、日本語欄下エラーと型安全な旧入力を確認する。範囲・過去日・重複条件と文言は回答後に確定する（※仕様保留中）。 | 異常系 | AQ-09-06・07・12・24 |
| T-18-04 | 新規初期値・状態ラベル、一覧順・不正status・成功遷移／フィルター保持を回答後に確定する（※仕様保留中）。 | 正常系 | AQ-09-05・10・11 |
| T-18-05 | 通常のin_progress→completedと完了日時記録を確認する。時刻・表示日・二重操作・状態別の編集／再開／削除は回答後に確定する（※仕様保留中）。 | 境界値 | AF-06・AQ-06・AQ-05-07 |
| T-18-06 | 日付境界・進行中重複・読了／変更／削除／書籍削除とバッチの競合を回答後に検証する（※仕様保留中）。 | 境界値 | AQ-05・AQ-06・AQ-09-07〜09 |
| T-18-07 | 保存失敗・認可拒否時に関連を含む対象と無関係データを保持し、仮経路を本機能の認証・認可付き実経路へ置き換える。 | 異常系 | behavior.md・permissions-api.md |

- 各単位で自動テストと確認できる手動ACを実施し、未実施・後続依存・仕様保留を分けて報告する。応用9で全体の接続・既存＋応用全テスト・カバレッジ80%以上の目標を横断確認する。
- PHP 8.5／Laravel 10／MySQL 8.4の指定環境とtesting DBを使い、保護対象.envを子プロセスからも読まない。既存データ破棄コマンドを前提にしない。
- 本Issue登録ではアプリの実装・自動テスト・手動UAT・DB操作は実施していない。基本段階の過去結果を応用の確認済みへ転用しない。

## データ設計

reading_plansを追加する。状態3値と日付／日時キャストへ対応し、列・索引・削除連動の未承認部分はAQ-09-09・18回答後に確定する。

物理定義の正本は[data.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/data.md)。新しいER図は作らない。

## 未決事項・確認事項

AQ-06-01〜04、AQ-09-05〜12・18・24、AQ-05-01・02・07（※仕様保留中）：初期状態・ラベル、書籍候補、日付・重複、完了／失効後の操作、削除連動、一覧・遷移・文言、物理詳細と業務日時。状態3値・通常読了・本人制限は確定済み。

回答状態の正本は[questions.md](https://github.com/Tomoyuki-Kuge/bookshelf-app/blob/main/docs/design/questions.md)。着手前に関係する未回答部分を整理し、回答後に担当設計・AC／Tを更新する。未承認の案を実装・テスト期待値へ固定せず、確定済み範囲まで保留へ戻さない。
