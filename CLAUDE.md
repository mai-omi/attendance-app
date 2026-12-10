# CLAUDE.md

このファイルは、このリポジトリで作業するClaude Code（claude.ai/code）向けのガイドです。

## プロジェクトの背景

これはLaravel 10で作られた勤怠管理アプリで、COACHTECHの研修課題として開発しています。提出するアプリは、外部の要件シート（基本設計書・テーブル仕様書シート。シート自体に「評価対象」と明記されている）とどれだけ一致しているかで評価されます。要件シートと実際のコードが食い違っている場合は、どちらが誤っているかを都度判断して、意図的に解消すること。どちらかが正しいと決めつけないこと。

**`resources/views/`配下のbladeファイルは、設計との不一致を解消する目的で編集してはいけません。** これは講師から明示された制約です。設計書と既存のbladeが食い違っている場合は、bladeの実際の挙動に合わせて設計書側を書き換えること。bladeの実際の挙動が、設計書を書き換えるだけでは解消できない形で要件シート（画面名称を定義したシートなど）と矛盾する場合は、どちらかを勝手に選ぶのではなく、「既知の相違点」として明記すること。

## 現在の実装状況

基本要件（PG01〜PG13）・応用要件（メール認証・マイ勤怠レポート画面・公開API・CSV出力）とも実装済みです。詳細は下記「応用要件（実装済み）」セクション参照。

