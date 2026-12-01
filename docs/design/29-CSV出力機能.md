> この設計書は、この機能を実装した時点の記録です。このあとは更新していません。

# 29. CSV出力機能 実装設計書

対応Issue: [#29 CSV出力機能（スタッフ別勤怠一覧画面）の受け入れ条件](https://github.com/mai-omi/attendance-app/issues/29)
対象FN: FN045（★CSV出力機能）

## 概要

Issue #9で意図的に未実装のまま残した`POST /export`（スタッフ別勤怠一覧画面の「CSV出力」ボタン）を実装する。`docs/design/09-スタッフ別勤怠一覧画面（管理者）.md`に書いた通り、blade（`admin/staff-attendance-list.blade.php`）には`user_id`・`year_month`を隠しフィールドで送信するフォームが既に存在し、変更しない。
ダウンロードされるCSVの内容は「画面に表示されている当該月の勤怠情報と一致する」ことが受け入れ条件のため、`Admin\StaffController@attendanceList`が使っている月内全日展開・各日のフォーマット処理（`formatDayRow`系）をそのまま再利用し、同じ日付範囲・同じ文字列フォーマットでCSVの行を作る。新規のテーブル・コントローラーは増えず、同じ`Admin\StaffController`に`exportCsv`アクションを追加するだけ。

## 受け入れ条件

[Issue #29](https://github.com/mai-omi/attendance-app/issues/29)のチェックリストと同一。

- スタッフ別勤怠一覧画面で「CSV出力」ボタンを押すと、表示中のユーザー・年月の勤怠一覧情報がCSVでダウンロードできる。
- ダウンロードされるCSVの件数・内容が、画面に表示されている当該月の勤怠情報と一致する。
- 存在しないユーザーIDや不正な年月を送信した場合でも、500エラー等にならず適切に処理される。

## 変えないもの

- `resources/views/admin/staff-attendance-list.blade.php`（CSV出力フォーム: `POST /export`、隠しフィールド`user_id`・`year_month`）
- フォームのaction先・フィールド名はこのまま。年月の形式は`$date->format('Y-m')`（例: `2026-12`）。

## 増えるテーブル

このIssueで新規に追加するテーブルはない。Issue #9と同じ`users`・`attendance_records`・`attendance_breaks`を読み取るのみ。

```mermaid
erDiagram
    users ||--o{ attendance_records : "1人が複数日分を持つ"
    attendance_records ||--o{ attendance_breaks : "1勤怠に複数の休憩"

    users {
        bigint id PK
        varchar name
    }
    attendance_records {
        bigint id PK
        bigint user_id FK
        date date
        time clock_in
        time clock_out
    }
    attendance_breaks {
        bigint id PK
        bigint attendance_record_id FK
        time break_in
        time break_out
    }
```

## 増える画面

このIssueで新規にbladeを追加することはない。既存のスタッフ別勤怠一覧画面のCSV出力ボタンに、ルート・コントローラーを接続するだけ。

| 画面名称 | blade | パス | 状態 |
|---|---|---|---|
| （画面なし、ダウンロードのみ） | - | `POST /export` | 既存フォームに接続 |

## 入力チェックとメッセージ一覧

この機能には画面上のエラー表示がない（blade側に`@error`等が無い）。受け入れ条件も「存在しないユーザーID・不正な年月でも500にならず適切に処理される」とだけ指定しており、具体的なエラーメッセージ文言の指定は無い。そのため、`docs/design/09`の`?date=`と同じ方針（画面にエラーを出さず妥当な値にフォールバック／存在しないリソースは404）を踏襲する。

| ケース | サーバー側の挙動 |
|---|---|
| `user_id`に一致する`User`が存在しない | 404 |
| `year_month`が未指定、または`Y-m`として解釈できない文字列 | 当月にフォールバックする（`Admin\StaffController::resolveTargetMonth()`と同じロジックをこのアクションでも使う） |

FormRequestは新規に作らない（`docs/design/09`で`?date=`に対して行った判断と同じ：この操作には表示すべきバリデーションメッセージが無いため）。

## テスト観点

- 管理者で正しい`user_id`・`year_month`を送信すると、`Content-Type: text/csv`のレスポンスが返り、ファイル名に年月が含まれること。
- CSVの行数が、画面（`/admin/attendance/staff/{id}?date=...`）に表示される対象月の日数と一致すること（打刻の無い日も行として出力され、該当セルが空になること。Issue #9の画面側仕様と同じ）。
- 打刻がある日のCSVの出勤・退勤・休憩・合計の値が、画面表示の値と一致すること。
- 存在しない`user_id`を送信すると404になること。
- 不正な`year_month`（例: 空文字、`2026-13`、日付として解釈できない文字列）を送信しても500にならず、当月のCSVが返ること。
- 一般ユーザーの`web`ガードでこの`POST /export`にアクセスすると、管理者ログイン画面にリダイレクトされること（`auth:admin`の確認）。
- 未認証でアクセスすると管理者ログイン画面にリダイレクトされること。

## 実装方針（コントローラー設計の要点）

### ルート

`routes/web.php`に、既存の`admin`プレフィックスグループとは別に、bladeが実際に送信する`/export`（`admin/`プレフィックス無し）をトップレベルで追加する。認証は管理者のみ：

```php
Route::post('export', [AdminStaffController::class, 'exportCsv'])
    ->middleware(['prefer-admin-guard', 'auth:admin'])
    ->name('admin.staff.export');
```

### コントローラー（`Admin\StaffController`）

- `attendanceList()`が持っている「対象月を解決する」「月内全日を展開して1日ずつフォーマットする」処理を、両アクションから呼べる`private`メソッドに切り出す（`resolveTargetMonth()`は`year_month`入力にもそのまま使えるよう、読み取るキー名を引数化する。`buildFormattedRows(User $user, Carbon $date)`として`formatDayRow`のループ部分を切り出す）。
- `exportCsv(Request $request): StreamedResponse`
  1. `User::find($request->input('user_id'))`。見つからなければ`abort(404)`。
  2. `year_month`文字列を月初Carbonにパース（失敗時は当月にフォールバック、`resolveTargetMonth`と同じtry/catch）。
  3. 上記で切り出した共通メソッドで月内全日分の行データを作る。
  4. `response()->streamDownload()`で`fputcsv`を使い、ヘッダー行`['日付','出勤','退勤','休憩','合計']`＋各日の行を書き出す。日付は画面と同じ`$day->translatedFormat('n/j(D)')`、休憩・合計は画面と同じ`Carbon::parse(...)->format('G:i')`（空なら空文字）に揃える。
  5. 文字化け対策としてUTF-8 BOM（`"\xEF\xBB\xBF"`）を先頭に出力する（要件に明記は無いが、Excelでの日本語CSV表示を考慮した実装判断）。
  6. ファイル名は`"attendance_{$user->id}_{$date->format('Y-m')}.csv"`。

### 変更・新規ファイル一覧

**変更**
- `routes/web.php`（`POST /export`を追加）
- `app/Http/Controllers/Admin/StaffController.php`（`exportCsv`アクション追加、月次行データ生成ロジックの共通化）

新規ファイルは無い（FormRequestも作らない）。

### 残課題・決めていないこと

- ファイル名・BOM付与は要件に明記が無いための実装判断。採点基準に具体的な指定が見つかれば合わせて直す。
