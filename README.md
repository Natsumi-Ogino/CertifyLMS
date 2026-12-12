# Certify LMS

マルチ資格対応の資格学習プラットフォームです。受講生は資格ごとの教材で学習し、演習問題・模擬試験で理解度を確かめながら、コーチの面談サポートを受けて資格取得を目指せます。

> プロジェクト構造・ドメインモデル・コードの読み進め方は [ONBOARDING.md](./ONBOARDING.md) を参照してください。

## 主な機能

| ロール | 機能 |
|---|---|
| 受講生（student） | 教材閲覧 / 演習問題・苦手分野ドリル / 模擬試験（分野別ヒートマップ・合格可能性スコア）/ 面談予約 / チャット / 学習時間・進捗・ストリーク管理 / 修了証の受領 |
| コーチ（coach） | 教材・演習問題・模試の管理 / 担当受講生の進捗フォロー / 面談対応・面談メモ / チャット |
| 管理者（admin） | ユーザー招待・管理 / 資格・資格分類マスタ管理 / 資格へのコーチ割当 / 面談回数の付与 / 全体ダッシュボード |

## 動作環境

- Git
- Docker Desktop / Docker Compose
- 開発環境は Laravel Sail で構築します（PHP コンテナ・MySQL・Mailpit・phpMyAdmin を起動）

Windows では Docker Desktop の WSL 2 バックエンドと WSL 連携を有効にし、以降のコマンドを WSL 2（Ubuntu など）の Bash で実行してください。macOS / Linux でも Bash 互換のターミナルを使用してください。

## 環境構築手順

### 1. リポジトリの clone

```bash
git clone https://github.com/Natsumi-Ogino/CertifyLMS.git
cd CertifyLMS
```

### 2. 環境変数ファイルの作成

```bash
cp .env.example .env
```

`.env.example` は Sail 向けに設定済みのため、コピーするだけでローカル開発を始められます（外部サービス連携のキーは後述）。

### 3. 依存パッケージのインストール（初回のみ）

`vendor/` がまだ無いため、初回のみ Docker 経由で Composer を実行します。

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs
```

### 4. Sail エイリアスの設定（推奨）

```bash
alias sail='./vendor/bin/sail'
```

以降のコマンドはこのエイリアス前提で記載します（未設定の場合は `./vendor/bin/sail` に読み替えてください）。

### 5. コンテナの起動

```bash
sail up -d
```

### 6. アプリケーションの初期化

```bash
sail artisan key:generate
sail artisan storage:link
sail artisan migrate --seed
```

`storage:link` は教材画像・プロフィール画像の配信に必要です。`migrate --seed` で未適用のテーブルを作成し、デモデータを投入します。

> **注意:** `sail artisan migrate:fresh --seed` は全テーブルと既存データを削除してから再構築する破壊的なコマンドです。データを消してよいローカル開発環境を意図的に初期化する場合に限って使用してください。通常の環境構築・更新では `sail artisan migrate --seed` を使用します。

### 7. フロントエンドのビルド

```bash
sail npm ci
sail npm run build
```

Blade / CSS / JS を編集しながら開発する場合は、`build` の代わりに `sail npm run dev` を起動したままにしてください（Vite のホットリロードが効きます）。

### 8. 動作確認

http://localhost:8000 にアクセスし、下記の[ログインアカウント](#ログインアカウント)でログインできればセットアップ完了です。

### 9. バックグラウンド処理の起動

通知・メールはデータベースキューで非同期送信されます。アプリケーションとは別のターミナルで、次のキューワーカーを起動したままにしてください。

```bash
sail artisan queue:work --queue=default --tries=3 --timeout=60
```

面談リマインダー、面談の自動完了、期限切れデータの状態更新などの定期処理を動かすには、さらに別のターミナルでスケジューラを起動したままにしてください。

```bash
sail artisan schedule:work
```

失敗ジョブの確認と再投入には、次のコマンドを使用します。

```bash
sail artisan queue:failed
sail artisan queue:retry <ジョブ UUID>
sail artisan queue:retry all
```

コードや設定を変更した場合は、ワーカーを再起動してください。

```bash
sail artisan queue:restart
```

## 開発環境 URL

| 用途 | URL |
|---|---|
| アプリケーション | http://localhost:8000 |
| phpMyAdmin（DB 確認） | http://localhost:8080 |
| Mailpit（メール確認） | http://localhost:8025 |

アプリケーションが送信するメール（招待メールなど）はすべて Mailpit に届きます。実際のメールは送信されません。

## ログインアカウント

`migrate --seed` 後、以下の固定アカウントが使えます（パスワードはすべて `password`）。

| ロール | メールアドレス | 備考 |
|---|---|---|
| 管理者 | admin@certify-lms.test | 全機能にアクセス可能 |
| コーチ | coach@certify-lms.test | IT 系資格の担当 |
| コーチ | coach2@certify-lms.test | ビジネス系資格の担当 |
| 受講生 | student@certify-lms.test | 受講中の資格・学習履歴・面談などのデモデータ付き |

このほか、ライフサイクル（招待中 / 受講中 / 卒業 / 退会）を網羅したデモユーザーが投入されます。

> 本サービスは**招待制**です。公開の会員登録画面はありません。新規ユーザーを作るには、管理者でログイン → ユーザー管理から招待 → Mailpit で招待メールの URL を開く → オンボーディング登録、という流れになります。

## テスト

```bash
sail artisan test                  # 全テスト実行
sail artisan test --filter=Xxx    # クラス名・メソッド名で絞り込み
sail artisan test --group=external-api          # 外部 API 連携のモックテストだけを実行
sail artisan test --exclude-group=external-api  # 外部 API 連携のモックテストを除外して実行
```

`external-api` グループは Google Calendar、Gemini、Stripe の外部連携境界を、実サービスへ接続せずに検証します。
テスト基底クラスで未登録の HTTP 通信を禁止しているため、必要なモックが欠けた場合はテストが失敗します。

## コード整形

Laravel Pint を使用しています。コミット前に実行してください。

```bash
sail bin pint --dirty    # 変更ファイルのみ整形
sail bin pint --test     # 整形漏れの確認（CI 相当のチェック）
```

## 使用技術

- PHP 8.5 / Laravel 10
- MySQL 8.4
- Laravel Fortify（認証）/ Laravel Sanctum（API 認証）
- Blade + Tailwind CSS + Vite（JavaScript は素の JS、フレームワーク不使用）
- PHPUnit / Laravel Pint
- league/commonmark（教材本文の Markdown レンダリング）
- Pusher（チャットのリアルタイム配信）
- Docker（Laravel Sail）

## 環境変数

`.env.example` をコピーすると、外部サービスへの実接続を必要としない基本機能とデモデータをローカルで確認できます（メールは Mailpit に配信されます）。Gemini、Google Calendar、Stripe、Pusherとの実連携には、各サービスの認証情報と以下の設定が必要です。

- `PUSHER_*` — チャットのリアルタイム配信に使用します。有効にする場合は Pusher のキーを取得して設定し、`BROADCAST_DRIVER=pusher` に変更してください。未設定（既定の `BROADCAST_DRIVER=log`）でもメッセージの送受信自体は動作し、相手画面へのリアルタイム反映のみ行われません
- `QUEUE_CONNECTION` — 通知・メールの非同期処理に使用します。既定の `database` ではキューワーカーの起動が必要です
- `AI_CHAT_ENABLED` / `GEMINI_API_KEY` — Gemini AI相談の有効化とAPI認証に使用します。既定では `AI_CHAT_ENABLED=false` のため、AI相談画面は無効です
- `GOOGLE_CALENDAR_CLIENT_ID` / `GOOGLE_CALENDAR_CLIENT_SECRET` — Google Cloud で作成したウェブアプリケーション用 OAuth クライアントの認証情報です
- `GOOGLE_CALENDAR_REDIRECT_URI` — Google Cloud の承認済みリダイレクト URI と完全一致させます。ローカル環境では `http://localhost:8000/settings/google-calendar/callback` を指定します
- `STRIPE_SECRET` — Stripe テストモードのシークレットキーです。実値はローカルの `.env` だけに設定します
- `STRIPE_WEBHOOK_SECRET` — Stripe CLI または Stripe Dashboard で発行される Webhook 署名検証用シークレットです。実値はローカルの `.env` だけに設定します