- `laravel/fortify`導入済み。一般ユーザーの会員登録／ログインはFortify標準ルートに独自の`RegisterRequest`／`LoginRequest`をバインドし、登録ビューを`user.register`に差し替える形。管理者ログインは`Admin\AuthenticatedSessionController`＋`admin`ガード（`config/auth.php`に`web`と`admin`の2ガード設定済み）で別実装。
- マイグレーション実装済み: `attendance_records`・`attendance_breaks`・`applications`・`application_breaks`（NOT NULL制約などはテーブル仕様書（生徒様入力用）シートと同期済み）。
- モデル実装済み: `User`・`AttendanceRecord`・`AttendanceBreak`・`Application`・`ApplicationBreak`。
- コントローラー実装済み: `AttendanceController`・`AttendanceStampController`・`AttendanceReportController`・`StampCorrectionRequestController`・`Admin\AttendanceController`・`Admin\StaffController`・`Admin\StampCorrectionRequestController`・`Admin\AuthenticatedSessionController`・`Api\V1\AttendanceRecordController`。
- `FormRequest`実装済み: `StampCorrectionRequest`・`AdminLoginRequest`・`RegisterRequest`・`LoginRequest`・`Api\V1\IndexAttendanceRecordRequest`・`Api\V1\StoreAttendanceRecordRequest`・`Api\V1\UpdateAttendanceRecordRequest`。
- `laravel/sanctum`導入済み。`routes/api.php`に`Api\V1\AttendanceRecordController`の`index`/`show`/`store`/`update`/`destroy`実装済み（読み取り系は未認証可、書き込み系は`auth:sanctum`必須）。
- **CSV出力機能（FN045、`Admin\StaffController@exportCsv`、`POST /export`）実装済み**です（コミット`578e349`「Implement CSV出力機能 (Issue #29)」）。`tests/Feature/Admin/StaffCsvExportTest.php`あり。
- 提供blade repoの`advanced`ブランチは既に`resources/`へ移入済みです（`resources/views/reports/index.blade.php`・`resources/css/reports/index.css`としてマイ勤怠レポート画面（PG14）分のview/CSSが追加されています）。

## アーキテクチャ

- **1つのアプリの中に一般ユーザー系・管理者系の2系統**: 一般ユーザー向け画面（レイアウトは`resources/views/layouts/app.blade.php`）と、`/admin/*`配下の管理者向け画面（レイアウトは`resources/views/layouts/admin-app.blade.php`）は、別々のLaravelアプリではなく、guard/roleで区別する形になっています。
- **コントローラーはリソース・ドメイン単位で1つ**とし、管理者側はクラス名を変えるのではなく`Admin\`名前空間で分離: 一般ユーザー側は`AttendanceController`（勤怠一覧・詳細/修正申請）・`AttendanceStampController`（出退勤・休憩の打刻、`index`/`store`）・`AttendanceReportController`（マイ勤怠レポート画面、`index`）・`StampCorrectionRequestController`（自分の申請一覧）、管理者側は`Admin\AttendanceController`・`Admin\StaffController`・`Admin\StampCorrectionRequestController`。元々は出退勤・休憩・一覧・詳細/修正申請・マイ勤怠レポート画面を全部`AttendanceController`1クラスに集約していたが、コーディング規約のクラス行数目安（200行）を超えたため、打刻とレポートをそれぞれ独立したリソースとして`AttendanceStampController`・`AttendanceReportController`に分離した（`/attendance`・`/attendance/report`のルート・URLは変更していない）。
- **勤怠の時間計算ロジックは2つのServiceクラスに置く**: 休憩時間・労働時間の算出など各画面共通の計算は`App\Services\AttendanceCalculator`（`AttendanceController`・`Admin\StaffController`・`AttendanceRecord`/`Application`モデルに同じ計算ロジックが重複していたのをここに集約）、マイ勤怠レポートの集計（総労働時間・残業時間・異常検知）は`App\Services\AttendanceReportCalculator`（`AttendanceReportController`からのみ使用するため、内部で`AttendanceCalculator`に依存する形で分離）。どちらもコントローラーやモデルに計算ロジックを直接書かないための置き場所。
- **意図的に共有しているルート**: `GET/POST /attendance/{id}`は一般ユーザー・管理者どちらのアクセスも単一の`AttendanceController@show`/`@update`で受け、ログインユーザーのroleで処理を分岐します。一般ユーザーの送信は`Application`（修正申請）を新規作成し、管理者の送信は`AttendanceRecord`を直接更新します。`GET /stamp_correction_request/list`も同様に、単一の`StampCorrectionRequestController@list`がroleで一般ユーザー向け・管理者向けのビューを出し分けます。これらはルーティングの不具合ではなく意図した設計です。
- **モデル**: `User`（`role`カラムで一般ユーザー／管理者を区別）、`AttendanceRecord`、`AttendanceBreak`、`Application`（修正申請のレコードであり、`AttendanceRecord`を直接編集するものではない）、`ApplicationBreak`。
- **公開API**（応用要件）は`routes/api.php`と`app/Http/Controllers/Api/V1/`配下に置き、Web側のコントローラーとは分離。Sanctumで認証する（`auth:sanctum`は書き込み系エンドポイントのみに適用し、読み取り系は未認証でアクセス可）。具体的なクラス名・挙動は要件シートの「API仕様書（応用）」シート（生徒入力不要、コーチ側で記入済みの完成仕様）を参照。詳細は下記「応用要件」セクション参照。

## 応用要件（実装済み）

要件シートの機能要件シート上は赤字／★で示されている、基本要件（PG01〜PG13）の後に着手するフェーズの項目です。要件シート自体に「基本機能の開発が終了次第、応用機能の開発に着手してください」と明記されており、以下は実際に着手・完了した内容の記録です。

- **提供blade repoの`advanced`ブランチの再移入**: 基本フェーズで`basic`ブランチを移入したのと同じ要領で、応用フェーズ開始時に`advanced`ブランチの`resources/`を上書きコピーする工程が要件シートに明記されていました（`git clone -b advanced https://github.com/coachtech-prepared-file/Preparedblade-mockcase-Attendance.git`）。このリポジトリの`resources/views/reports/`・`resources/css/reports/`は、その移入が行われた結果です。
- **マイ勤怠レポート画面（PG14、一般ユーザー、`/attendance/report`、FN052〜FN056）実装済み**: 認証必須（未認証は`/login`にリダイレクト）。ログインユーザー自身の過去6ヶ月分の勤怠を集計し、①基本サマリー（総労働時間・総残業時間・平均労働時間/日）②月次推移（月別の労働時間・残業時間、データがない月は0）③異常検知（当月の遅刻回数・早退回数・長時間労働回数）を表示する。勤怠データが0件のユーザーでも落ちずに0件／空配列を返す。コントローラーは独立した`AttendanceReportController@index`（出退勤系の`AttendanceController`とは別クラス。経緯は上記「アーキテクチャ」参照）。集計ロジックは`App\Services\AttendanceReportCalculator`に実装。
- **メール認証機能（テストケース一覧シートの★項目、FN005関連）実装済み**: 会員登録後に認証メールを送信し、メール認証完了後に勤怠登録画面へ遷移する動線。Fortifyのメール認証機能（`MustVerifyEmail`、`verified`ミドルウェアなど）を使用。
- **公開API（API仕様書（応用）シート、AP01〜AP06）実装済み**: `routes/api.php`に`Api\V1\AttendanceRecordController`の`index`/`show`/`store`/`update`/`destroy`を実装。
  - 読み取り系（`GET /api/v1/attendance-records`、`GET /api/v1/attendance-records/{attendanceRecord}`）は認証不要。書き込み系（`POST`/`PUT`/`PATCH`/`DELETE`）は`auth:sanctum`必須、更新・削除はさらに`AttendanceRecordPolicy`（`before()`で管理者は無条件許可、それ以外は本人のみ`update`/`delete`許可）で認可する。
  - FormRequest: `Api\V1\IndexAttendanceRecordRequest`（`user_id`/`date`/`month`/`page`/`per_page`、すべて`nullable`、`per_page`は`max:100`）、`Api\V1\StoreAttendanceRecordRequest`、`Api\V1\UpdateAttendanceRecordRequest`（`date`のunique判定は自身を除外）。
  - レスポンスは`AttendanceRecordResource`（一覧用。`id`/`user_id`/`user`/`date`/`clock_in`/`clock_out`/`total_time`/`total_break_time`/`comment`）と、それを継承して`breaks`/`applications`（`whenLoaded()`）を追加した`AttendanceRecordDetailResource`（詳細用）の2クラスに分かれている（API仕様書の「一覧・詳細で同じResourceを共用」という表現とは異なるが、出力内容自体は仕様どおり）。`index`は`AttendanceRecord::with('user', 'attendanceBreaks')`（モデルの実リレーション名。Resourceの出力キーだけ`breaks`）を`latest('date')->latest('id')->paginate()`し、`AttendanceRecordResource::collection()`で返す（`data`/`links`/`meta`が自動付与される）。
  - エラーレスポンスは`api/*`パス限定で独自フォーマット: `ModelNotFoundException`→404 `{"error": "勤怠情報が見つかりませんでした。"}`、`AuthorizationException`→403 `{"error": "この操作を実行する権限がありません。"}`、`ValidationException`→422 `{"message": "...", "errors": {...}}`、`AuthenticationException`→401 `{"message": "Unauthenticated."}`。
- **CSV出力機能（FN045、`Admin\StaffController@exportCsv`、`POST /export`）実装済み**: 上記「現在の実装状況」のとおり。
- **コーディング規約の強化（応用要件から適用。開発プロセスシートに明記）**: 基本フェーズでは型宣言は必須ではなかったが、応用フェーズからはControllers・Models・FormRequests・Policiesの全メソッドに引数・戻り値の型を明示している（モデルのリレーションメソッドも`HasMany`/`BelongsTo`等の具体的な戻り値型を宣言）。さらに主要メソッドへのPHPDoc、`foreach`ではなく`map`/`filter`/`groupBy`/`flatMap`などCollectionメソッドの活用（特にマイ勤怠レポート機能で徹底）、N+1対策としてのEager Loading（`Api\V1\AttendanceRecordController@index`・管理者の勤怠一覧取得・マイ勤怠レポート集計の3箇所が名指しされている）、テストケース一覧シートの応用項目に対応するPHPUnitテストを追加済み。

## よく使うコマンド

- 依存関係のインストール: `composer install`、`npm install`
- 開発サーバー: `./vendor/bin/sail artisan serve`／アセット: `npm run dev`（watch）または`npm run build`（本番ビルド）
- マイグレーション実行: `./vendor/bin/sail artisan migrate`
- Docker（Sail）: `docker compose up`（`compose.yaml`で`laravel.test`・`mysql`・`phpmyadmin`・`mailpit`の各サービスを定義）
- テスト実行: `./vendor/bin/sail artisan test`または`vendor/bin/phpunit`／テストを1件だけ実行: `./vendor/bin/sail artisan test --filter=TestName`または`vendor/bin/phpunit --filter TestName`
- コードスタイル: `vendor/bin/pint`（Laravel Pint）
