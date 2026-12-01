# CLAUDE.md

このファイルは、このリポジトリで作業するClaude Code（claude.ai/code）向けのガイドです。

## プロジェクトの背景

これはLaravel 10で作られた勤怠管理アプリで、COACHTECHの研修課題として開発しています。提出するアプリは、外部の要件シート（基本設計書・テーブル仕様書シート。シート自体に「評価対象」と明記されている）とどれだけ一致しているかで評価されます。要件シートと実際のコードが食い違っている場合は、どちらが誤っているかを都度判断して、意図的に解消すること。どちらかが正しいと決めつけないこと。

**`resources/views/`配下のbladeファイルは、設計との不一致を解消する目的で編集してはいけません。** これは講師から明示された制約です。設計書と既存のbladeが食い違っている場合は、bladeの実際の挙動に合わせて設計書側を書き換えること。bladeの実際の挙動が、設計書を書き換えるだけでは解消できない形で要件シート（画面名称を定義したシートなど）と矛盾する場合は、どちらかを勝手に選ぶのではなく、「既知の相違点」として明記すること。

## 現在の実装状況

全画面分のview・画面ごとのCSSはすでに存在しています（`resources/views/{user,admin}/*.blade.php`、`resources/css/{user,admin}/*.css`）が、バックエンドはまだ未実装です。

- デフォルトの`App\Models\User`モデルと`app/Http/Controllers/Controller.php`以外、モデル・コントローラーは存在しません。
- `routes/web.php`にはLaravel標準のwelcomeルートしかありません。
- Laravel標準以外のマイグレーションは存在しません（`attendance_records`・`attendance_breaks`・`applications`・`application_breaks`テーブルは未作成）。
- `FormRequest`クラスはまだ1つもありません。
- `laravel/fortify`は`composer.json`に**入っていません**。設計上は一般ユーザー・管理者どちらのログイン／会員登録もFortifyが担う前提になっているため、ルーティングを組む前にFortifyの導入と、管理者用の2つ目のauthガードの設定が必要です。`config/auth.php`も現状はデフォルトの`web`ガードのみです。
- `laravel/sanctum`は導入済みです（公開APIのトークン認証用）。

## アーキテクチャ

- **1つのアプリの中に一般ユーザー系・管理者系の2系統**: 一般ユーザー向け画面（レイアウトは`resources/views/layouts/app.blade.php`）と、`/admin/*`配下の管理者向け画面（レイアウトは`resources/views/layouts/admin-app.blade.php`）は、別々のLaravelアプリではなく、guard/roleで区別する形になっています。
- **コントローラーはリソース・ドメイン単位で1つ**とし、管理者側はクラス名を変えるのではなく`Admin\`名前空間で分離: 一般ユーザー側は`AttendanceController`（出退勤・休憩・一覧・詳細/修正申請）と`StampCorrectionRequestController`（自分の申請一覧）、管理者側は`Admin\AttendanceController`・`Admin\StaffController`・`Admin\StampCorrectionRequestController`。
- **意図的に共有しているルート**: `GET/POST /attendance/{id}`は一般ユーザー・管理者どちらのアクセスも単一の`AttendanceController@show`/`@update`で受け、ログインユーザーのroleで処理を分岐します。一般ユーザーの送信は`Application`（修正申請）を新規作成し、管理者の送信は`AttendanceRecord`を直接更新します。`GET /stamp_correction_request/list`も同様に、単一の`StampCorrectionRequestController@list`がroleで一般ユーザー向け・管理者向けのビューを出し分けます。これらはルーティングの不具合ではなく意図した設計です。
- **モデル（予定）**: `User`（`role`カラムで一般ユーザー／管理者を区別）、`AttendanceRecord`、`AttendanceBreak`、`Application`（修正申請のレコードであり、`AttendanceRecord`を直接編集するものではない）、`ApplicationBreak`。
- **公開API**（応用要件）は`routes/api.php`と`app/Http/Controllers/Api/V1/`配下に置き、Web側のコントローラーとは分離。Sanctumで認証する（`auth:sanctum`は書き込み系エンドポイントのみに適用し、読み取り系は未認証でアクセス可）。

## よく使うコマンド

- 依存関係のインストール: `composer install`、`npm install`
- 開発サーバー: `./vendor/bin/sail artisan serve`／アセット: `npm run dev`（watch）または`npm run build`（本番ビルド）
- マイグレーション実行: `./vendor/bin/sail artisan migrate`
- Docker（Sail）: `docker compose up`（`compose.yaml`で`laravel.test`・`mysql`・`phpmyadmin`・`mailpit`の各サービスを定義）
- テスト実行: `./vendor/bin/sail artisan test`または`vendor/bin/phpunit`／テストを1件だけ実行: `./vendor/bin/sail artisan test --filter=TestName`または`vendor/bin/phpunit --filter TestName`
- コードスタイル: `vendor/bin/pint`（Laravel Pint）