### Gemini AI相談の設定

1. Google AI Studio で Gemini API キーを発行します。
2. ローカルの `.env` に `GEMINI_API_KEY` を設定します。
3. ローカルの `.env` で `AI_CHAT_ENABLED=true` に変更します。
4. 設定をキャッシュしている場合は `sail artisan config:clear` を実行します。

Gemini API キーは Git・ログ・PR・証跡へ含めないでください。API キーを設定しない場合は `AI_CHAT_ENABLED=false` のまま使用し、AI相談以外の機能を確認してください。

### Google Calendar OAuth の設定

1. Google Cloud Console で Google Calendar API を有効にします。
2. OAuth 同意画面を設定し、ウェブアプリケーション用 OAuth クライアントを作成します。
3. 承認済みリダイレクト URI に `http://localhost:8000/settings/google-calendar/callback` を登録します。
4. 発行された Client ID と Client Secret をローカルの `.env` に設定します。

初期データでは `coach@certify-lms.test` を連携済み表示、`coach2@certify-lms.test` を未連携表示として確認できます。前者に保存される値は画面確認専用のダミーであり Google API では利用できないため、実際の連携動作を確認するときは一度解除してから自分の Google アカウントで OAuth 連携してください。

OAuth の Client Secret、アクセストークン、リフレッシュトークンは Git へコミットしないでください。本チケットではトークンの暗号化保存を対象外としていますが、本番環境では KMS や暗号化カラム等を利用して保存時暗号化を行ってください。

### Stripe Checkout / Webhook の設定

1. Stripe Dashboard でテストモードを有効にし、テスト用シークレットキーを `.env` の `STRIPE_SECRET` に設定します。
2. Stripe CLI で `stripe listen --forward-to localhost:8000/webhooks/stripe` を実行します。
3. 表示された Webhook signing secret を `.env` の `STRIPE_WEBHOOK_SECRET` に設定します。
4. 受講中の受講生で追加面談購入画面を開き、Stripe 公式のテストカードだけを使って確認します。

Webhook は `checkout.session.completed`、`checkout.session.async_payment_succeeded`、`checkout.session.async_payment_failed`、`checkout.session.expired`、`payment_intent.payment_failed` を安全に処理します。成功ページへのアクセスだけでは面談回数を加算せず、署名検証済み Webhook で決済完了を確認した場合だけ加算します。

Stripe のシークレットキー、Webhook signing secret、署名値、実カード情報は Git・ログ・PR・証跡へ含めないでください。Seeder と自動テストは Stripe API へ接続しません。

新しい環境変数やセットアップ手順を追加した場合は、`.env.example` と本 README に追記し、チームの誰でも環境を再現できる状態を保ってください。
