> この設計書は、この機能を実装した時点の記録です。このあとは更新していません。

# 32. 公開API（書き込み系・Sanctum認証・認可） 実装設計書

対応Issue: [#32 公開API（書き込み系・Sanctum認証・認可）の受け入れ条件](https://github.com/mai-omi/attendance-app/issues/32)
対象: API仕様書（応用） AP03〜AP06

## 概要

Issue #31で実装した読み取り系に、書き込み系3エンドポイント（登録・更新・削除）とSanctum認証・認可を追加する。

- `POST /api/v1/attendance-records`（AP03）: 勤怠登録。認証ユーザー自身の勤怠として作成する。
- `PUT /api/v1/attendance-records/{id}`（AP04）: 勤怠更新。
- `DELETE /api/v1/attendance-records/{id}`（AP05）: 勤怠削除。
- Sanctumトークン認証（AP06）: 上記3エンドポイントを`auth:sanctum`で保護する。`laravel/sanctum`導入・`personal_access_tokens`マイグレーション・`User`への`HasApiTokens`付与はすでに完了しており、残りはルート保護と認可のみ。

認可は`AttendanceRecordPolicy`を新規作成し、更新・削除は「本人または管理者」のみ許可する（`before()`で管理者を無条件許可）。

登録・更新の成功レスポンスは、Issue #31で分けた`AttendanceRecordResource`（一覧用、`breaks`/`applications`を含まない）をそのまま使う。このAPIは休憩時刻や修正申請をリクエストボディで受け取らない（`date`/`clock_in`/`clock_out`/`comment`のみ）ため、作成・更新直後の勤怠に休憩一覧を含める必要がなく、詳細用の`AttendanceRecordDetailResource`を使う理由がない。

**実装前にAPI仕様書と実際のコードを突き合わせた結果、2点を意図的に解消する:**
- API仕様書の実装メモは`Rule::unique(...)->ignore($this->route('attendance'))`と書いているが、実際のルートパラメータ名は`attendanceRecord`（`{attendanceRecord}`、Issue #31で実装済みのルート定義のまま）。`ignore()`には実際のパラメータ名`attendanceRecord`を使う。
- **`attendance_breaks`・`applications`の`attendance_record_id`外部キーには、現状`ON DELETE CASCADE`が設定されていない**（`constrained()`のみで、MySQLのデフォルトは削除を拒否するRESTRICT）。受け入れ条件は「削除すると休憩・修正申請も連動して削除される（ON DELETE CASCADE）」と明記しているため、既存のマイグレーション（`attendance_breaks`・`applications`テーブル作成）を直接編集してこの2つの外部キーに`cascadeOnDelete()`を追加し、既存の開発DBを作り直す（過去にも同様の理由で既存マイグレーションを直接編集した前例があり、同じ方針を踏襲する）。bladeや既存の挙動には影響しない（Web側はこれまで通り削除を行っていないため）。

## 受け入れ条件

[Issue #32](https://github.com/mai-omi/attendance-app/issues/32)のチェックリストと同一。

- 未認証で`POST`/`PUT`/`DELETE`を実行すると、HTTP 401と`{"message": "Unauthenticated."}`が返る。
- 認証済みユーザーが`POST /api/v1/attendance-records`を正常なデータで実行すると、HTTP 201で勤怠が作成される。
- 必須項目欠落などの不正なデータで`POST`すると、HTTP 422と日本語のバリデーションエラーメッセージが`errors`に含まれる。
- 自分の勤怠に対する`PUT`/`DELETE`は成功する（200／204）。
- 他ユーザーの勤怠に対して`PUT`/`DELETE`を試みると、HTTP 403と`{"error": "この操作を実行する権限がありません。"}`が返る。
- 存在しないIDに対する`PUT`/`DELETE`は404になる。
- 管理者は本人以外の勤怠も`PUT`/`DELETE`できる。
- `DELETE`で削除すると、関連する`attendance_breaks`・`applications`も連動して削除される（ON DELETE CASCADE）。

## 変えないもの

- Issue #31で実装した読み取り系（`index`/`show`、`AttendanceRecordResource`/`AttendanceRecordDetailResource`、`api/*`の404フォーマット）は変更しない。
- Web側の`AttendanceController`・既存の画面・ルート・修正申請（`Application`）のワークフローには一切手を入れない。公開APIからの更新・削除は`Application`を経由せず`AttendanceRecord`を直接操作する、独立した経路として扱う（Web側の「修正は申請経由」という既存ルールとは別物）。
- `User`・`AttendanceRecord`モデルの既存のリレーション・属性は変更しない。

## 増えるテーブル

新規テーブルは追加しない。既存の`attendance_breaks`・`applications`の外部キー制約だけを変更する（カラム自体の追加・削除はない）。

```mermaid
erDiagram
    users ||--o{ attendance_records : "1人が複数日分を持つ"
    users ||--o{ personal_access_tokens : "APIトークンを複数持てる"
    attendance_records ||--o{ attendance_breaks : "ON DELETE CASCADE"
    attendance_records ||--o{ applications : "ON DELETE CASCADE"

    users {
        bigint id PK
        varchar name
        tinyint role
    }
    personal_access_tokens {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        varchar token UK
    }
    attendance_records {
        bigint id PK
        bigint user_id FK
        date date "user_id+dateでUNIQUE"
        time clock_in
        time clock_out
        varchar comment
    }
    attendance_breaks {
        bigint id PK
        bigint attendance_record_id FK "ON DELETE CASCADEに変更"
        time break_in
        time break_out
    }
    applications {
        bigint id PK
        bigint attendance_record_id FK "ON DELETE CASCADEに変更"
        bigint user_id FK
        tinyint status
    }
```

## 増える画面

このIssueで増える画面・bladeはない（JSON APIのみ）。

## 入力チェックとメッセージ一覧

`Api\V1\StoreAttendanceRecordRequest`（`POST`）:

| パラメータ | ルール | メッセージ |
|---|---|---|
| `date` | `required`, `date_format:Y-m-d`, `unique:attendance_records,date,user_id`（複合） | 勤怠日は必須です。／勤怠日はYYYY-MM-DD形式で指定してください。／この日付の勤怠は既に登録されています。 |
| `clock_in` | `required`, `date_format:H:i:s` | 出勤時刻は必須です。／出勤時刻はHH:MM:SS形式で指定してください。 |
| `clock_out` | `date_format:H:i:s`, `after:clock_in` | 退勤時刻はHH:MM:SS形式で指定してください。／退勤時刻は出勤時刻より後の時刻を指定してください。 |
| `comment` | `max:255` | 備考は255文字以内で入力してください。 |

`Api\V1\UpdateAttendanceRecordRequest`（`PUT`/`PATCH`）: `date`のunique判定で自身のレコードを除外する点に加え、**`date`・`clock_in`は`sometimes|required`**（FN061「部分更新に対応：送信された項目のみを検証・更新し、未送信の項目は既存値を保持する。未送信は不正データに含まないため422にはしない」に準拠）。送信されていないキーはバリデーション自体が走らず、`validated()`にも含まれないため、コントローラーの`$attendanceRecord->update($request->validated())`は送信された項目だけを更新する。`clock_out`・`comment`はStoreと同じ（元々`nullable`のため未送信でもエラーにならない）。

※`API仕様書（応用）`シートのAP04実装メモは「リクエストボディ: AP03と同一」と記載しており、この部分更新要件とは字面上一致しないが、`機能要件`シートFN061がより具体的に挙動を規定しているため、本実装・本設計書はFN061を正としている（評価対象シート間の記述の揺れとして認識した上での判断）。

`authorize()`は常に`true`（認証は`auth:sanctum`ミドルウェア側で行うため）。`unique`判定は`user_id`は認証ユーザー自身の値を自動的に使う（リクエストボディでは受け取らない）。

共通のエラーレスポンス（`api/*`パス限定）:

| ケース | ステータス | レスポンス |
|---|---|---|
| 未認証 | 401 | `{"message": "Unauthenticated."}` |
| バリデーションエラー | 422 | `{"message": "...", "errors": {...}}` |
| 認可エラー（本人・管理者以外の更新・削除） | 403 | `{"error": "この操作を実行する権限がありません。"}` |
| 対象の勤怠が存在しない | 404 | `{"error": "勤怠情報が見つかりませんでした。"}`（Issue #31で実装済み） |

## テスト観点

- 未認証で`POST`/`PUT`/`DELETE`を実行すると401になり、レスポンスが`{"message": "Unauthenticated."}`と一致すること。
- 認証済みユーザーが正しいデータで`POST`すると201になり、`attendance_records`にレコードが作成され、`user_id`が認証ユーザー自身になること。
- `date`・`clock_in`を省略して`POST`すると422になり、それぞれ対応するメッセージが`errors`に含まれること。
- 既に同じ`user_id`・`date`の勤怠がある状態で`POST`すると、unique違反のメッセージで422になること。
- `clock_out`が`clock_in`より前の時刻で`POST`すると422になること。
- 自分の勤怠を`PUT`で更新すると200になり、内容が更新されること。`date`を変更しない（自分自身の既存レコードと同じ日付の）更新ではunique違反にならないこと（自身を除外できているかの確認）。
- 自分の勤怠を`DELETE`すると204になり、レコードが削除されること。休憩・修正申請を持つ勤怠を削除した場合、それらも一緒に削除され、外部キー制約のエラーにならないこと。
- 他ユーザーの勤怠を`PUT`/`DELETE`しようとすると403になり、レスポンスが`{"error": "この操作を実行する権限がありません。"}`と一致すること。このとき対象のレコードが実際には更新・削除されていないこと。
- 存在しないIDを`PUT`/`DELETE`すると404になること。
- 管理者ユーザーは、本人のものではない勤怠でも`PUT`/`DELETE`できること。
- `Sanctum::actingAs($user, ['*'])`を使った認証で、正しいトークン・スコープのユーザーとして各エンドポイントにアクセスできること。
