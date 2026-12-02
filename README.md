# 勤怠管理アプリ

COACHTECH研修課題として開発した勤怠管理アプリ（Laravel 10）。基本要件（Issue #1〜#11）と応用要件（Issue #28〜#32）の設計書は本READMEの下部（「基本設計」「応用設計」セクション）にまとめている。

## 環境構築

このプロジェクトは[Laravel Sail](https://laravel.com/docs/10.x/sail)（Docker）で動作する。`laravel.test`（PHP/Laravel本体）・`mysql`・`phpmyadmin`・`mailpit`の4コンテナを使う。

1. リポジトリをクローンする

   ```
   git clone <このリポジトリのURL>
   cd attendance-app
   ```

2. `.env.example`をコピーして`.env`を作成する

   ```
   cp .env.example .env
   ```

3. Composerの依存関係をインストールする（ローカルにPHP/Composerが無い場合は、一時的にDockerコンテナ経由でインストールする）

   ```
   docker run --rm \
     -u "$(id -u):$(id -g)" \
     -v "$(pwd):/var/www/html" \
     -w /var/www/html \
     laravelsail/php82-composer:latest \
     composer install --ignore-platform-reqs
   ```

4. Sailを起動する

   ```
   ./vendor/bin/sail up -d
   ```

   ※ MySQLがOSによって起動しない場合がある。起動しない場合は`compose.yaml`の各サービスのポート番号（`FORWARD_DB_PORT`等）を、`.env`の対応する値とあわせて変更すること。

5. アプリケーションキーを生成する

   ```
   ./vendor/bin/sail artisan key:generate
   ```

6. マイグレーションを実行する

   ```
   ./vendor/bin/sail artisan migrate
   ```

7. ダミーデータ（下記「ログイン用ダミーアカウント」）をシーディングする

   ```
   ./vendor/bin/sail artisan db:seed
   ```

8. フロントエンド資材をビルドする

   ```
   npm install
   npm run build
   ```

## 使用技術（実行環境）

- PHP 8.5
- Laravel 10.10
- MySQL 8.4
- Node.js（Vite）
- Docker / Laravel Sail
- Laravel Fortify（認証）・Laravel Sanctum（公開APIのトークン認証）

## ER図

```mermaid
erDiagram
    USERS ||--o{ ATTENDANCE_RECORDS : "records"
    USERS ||--o{ APPLICATIONS : "requests"
    ATTENDANCE_RECORDS ||--o{ ATTENDANCE_BREAKS : "ON DELETE CASCADE"
    ATTENDANCE_RECORDS ||--o{ APPLICATIONS : "ON DELETE CASCADE"
    APPLICATIONS ||--o{ APPLICATION_BREAKS : "ON DELETE CASCADE"

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        tinyint role "0=一般, 1=管理者"
        timestamp email_verified_at
    }
    ATTENDANCE_RECORDS {
        bigint id PK
        bigint user_id FK
        date date "user_id+dateでUNIQUE"
        time clock_in "NOT NULL"
        time clock_out "NULL可（出勤中は未確定）"
        varchar comment "NULL可"
    }
    ATTENDANCE_BREAKS {
        bigint id PK
        bigint attendance_record_id FK
        time break_in "NOT NULL"
        time break_out "NULL可（休憩中は未確定）"
    }
    APPLICATIONS {
        bigint id PK
        bigint attendance_record_id FK
        bigint user_id FK
        tinyint status "0=承認待ち, 1=承認済み"
        time requested_clock_in "NOT NULL"
        time requested_clock_out "NOT NULL"
        varchar requested_comment "NULL可"
        timestamp approved_at "NULL可"
    }
    APPLICATION_BREAKS {
        bigint id PK
        bigint application_id FK
        time break_in "NOT NULL"
        time break_out "NULL可"
    }
```

各テーブルの詳細な説明は下記「基本設計 > 増えるテーブル」を参照。

## URL

- 開発環境（一般ユーザー）：http://localhost/
- 管理者ログイン：http://localhost/admin/login
- phpMyAdmin：http://localhost:8080/
- Mailpit（開発用メール確認。メール認証機能のテストに使用）：http://localhost:8025/

## ログイン用ダミーアカウント

`./vendor/bin/sail artisan db:seed`で作成される、動作確認用のダミーアカウント（パスワードは共通で`password`）。

| 役割 | メールアドレス | パスワード |
|---|---|---|
| 管理者 | admin@example.com | password |
| 一般ユーザー | user1@example.com | password |
| 一般ユーザー | user2@example.com | password |

## 基本設計（Issue #1〜#11）

Issue #1〜#11（基本要件・PG01〜PG13）の受け入れ条件をもとに、実装済みの基本機能をまとめた設計書。応用要件（メール認証・マイ勤怠レポート画面・公開API・CSV出力）は次の「応用設計」セクションを参照。

### 概要

- COACHTECH研修課題「勤怠管理アプリ」の基本要件部分。一般ユーザー系（打刻・勤怠確認・修正申請）と管理者系（全ユーザーの勤怠管理・修正申請承認）の2系統を、1つのLaravelアプリの中でguard/roleにより区別して提供する。
- 認証は一般ユーザーがFortify（`web`ガード）、管理者が独自実装（`admin`ガード）。両者とも`users`テーブルを共有し、`role`カラム（0=一般、1=管理者）で区別する。
- 業務フローは「出退勤・休憩の打刻→一覧・詳細で確認→詳細画面から修正を申請→管理者が承認して本体に反映」の一連。一般ユーザーは`AttendanceRecord`を直接編集できず、修正は必ず`Application`という別レコードを経由する。
- フロントエンド（blade・CSS）はコーチから完成品として提供されており、受講生が実装するのはルーティング・コントローラー・モデル・マイグレーション・FormRequestなどバックエンド一式。

### 受け入れ条件

Issue #1〜#11の受け入れ条件（チェックリスト）を画面単位でまとめたもの。

#### Issue #1: 会員登録・ログイン（Fortify基盤）
- `/register`：名前・メール・パスワード・確認用パスワードの入力フォームが表示され、各項目未入力時・メール形式違反・パスワード8文字未満・確認用パスワード不一致でそれぞれ専用メッセージが出る。正しく登録すると`/attendance`に遷移する。
- `/login`：メール・パスワード未入力時にメッセージが出る。存在しない組み合わせでは「ログイン情報が登録されていません」。
- `/admin/login`：同様のバリデーション＋失敗メッセージ。
- ログアウト：一般ユーザー・管理者それぞれ、ログアウト後に対応するログイン画面に遷移する。

#### Issue #2: 勤怠登録画面（一般ユーザー）`/attendance`
- 現在ステータス（勤務外／出勤中／休憩中／退勤済）に応じて表示ボタンが切り替わる（出勤・休憩入・休憩戻・退勤）。
- 出勤・休憩・退勤を実行すると、それぞれの時刻が記録され管理画面から確認できる。休憩入・休憩戻は1日に何度でも実行でき、回数分のレコードが作成される。退勤は1日1回のみ、実行すると「お疲れ様でした。」と表示される。

#### Issue #3: 勤怠一覧画面（一般ユーザー）`/attendance/list`
- 自分の勤怠情報が全件表示（未打刻日は空欄）。現在月がデフォルト表示。前月・翌月ボタンで月送り。「詳細」から勤怠詳細画面に遷移。

#### Issue #4: 勤怠詳細画面（一般ユーザー）`/attendance/detail/{id}`
- 氏名・日付・出退勤時刻・休憩時刻が自分の打刻内容と一致。休憩は複数回分＋入力用の空欄1つを表示。出勤・退勤・休憩・備考を編集可能。
- 「承認待ち」の場合は編集不可、「承認待ちのため修正はできません。」と表示。
- 時刻の前後矛盾・備考未入力でそれぞれ専用バリデーションメッセージ。「修正」を押すと修正申請が作成され、管理者・一般ユーザー双方の申請一覧に"承認待ち"として現れる。

#### Issue #5: 申請一覧画面（一般ユーザー）`/stamp_correction_request/list`
- "承認待ち"・"承認済み"タブでそれぞれ自分の申請がUIと同一項目で表示。管理者の承認操作で"承認待ち"→"承認済み"に移動。「詳細」から勤怠詳細画面に遷移。承認待ちの申請詳細は編集不可。

#### Issue #6: 勤怠一覧画面（管理者）`/admin/attendance/list`
- その日の全ユーザーの勤怠情報が確認できる（未打刻は空欄）。現在日がデフォルト表示。前日・翌日ボタンで日送り。「詳細」から勤怠詳細画面（管理者）に遷移。

#### Issue #7: 勤怠詳細画面（管理者）`/admin/attendance/{id}`
- 一覧画面で選択した情報と内容が一致。出退勤・休憩・備考を編集可能。バリデーションはIssue #4と同じ3種（時刻矛盾2種＋備考未入力）。「修正」を押すと管理者として直接修正が実行され、一般ユーザー側にも即時反映される（申請を経由しない）。

#### Issue #8: スタッフ一覧画面（管理者）`/admin/staff/list`
- 全一般ユーザーの氏名・メールアドレスが表示。「詳細」でそのユーザーの月次勤怠一覧に遷移。

#### Issue #9: スタッフ別勤怠一覧画面（管理者）`/admin/attendance/staff/{id}`
- 選択したユーザーの勤怠情報が全件表示（未打刻は空欄）。現在月がデフォルト表示。前月・翌月ボタンで月送り。「詳細」から勤怠詳細画面に遷移。
- ※CSV出力機能（FN045）は応用要件のため本Issueの対象外（ボタン自体はbladeに存在するが未実装で404、応用要件側のIssue #29で実装）。

#### Issue #10: 申請一覧画面（管理者）`/stamp_correction_request/list`
- "承認待ち"・"承認済み"タブで全ユーザーの申請がUIと同一項目で表示。「詳細」から修正申請承認画面に遷移。

#### Issue #11: 修正申請承認画面（管理者）`/stamp_correction_request/approve/{id}`
- 一覧画面で選択した情報・実際の打刻内容と一致。「承認」を押すと、管理者・一般ユーザー双方の申請一覧で"承認待ち"→"承認済み"に変わり、一般ユーザーの該当勤怠情報が申請内容に更新される。

### 変えないもの

- `resources/views/`・`resources/css/`配下の提供bladeファイル・CSSは編集しない（講師からの明示的な制約）。設計と実際の挙動が食い違う場合は設計書側を直す。
- Laravel標準テーブル（`users`の既存カラム・`password_reset_tokens`・`failed_jobs`・`personal_access_tokens`）の構造は変更しない。`users`への追加は`role`カラム1本のみ。
- 指定技術スタック以外のパッケージを追加しない（Fortify・Sanctum・FormRequestなど要件シート指定のものに限る）。
- 一般ユーザー・管理者で意図的にパスを共有しているルート（`GET/POST /attendance/{id}`、`GET /stamp_correction_request/list`）は、ロール分岐で実現する設計のまま維持し、別パスに分離しない。
- 修正申請（`Application`）は`AttendanceRecord`を直接書き換えるものではなく、別レコードとして保持し、管理者が承認して初めて`AttendanceRecord`本体に反映する、というデータフローは維持する。
- バリデーションメッセージの文言（「お名前を入力してください」等）は機能要件シートの指定文言のまま変更しない。

### 増えるテーブル

Laravel標準（`users`・`password_reset_tokens`・`failed_jobs`・`personal_access_tokens`）に対して、以下の4テーブルを追加し、`users`に`role`カラムを1本追加する。応用要件（Issue #32）実装時に、`ATTENDANCE_BREAKS`・`APPLICATIONS`・`APPLICATION_BREAKS`への外部キーに`ON DELETE CASCADE`を追加している（下図に反映済み）。

```mermaid
erDiagram
    USERS ||--o{ ATTENDANCE_RECORDS : "records"
    USERS ||--o{ APPLICATIONS : "requests"
    ATTENDANCE_RECORDS ||--o{ ATTENDANCE_BREAKS : "ON DELETE CASCADE"
    ATTENDANCE_RECORDS ||--o{ APPLICATIONS : "ON DELETE CASCADE"
    APPLICATIONS ||--o{ APPLICATION_BREAKS : "ON DELETE CASCADE"

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        tinyint role "0=一般, 1=管理者"
        timestamp email_verified_at
    }
    ATTENDANCE_RECORDS {
        bigint id PK
        bigint user_id FK
        date date "user_id+dateでUNIQUE"
        time clock_in "NOT NULL"
        time clock_out "NULL可（出勤中は未確定）"
        varchar comment "NULL可"
    }
    ATTENDANCE_BREAKS {
        bigint id PK
        bigint attendance_record_id FK
        time break_in "NOT NULL"
        time break_out "NULL可（休憩中は未確定）"
    }
    APPLICATIONS {
        bigint id PK
        bigint attendance_record_id FK
        bigint user_id FK
        tinyint status "0=承認待ち, 1=承認済み"
        time requested_clock_in "NOT NULL"
        time requested_clock_out "NOT NULL"
        varchar requested_comment "NULL可"
        timestamp approved_at "NULL可"
    }
    APPLICATION_BREAKS {
        bigint id PK
        bigint application_id FK
        time break_in "NOT NULL"
        time break_out "NULL可"
    }
```

- `attendance_records`は`(user_id, date)`にUNIQUE制約（1ユーザー1日1レコード）。
- `clock_out`・`break_out`・`requested_comment`・`approved_at`は「まだ発生していない／入力不要」という状態がありうるため意図的にNULL許可。`clock_in`・`break_in`・`requested_clock_in`・`requested_clock_out`はDBレベルでNOT NULLを強制する（フォーム側のrequiredと二重に保証）。

### 増える画面

| 画面ID | 画面名称 | パス | 認証 | コントローラー |
|---|---|---|---|---|
| PG01 | 会員登録画面（一般ユーザー） | `/register` | 不要 | Fortify標準 |
| PG02 | ログイン画面（一般ユーザー） | `/login` | 不要 | Fortify標準 |
| PG03 | 勤怠登録画面（一般ユーザー） | `/attendance` | 必須（web） | `AttendanceController@index`/`@store` |
| PG04 | 勤怠一覧画面（一般ユーザー） | `/attendance/list` | 必須（web） | `AttendanceController@list` |
| PG05 | 勤怠詳細画面（一般ユーザー） | `/attendance/detail/{id}` | 必須（web） | `AttendanceController@detail` |
| PG06 | 申請一覧画面（一般ユーザー） | `/stamp_correction_request/list` | 必須（web/admin共有） | `StampCorrectionRequestController@list` |
| PG07 | ログイン画面（管理者） | `/admin/login` | 不要（guest:admin） | `Admin\AuthenticatedSessionController` |
| PG08 | 勤怠一覧画面（管理者） | `/admin/attendance/list` | 必須（admin） | `Admin\AttendanceController@list` |
| PG09 | 勤怠詳細画面（管理者） | `/attendance/{id}`（一般ユーザーと共有） | 必須（web/admin共有） | `AttendanceController@show`/`@update` |
| PG10 | スタッフ一覧画面（管理者） | `/admin/staff/list` | 必須（admin） | `Admin\StaffController@list` |
| PG11 | スタッフ別勤怠一覧画面（管理者） | `/admin/attendance/staff/{id}` | 必須（admin） | `Admin\StaffController@attendanceList` |
| PG12 | 申請一覧画面（管理者） | `/stamp_correction_request/list`（一般ユーザーと共有） | 必須（web/admin共有） | `StampCorrectionRequestController@list` |
| PG13 | 修正申請承認画面（管理者） | `/stamp_correction_request/approve/{id}` | 必須（admin） | `Admin\StampCorrectionRequestController@show`/`@approve` |

PG06/PG12とPG09は、一般ユーザー・管理者で同じパスを意図的に共有している（「変えないもの」参照）。

### 入力チェックとメッセージ一覧

| 画面 | 項目 | ルール | メッセージ |
|---|---|---|---|
| 会員登録 | name | required, string, max:255 | お名前を入力してください |
| 会員登録 | email | required, email, max:255, unique | メールアドレスを入力してください／メールアドレスはメール形式で入力してください／このメールアドレスは既に登録されています。 |
| 会員登録 | password | required, min:8, confirmed | パスワードを入力してください／パスワードは8文字以上で入力してください／パスワードと一致しません |
| ログイン（一般） | email / password | required | メールアドレスを入力してください／パスワードを入力してください |
| ログイン（一般・管理者共通） | 認証失敗 | `Auth::attempt`失敗 | ログイン情報が登録されていません（`lang/ja/auth.php`の`failed`） |
| ログイン（管理者） | email / password | required | メールアドレスを入力してください／パスワードを入力してください |
| 勤怠詳細・修正申請（一般・管理者共通） | new_clock_in / new_clock_out | required | 出勤時間を入力してください／退勤時間を入力してください |
| 勤怠詳細・修正申請（一般・管理者共通） | 時刻の前後関係 | 出勤>退勤、休憩が出退勤の範囲外 | 出勤時間もしくは退勤時間が不適切な値です／休憩時間が不適切な値です／休憩時間もしくは退勤時間が不適切な値です |
| 勤怠詳細・修正申請（一般・管理者共通） | comment | required | 備考を記入してください |

いずれもFormRequest（`RegisterRequest`／`LoginRequest`／`AdminLoginRequest`／`StampCorrectionRequest`）の`messages()`、または認証失敗のみ`lang/ja/auth.php`に定義。

### テスト観点

| 観点 | 内容 | 主なテスト |
|---|---|---|
| 画面表示・ガード分離 | 未認証時のリダイレクト、一般/管理者ガードの取り違え防止 | `Auth/LoginTest`・`Auth/AdminLoginTest`・`HeaderNavigationTest` |
| バリデーション | 各FormRequestの必須・形式チェックとメッセージ文言の一致 | `Auth/RegistrationTest`・`Auth/LoginTest`・`AttendanceDetailTest`・`Admin/AttendanceDetailTest` |
| 打刻ステータス遷移 | 勤務外→出勤中→休憩中→出勤中→退勤済の各ボタン表示・1日の回数制限 | `AttendanceTest` |
| 月送り・日送りナビゲーション | 前月/翌月・前日/翌日ボタンでの表示切り替え、デフォルト表示 | `AttendanceListTest`・`Admin/AttendanceListTest`・`Admin/StaffAttendanceListTest` |
| 共有ルートのロール分岐 | 同一パスで一般ユーザー/管理者の処理・表示が正しく分かれる | `AttendanceShowTest`・`StampCorrectionRequestListTest` |
| 修正申請ワークフロー | 申請作成→"承認待ち"表示→承認→"承認済み"反映の一連 | `ApplicationShowTest`・`Admin/StampCorrectionRequestListTest`・`Admin/StampCorrectionRequestApproveTest` |
| 承認待ちの編集ロック | 承認待ち中は一般ユーザー・管理者とも編集不可 | `AttendanceDetailTest`・`Admin/AttendanceDetailTest` |
| DB制約 | NOT NULL等、アプリ層だけでなくスキーマレベルでも保証されているか | `Admin/StampCorrectionRequestApproveTest`内のスキーマテスト |
| 競合制御 | 同時承認時の二重承認防止（行ロック） | `Admin/StampCorrectionRequestApproveTest` |

## 応用設計（Issue #28〜#32）

Issue #28〜#32（応用要件）の受け入れ条件をもとにまとめた設計書。上の「基本設計」セクションの続き。

### 概要

- 基本要件（PG01〜PG13）の実装完了後に着手した応用要件のスコープ。対象は以下の4つ。
  1. メール認証機能（Issue #28）
  2. CSV出力機能（Issue #29、スタッフ別勤怠一覧画面PG11への機能追加）
  3. マイ勤怠レポート画面（Issue #30、PG14・新規画面）
  4. 公開API（Issue #31: 読み取り系、Issue #32: 書き込み系・Sanctum認証・認可）
- 新規テーブルは発生しない（「増えるテーブル」参照）。新規画面はPG14のみで、残り3つは既存画面・既存の認証基盤・新規APIエンドポイントへの機能追加。
- 公開APIはWeb側コントローラーとは完全に分離し、`app/Http/Controllers/Api/V1/`配下・`routes/api.php`に実装する。

### 受け入れ条件

#### Issue #28: メール認証機能
- 会員登録完了で認証メールが送信され、メール認証誘導画面（`resources/views/auth/verify-email.blade.php`）が表示される。
- 「認証はこちらから」でメール認証サイト（Mailpit）に遷移し、メール内リンクで認証完了すると`/attendance`に遷移する。
- メール未認証ユーザーが認証必須画面にアクセスすると誘導画面にリダイレクトされる。
- 「認証メールを再送する」で認証メールが再送される。

#### Issue #29: CSV出力機能（スタッフ別勤怠一覧画面）
- スタッフ別勤怠一覧画面で「CSV出力」を押すと、表示中のユーザー・年月の勤怠情報がCSVでダウンロードできる。
- CSVの件数・内容が画面表示と一致する。
- 存在しないユーザーID・不正な年月でも500にならず適切に処理される。

#### Issue #30: マイ勤怠レポート画面（一般ユーザー）
- 未認証で`/attendance/report`にアクセスすると`/login`にリダイレクトされる。
- 認証済みユーザーには過去6ヶ月分の①基本サマリー（総労働時間・総残業時間・平均労働時間/日）②月次推移（月別労働時間・残業時間、データがない月は0）③異常検知（当月の遅刻・早退・長時間労働の回数）が表示される。
- 勤怠データが0件のユーザーでもエラーにならず0件／空配列で表示される。

#### Issue #31: 公開API（読み取り系）
- `GET /api/v1/attendance-records`は認証不要。`user_id`・`date`・`month`で絞り込み、`page`・`per_page`（デフォルト20・最大100）でページネーションし、`data`＋`meta`を返す。
- `GET /api/v1/attendance-records/{id}`は該当勤怠の詳細（ユーザー・休憩・修正申請含む）を返す。存在しないIDは404＋`{"error": "勤怠情報が見つかりませんでした。"}`。

#### Issue #32: 公開API（書き込み系・Sanctum認証・認可）
- 未認証での`POST`/`PUT`/`DELETE`は401＋`{"message": "Unauthenticated."}`。
- 正常な`POST`は201で作成、不正なデータは422＋日本語エラー。
- 自分の勤怠への`PUT`/`DELETE`は成功、他ユーザーのものへは403＋`{"error": "この操作を実行する権限がありません。"}`。存在しないIDは404。管理者は本人以外も操作可。
- `DELETE`時は`attendance_breaks`・`applications`（さらにその子の`application_breaks`）もCASCADEで削除される。

### 変えないもの

- 提供blade（`resources/views/auth/verify-email.blade.php`・`resources/views/reports/index.blade.php`・`resources/views/admin/staff-attendance-list.blade.php`のCSV出力フォーム）は編集しない。bladeが前提にしている変数名・フォームの送信先/フィールド名（`user_id`・`year_month`、`$summary`/`$monthlyTrend`/`$anomalies`のキー名）はコントローラー側で合わせる。
- マイ勤怠レポート画面のコントローラーは新規クラスを作らず、既存の`AttendanceController`に`report`アクションを追加する。
- 公開API用のコントローラー・FormRequest・Resource・Policyは`Api\V1\`名前空間・`app/Http/Controllers/Api/V1/`配下に置き、Web側コントローラーとは分離する（基本設計のアーキテクチャ方針を継続）。
- `laravel/sanctum`は導入済みの構成（`HasApiTokens`・`personal_access_tokens`マイグレーション）をそのまま使う。指定スタック以外のパッケージは追加しない。
- 基本要件で確定済みの画面名称・ルート・バリデーションメッセージ文言・DBスキーマ（上の「基本設計」セクションの内容）は変更しない。応用要件は追加のみ。

### 増えるテーブル

**新規テーブルはなし。** 応用要件はいずれも既存の4テーブル（`attendance_records`・`attendance_breaks`・`applications`・`application_breaks`）と`users`の既存カラムの読み出し・検証だけで完結する（ER図は「基本設計」セクションを参照。応用要件（Issue #32）で`attendance_breaks`・`applications`・`application_breaks`への外部キーに`ON DELETE CASCADE`を追加した点のみ、基本設計時点から変更がある）。

- メール認証機能は`users.email_verified_at`（Laravel標準マイグレーションで既に存在）を使うのみ。
- マイ勤怠レポート画面は`attendance_records`・`attendance_breaks`を集計するだけ。
- CSV出力は`attendance_records`・`attendance_breaks`を読み出してCSV変換するだけ。
- 公開APIは`attendance_records`に対するCRUD＋`attendance_breaks`・`applications`の参照のみ（テーブル自体の変更はない）。

### 増える画面

| 画面 | パス | PG番号 | 状態 |
|---|---|---|---|
| マイ勤怠レポート画面（一般ユーザー） | `/attendance/report` | PG14 | 実装済み（`AttendanceController@report`） |
| メール認証誘導画面 | （画面遷移のみ、固有パスなし。`/register`後にFortifyが表示） | なし（画面設計シートに個別のPG番号はない） | 実装済み（`resources/views/auth/verify-email.blade.php`、Fortifyのメール認証機能を有効化） |

- スタッフ別勤怠一覧画面（PG11、CSV出力）・公開APIは新規「画面」ではなく、既存画面への機能追加・画面を持たないAPIエンドポイントなのでこの表には含めない。

### 入力チェックとメッセージ一覧

| 対象 | 項目 | ルール | メッセージ／備考 |
|---|---|---|---|
| メール認証 | （フォームなし） | - | 「認証メールを再送する」はCSRFのみでバリデーション項目はなし |
| マイ勤怠レポート画面 | （フォームなし、GET専用） | - | - |
| CSV出力 | user_id / year_month | 隠しフィールドで送信。存在しないuser_id・不正な年月でも500にしない | コントローラー側で存在チェック・日付フォールバックを行う（FormRequestは作らない） |
| 公開API（一覧） | user_id/date/month/page/per_page | すべてnullable。per_page: max:100 | `Api\V1\IndexAttendanceRecordRequest` |
| 公開API（登録） | date | required, date_format:Y-m-d, unique(user_id+date) | 勤怠日は必須です。／勤怠日はYYYY-MM-DD形式で指定してください。／この日付の勤怠は既に登録されています。 |
| 公開API（登録） | clock_in | required, date_format:H:i:s | 出勤時刻は必須です。／出勤時刻はHH:MM:SS形式で指定してください。 |
| 公開API（登録） | clock_out | date_format:H:i:s, after:clock_in | 退勤時刻はHH:MM:SS形式で指定してください。／退勤時刻は出勤時刻より後の時刻を指定してください。 |
| 公開API（登録） | comment | max:255 | 備考は255文字以内で入力してください。 |
| 公開API（更新） | 同上 | dateのuniqueは自身のレコードを除外（対象レコードの持ち主でスコープ） | `Api\V1\UpdateAttendanceRecordRequest` |
| 公開API（共通エラー） | 404 / 401 / 403 / 422 | ModelNotFoundException／AuthenticationException／AuthorizationException／ValidationException | `{"error": "勤怠情報が見つかりませんでした。"}`／`{"message": "Unauthenticated."}`／`{"error": "この操作を実行する権限がありません。"}`／`{"message": "...", "errors": {...}}` |

### テスト観点

| 観点 | 内容 | 主なテスト |
|---|---|---|
| メール認証の一連の流れ | 登録→認証メール送信→誘導画面表示→認証完了→`/attendance`遷移、未認証時のリダイレクト、再送 | `tests/Feature/Auth/EmailVerificationTest.php` |
| CSV出力 | 正常系のダウンロード・内容一致、異常系（存在しないuser_id・不正な年月）での非500 | `tests/Feature/Admin/StaffCsvExportTest.php` |
| マイ勤怠レポート | 未認証リダイレクト、サマリー/月次推移/異常検知の計算結果、0件ユーザーでの安全な表示 | `tests/Feature/AttendanceReportTest.php` |
| 公開API 読み取り系 | 絞り込み・ページネーション・meta情報、詳細の関連データ、404フォーマット、N+1対策 | `tests/Feature/Api/V1/AttendanceRecordIndexTest.php`・`AttendanceRecordShowTest.php` |
| 公開API 書き込み系・認可 | 401/201/422、本人のみ更新・削除可・管理者は誰でも可（403フォーマット）、カスケード削除 | `tests/Feature/Api/V1/AttendanceRecordStoreTest.php`・`AttendanceRecordUpdateTest.php`・`AttendanceRecordDestroyTest.php` |
| Collectionメソッド・N+1対策 | foreachではなくmap/filter/groupBy等の使用、Eager Loadingの有無 | コードレビュー観点（`/code-review`・`/simplify`で都度確認） |
| 強化コーディング規約 | 全メソッドの型宣言・PHPDocの有無（開発プロセスシート★項目） | Pint・レビューで確認 |
