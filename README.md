# 勤怠管理アプリ

COACHTECH研修課題として開発した勤怠管理アプリ（Laravel 10）。基本要件（Issue #1〜#11）と応用要件（Issue #28〜#32）の設計書は[`docs/基本設計.md`](docs/基本設計.md)・[`docs/応用設計.md`](docs/応用設計.md)にまとめている。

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

- PHP 8.2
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

各テーブルの詳細な説明は[`docs/基本設計.md`](docs/基本設計.md)の「増えるテーブル」を参照。

## URL

- 開発環境（一般ユーザー）：http://localhost/
- 管理者ログイン：http://localhost/admin/login
- phpMyAdmin：http://localhost:8080/
- Mailpit（開発用メール確認。メール認証機能のテストに使用）：http://localhost:8025/

## ログイン用ダミーアカウント

`./vendor/bin/sail artisan db:seed`で作成される、動作確認用のダミーアカウント（パスワードは共通で`password`）。

| 役割         | メールアドレス    | パスワード |
| ------------ | ----------------- | ---------- |
| 一般ユーザー | user1@example.com | password   |
| 一般ユーザー | user2@example.com | password   |
| 管理者       | user3@example.com | password   |

## 設計書

- 基本要件（Issue #1〜#11・PG01〜PG13）: [`docs/基本設計.md`](docs/基本設計.md)
- 応用要件（Issue #28〜#32）: [`docs/応用設計.md`](docs/応用設計.md)
- 画面ごとの詳細な実装設計: [`docs/design/`](docs/design/)
