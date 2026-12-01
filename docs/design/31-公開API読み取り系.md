> この設計書は、この機能を実装した時点の記録です。このあとは更新していません。

# 31. 公開API（読み取り系：勤怠一覧・詳細取得） 実装設計書

対応Issue: [#31 公開API（読み取り系：勤怠一覧・詳細取得）の受け入れ条件](https://github.com/mai-omi/attendance-app/issues/31)
対象: API仕様書（応用） AP01・AP02

## 概要

`routes/api.php`・`app/Http/Controllers/Api/V1/`配下に、Web側コントローラーとは分離した公開APIを実装する（CLAUDE.mdのアーキテクチャ方針どおり）。本Issueの対象は読み取り系の2エンドポイントのみで、認証は不要（Sanctum・認可は次のIssue #32の対象）。

- `GET /api/v1/attendance-records`（AP01）: 勤怠一覧。`user_id`・`date`・`month`での絞り込み、`page`・`per_page`でページネーション。
- `GET /api/v1/attendance-records/{id}`（AP02）: 勤怠詳細。ユーザー・休憩・修正申請を含む。

一覧・詳細で同じ`AttendanceRecordResource`を共用し、休憩・修正申請は詳細取得時のみ`whenLoaded()`で含める。

**API仕様書の記載内容を実装前に突き合わせた結果、2点を意図的に解消する:**
- API仕様書のAP01の実装メモは`AttendanceRecord::with('user', 'breaks')`と書いているが、`AttendanceRecord`モデルの実際の休憩リレーションは`attendanceBreaks()`という名前（`breaks()`という名前のリレーションは存在しない）。Eager Loadは実際のリレーション名`attendanceBreaks`で行い、JSONレスポンス側のキー名だけ仕様書の例（AP02のレスポンス例にある`"breaks": [...]`）に合わせて`breaks`にする。リレーションのメソッド名自体は変更しない。
- AP01のレスポンス例は`user_id`・`user_name`というフラットな項目、AP02のレスポンス例は`user: {id, name}`というネストしたオブジェクトで、同じ`AttendanceRecordResource`を共用する前提（実装メモに明記）と矛盾している。一覧・詳細を同一クラスで共用する以上どちらかに統一する必要があるため、より構造化されたAP02側のネスト形式（`UserResource`を使った`user`オブジェクト）に統一する。受け入れ条件はフィールドの形までは指定していないため、この統一は要件に反しない。
- `total_time`・`total_break_time`はAP01のレスポンス例で`"08:00"`・`"01:00"`という秒無しの時刻形式になっている（モデルの`total_time`アクセサ自体は`"08:00:00"`という秒付きの文字列を返す）。Resourceでは秒を落として仕様書の例に合わせる。

## 受け入れ条件

[Issue #31](https://github.com/mai-omi/attendance-app/issues/31)のチェックリストと同一。

- `GET /api/v1/attendance-records`を認証なしで実行すると、HTTP 200とともに勤怠一覧がJSONで返り、`data`配列と`meta`（`current_page`・`last_page`・`per_page`・`total`）が含まれる。
- `user_id`・`date`（`YYYY-MM-DD`）・`month`（`YYYY-MM`）での絞り込みができる。
- `page`・`per_page`でページネーションでき、`per_page`はデフォルト20・最大100。
- `GET /api/v1/attendance-records/{id}`を実行すると、該当勤怠の詳細（ユーザー・休憩・修正申請を含む）がJSONで返る。
- 存在しないIDを指定すると、HTTP 404と`{"error": "勤怠情報が見つかりませんでした。"}`が返る。

## 変えないもの

- 既存の`routes/api.php`の`GET /user`（Sanctum確認用の標準ルート）はそのまま残す。
- Web側の`AttendanceController`・既存の画面・ルートには一切手を入れない（公開APIは完全に別名前空間・別ルートファイル）。
- `AttendanceRecord`・`AttendanceBreak`・`Application`・`User`モデルの既存のリレーション名・既存の属性（`attendanceBreaks()`など）は変更しない（上記「概要」の通り、JSON側のキー名だけで吸収する）。

## 増えるテーブル

このIssueで新規に追加するテーブルはない。既存の`users`・`attendance_records`・`attendance_breaks`・`applications`を読み取るのみ。

```mermaid
erDiagram
    users ||--o{ attendance_records : "1人が複数日分を持つ"
    attendance_records ||--o{ attendance_breaks : "1勤怠に複数の休憩"
    attendance_records ||--o{ applications : "1勤怠に複数の修正申請"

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
        varchar comment
    }
    attendance_breaks {
        bigint id PK
        bigint attendance_record_id FK
        time break_in
        time break_out
    }
    applications {
        bigint id PK
        bigint attendance_record_id FK
        bigint user_id FK
        tinyint status
    }
```

## 増える画面

このIssueで増える画面・bladeはない（JSON APIのみ）。

## 入力チェックとメッセージ一覧

`Api\V1\IndexAttendanceRecordRequest`（一覧APIのクエリパラメータ）:

| パラメータ | ルール | 備考 |
|---|---|---|
| `user_id` | `nullable`, `integer` | 指定時はそのユーザーの勤怠のみに絞り込む |
| `date` | `nullable`, `date_format:Y-m-d` | 指定時はその日付のみに絞り込む |
| `month` | `nullable`, `date_format:Y-m` | 指定時はその年月のみに絞り込む |
| `page` | `nullable`, `integer`, `min:1` | デフォルト1（Laravelのページネーション標準） |
| `per_page` | `nullable`, `integer`, `min:1`, `max:100` | デフォルト20 |

このAPIは認証不要の読み取り系のため`authorize()`は常に`true`。バリデーション失敗時のメッセージ文言は要件シートに指定が無いため、Laravelの標準バリデーションメッセージのままとする。

詳細API（`GET /api/v1/attendance-records/{id}`）は入力パラメータが無い（IDはルートパラメータのみ）。

共通のエラーレスポンス（`api/*`パス限定、例外ハンドラで変換）:

| ケース | ステータス | レスポンス |
|---|---|---|
| 指定IDの勤怠が存在しない | 404 | `{"error": "勤怠情報が見つかりませんでした。"}` |

## テスト観点

- 認証なしで一覧APIにアクセスでき、200かつ`data`・`meta`（`current_page`/`last_page`/`per_page`/`total`）が含まれること。
- `user_id`で絞り込むと、そのユーザー以外の勤怠が`data`に含まれないこと。
- `date`（`Y-m-d`）で絞り込むと、その日付以外の勤怠が含まれないこと。
- `month`（`Y-m`）で絞り込むと、その月以外の勤怠が含まれないこと。
- `per_page`を指定しない場合のデフォルトが20件であること。
- `per_page`に100より大きい値を指定しても、100件を超えて返らないこと（またはバリデーションで弾かれること）。
- 一覧の各要素に休憩・修正申請が含まれないこと（詳細取得時のみ含める設計のため）。
- 詳細APIで、該当勤怠のユーザー（`id`・`name`）・休憩一覧・修正申請一覧がレスポンスに含まれること。
- 休憩や修正申請が0件の勤怠を詳細取得すると、`breaks`・`applications`が空配列で返り、エラーにならないこと。
- 存在しないIDで詳細APIを呼ぶと、404と`{"error": "勤怠情報が見つかりませんでした。"}`が返ること（Web側の404ページ用HTMLではなく、JSON形式であること）。
- 一覧・詳細それぞれで、Eager Loadingにより関連データ取得のクエリ件数が一定（データ件数に比例して増えない＝N+1が発生しない）こと。
