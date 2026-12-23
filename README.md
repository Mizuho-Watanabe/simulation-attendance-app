# アプリケーション名
- 「勤怠管理アプリ」

## 作成者
- 渡辺瑞穂

## 環境構築手順
- このプロジェクトをローカル環境で動かすための手順

### 前提条件
- DockerおよびDocker Desktopがインストールされていること

### 手順
- Bash機能が使えないです　使い方を教えてほしいです　とりあえず地の文のまま見てください
- 1.リポジトリをクローンする
- git clone https://github.com/Mizuho-Watanabe/simulation-attendance-app.git
- cd attendance-app

- 2.環境変数ファイルを作成する
- cp .env.example .env
- .envファイル内の以下のDB接続情報を確認・設定する
- DB_CONNECTION=mysql
- DB_HOST=mysql
- DB_PORT=3306
- DB_DATABASE=laravel
- DB_USERNAME=sail
- DB_PASSWORD=password

- 3.composerパッケージをインストールする
- docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php82-composer:latest \
    composer install

- 4.Sailを起動し、アプリケーションキーの生成とマイグレーションを行う
- ./vendor/bin/sail up -d
- ./vendor/bin/sail artisan key:generate
- ./vendor/bin/sail migrate

- 5.依存パッケージのインストールと起動
- ./vendor/bin/sail npm install
- ./vendor/bin/sail npm run dev

- 6.アプリケーションの起動
- npm run dev

- 7.動作確認
ブラウザで`http://localhost`にアクセスし、画面が表示されることを確認

## 使用技術
- Laravel 10
- MySQL 8.0
- Nginx
- Docker

## 機能一覧
- ・ユーザー認証(登録、ログイン、ログアウト)
- ・勤怠登録、一覧取得、詳細取得
- ・修正申請、一覧取得
- ・スタッフ一覧取得、スタッフ別勤怠一覧取得およびそのCSV出力
- ・修正申請の承認
- ・レポート(サマリー、月次推移、異常検知)
- ・公開API

## テスト実行
- sail artisan test

## ER図
![ER図](./public/images/20261107er-diagram.png)

## APIエンドポイント一覧
認証不要の公開APIです。全エンドポイントは「/api/v1プレフィックス」配下に定義されています。
| HTTPメソッド | URL | 概要 |
| :-- | :-- | :-- |
| GET | /api/v1/attendance-records | 勤怠一覧(検索・ページネーション付き) |
| GET | /api/v1/attendance-records/{attendanceRecord} | 勤怠詳細 |
| POST | /api/v1/attendance-records | 勤怠新規登録 |
| PUT | /api/v1/attendance-records/{attendanceRecord} | 勤怠更新 |
| DELETE | /api/v1/attendance-records/{attendanceRecord} | 勤怠削除 |

## URL
- 開発環境 :　http://localhost
- phpMyAdmin : http://localhost:8080
