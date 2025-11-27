# Approval Workflow App — 基本設計書

## 1. アプリ概要

本アプリは「**承認ワークフロー（Approval Workflow）**」をシンプルに実装するWebアプリです。
ユーザー（申請者）が申請を作成・提出し、承認者が承認または却下する一連の流れを管理します。
フロントエンドは **Vue.js 3 + TypeScript + Pinia**、バックエンドは **Laravel（API構成）** で構築し、JSONで通信します。

---

## 2. 想定ユースケース

- 社内申請（経費・休暇・発注など）の承認プロセスを簡易化
- 状態遷移と権限ロジックを分離して、業務ロジックの設計力を示す
- UIは最小限（一覧・詳細・作成フォームの3画面）

---

## 3. 主な機能

| 区分 | 機能 | 概要 |
|------|------|------|
| 認証 | ログイン | メール・パスワードで認証（Laravel Sanctum） |
| 認証 | ログアウト | セッション破棄 |
| 申請 | 申請作成 | 下書き（draft）で申請を登録 |
| 申請 | 申請提出 | draft → pending に変更 |
| 承認 | 承認処理 | pending → approved に変更（承認者のみ） |
| 承認 | 却下処理 | pending → rejected に変更（承認者のみ、理由必須） |
| 取消 | 申請取消 | draft / pending → cancelled（申請者本人のみ） |
| 閲覧 | 申請一覧 | 状態別フィルタ付き一覧表示 |
| 閲覧 | 申請詳細 | 本文とイベント履歴（承認ログ）を表示 |

---

## 4. 認証設計

### 4.1 認証方式

**Laravel Sanctum（SPA認証）** を採用。

- Cookie ベースのセッション認証（SPA向け）
- CSRF トークンによる保護
- API トークン認証にも対応可能

### 4.2 認証API

| メソッド | パス | 機能 | 備考 |
|----------|------|------|------|
| GET | /sanctum/csrf-cookie | CSRFトークン取得 | 認証前に必須 |
| POST | /api/login | ログイン | email, password |
| POST | /api/logout | ログアウト | 認証必須 |
| GET | /api/user | ログインユーザー取得 | 認証必須 |

### 4.3 認証フロー

```
1. GET /sanctum/csrf-cookie → CSRFトークン取得
2. POST /api/login { email, password } → セッション開始
3. 以降のAPIリクエストはCookieで認証
4. POST /api/logout → セッション破棄
```

---

## 5. 権限設計

### 5.1 ロール定義

| ロール | 説明 |
|--------|------|
| applicant | 申請者。申請の作成・提出・取消が可能 |
| approver | 承認者。全申請の承認・却下が可能 |
| admin | 管理者。全機能にアクセス可能 |

### 5.2 権限マトリクス（操作）

| 操作 | applicant | approver | admin |
|------|-----------|----------|-------|
| 申請作成 | ✅ | ✅ | ✅ |
| 申請提出（自分の申請） | ✅ | ✅ | ✅ |
| 申請取消（自分の申請） | ✅ | ✅ | ✅ |
| 承認 | ❌ | ✅ | ✅ |
| 却下 | ❌ | ✅ | ✅ |

### 5.3 権限マトリクス（閲覧）

| 閲覧対象 | applicant | approver | admin |
|----------|-----------|----------|-------|
| 自分の申請一覧 | ✅ | ✅ | ✅ |
| 他人の申請一覧 | ❌ | ✅ | ✅ |
| 自分の申請詳細 | ✅ | ✅ | ✅ |
| 他人の申請詳細 | ❌ | ✅ | ✅ |

### 5.4 承認者の割り当てルール

本アプリは **単段承認（シングルステップ）** を採用：

- **全ての approver / admin ロールのユーザー**が、pending 状態の申請を承認・却下可能
- 特定の承認者を申請ごとに指定する機能は持たない（シンプル化のため）
- 将来の多段承認拡張は「追加拡張案」として記載

---

## 6. 状態遷移設計

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Pending : submit()
    Pending --> Approved : approve()
    Pending --> Rejected : reject(reason)
    Draft --> Cancelled : cancel()
    Pending --> Cancelled : cancel()
    Approved --> [*]
    Rejected --> [*]
    Cancelled --> [*]
```

- **申請者** … submit(), cancel() 可
- **承認者 / 管理者** … approve(), reject() 可
- **終端状態**（Approved, Rejected, Cancelled）は再変更不可

---

## 7. データベース設計

### 7.1 テーブル一覧

#### users（ユーザー）
| カラム | 型 | 説明 |
|--------|----|------|
| id | BIGINT | PK |
| name | VARCHAR(120) | 氏名 |
| email | VARCHAR(255) | UNIQUE |
| email_verified_at | TIMESTAMP | メール確認日時（nullable） |
| password | VARCHAR(255) | ハッシュ化パスワード |
| role | ENUM('applicant','approver','admin') | 権限区分 |
| remember_token | VARCHAR(100) | セッション維持用（nullable） |
| created_at, updated_at | TIMESTAMP | |

#### approval_requests（申請）
| カラム | 型 | 説明 |
|--------|----|------|
| id | BIGINT | PK |
| applicant_id | FK → users.id | 申請者 |
| title | VARCHAR(200) | 件名 |
| content | TEXT | 内容 |
| status | ENUM('draft','pending','approved','rejected','cancelled') | 状態 |
| created_at, updated_at | TIMESTAMP | |

#### approval_events（履歴）
| カラム | 型 | 説明 |
|--------|----|------|
| id | BIGINT | PK |
| request_id | FK → approval_requests.id | 対象申請 |
| actor_id | FK → users.id | 実行者 |
| action | ENUM('submitted','approved','rejected','cancelled','edited') | 操作内容 |
| comment | TEXT | コメント（却下理由など、nullable） |
| created_at | TIMESTAMP | |

> 第3正規形（完全正規化）。
> 状態は `approval_requests.status` に最新値を保持し、履歴は `approval_events` に蓄積。

---

## 8. バックエンド構成（Laravel）

```
app/
  Models/
    User.php
    ApprovalRequest.php
    ApprovalEvent.php
  Services/
    WorkflowService.php        // 状態遷移のロジック
    AuthorizationService.php   // 権限判定
  Http/
    Controllers/
      AuthController.php
      ApprovalRequestController.php
    Requests/
      LoginRequest.php
      ApprovalRequestStoreRequest.php
      ApprovalActionRequest.php
routes/
  api.php
tests/
  Unit/
    WorkflowServiceTest.php
    AuthorizationServiceTest.php
  Feature/
    AuthApiTest.php
    ApprovalFlowApiTest.php
database/
  migrations/
    2025_xx_xx_create_users_table.php
    2025_xx_xx_create_approval_requests_table.php
    2025_xx_xx_create_approval_events_table.php
  seeders/
    UserSeeder.php
    ApprovalRequestSeeder.php
README.md
```

---

## 9. フロント構成（Vue 3 + TypeScript + Pinia）

```
resources/js/
  main.ts
  router.ts
  api/
    http.ts             // axios ラッパ（CSRF対応）
    auth.ts             // 認証API
    approval.ts         // 承認API
  stores/
    auth.ts             // 認証状態（Pinia）
    requests.ts         // 申請一覧・詳細の状態管理（Pinia）
  types/
    index.ts            // 型定義
  views/
    Login.vue
    RequestList.vue
    RequestDetail.vue
    RequestEditor.vue
  components/
    RequestCard.vue
    EventTimeline.vue
    StatusBadge.vue
```

### 9.1 技術選定

| 技術 | バージョン | 用途 |
|------|-----------|------|
| Vue.js | 3.x | UIフレームワーク |
| TypeScript | 5.x | 型安全性 |
| Pinia | 2.x | 状態管理（Vue3推奨） |
| Vue Router | 4.x | ルーティング |
| Axios | 1.x | HTTP通信 |
| Vite | 5.x | ビルドツール |

---

## 10. API設計（JSON通信）

### 10.1 認証API

| メソッド | パス | 機能 | 備考 |
|----------|------|------|------|
| GET | /sanctum/csrf-cookie | CSRFトークン取得 | 認証前に必須 |
| POST | /api/login | ログイン | email, password |
| POST | /api/logout | ログアウト | 認証必須 |
| GET | /api/user | ログインユーザー取得 | 認証必須 |

### 10.2 申請API

| メソッド | パス | 機能 | 備考 |
|-----------|------|------|------|
| POST | /api/approval-requests | 申請作成（draft） | 認証必須 |
| GET | /api/approval-requests | 一覧 | status指定可、権限で絞込 |
| GET | /api/approval-requests/:id | 詳細 | 履歴含む、権限チェック |
| PUT | /api/approval-requests/:id | draft編集 | applicant本人のみ |
| POST | /api/approval-requests/:id/submit | 申請提出 | draft→pending |
| POST | /api/approval-requests/:id/cancel | 取消 | draft/pendingのみ |
| POST | /api/approval-requests/:id/approve | 承認 | approver/admin |
| POST | /api/approval-requests/:id/reject | 却下 | approver/admin、理由必須 |

### 10.3 レスポンス例

#### 一覧API（GET /api/approval-requests）

```json
{
  "data": [
    {
      "id": 12,
      "title": "備品購入申請",
      "status": "pending",
      "applicant": {
        "id": 1,
        "name": "佐藤太郎"
      },
      "created_at": "2025-11-26T09:00:00Z",
      "updated_at": "2025-11-26T10:00:00Z"
    },
    {
      "id": 11,
      "title": "休暇申請",
      "status": "approved",
      "applicant": {
        "id": 1,
        "name": "佐藤太郎"
      },
      "created_at": "2025-11-25T09:00:00Z",
      "updated_at": "2025-11-25T11:00:00Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 15,
    "total": 42
  }
}
```

#### 詳細API（GET /api/approval-requests/:id）

```json
{
  "data": {
    "id": 12,
    "title": "備品購入申請",
    "content": "モニター2台の購入申請です。",
    "status": "approved",
    "applicant": {
      "id": 1,
      "name": "佐藤太郎"
    },
    "created_at": "2025-11-26T09:00:00Z",
    "updated_at": "2025-11-26T11:00:00Z",
    "events": [
      {
        "id": 1,
        "action": "submitted",
        "comment": null,
        "actor": {
          "id": 1,
          "name": "佐藤太郎"
        },
        "created_at": "2025-11-26T10:00:00Z"
      },
      {
        "id": 2,
        "action": "approved",
        "comment": "承認します",
        "actor": {
          "id": 2,
          "name": "山田花子"
        },
        "created_at": "2025-11-26T11:00:00Z"
      }
    ]
  }
}
```

### 10.4 エラーレスポンス設計

全APIで統一したエラーフォーマットを使用：

```json
{
  "error": {
    "code": "ERROR_CODE",
    "message": "Human readable message",
    "details": {}
  }
}
```

#### エラーコード一覧

| HTTPステータス | エラーコード | 説明 |
|---------------|-------------|------|
| 400 | VALIDATION_ERROR | バリデーションエラー |
| 401 | UNAUTHENTICATED | 未認証 |
| 403 | FORBIDDEN | 権限不足 |
| 403 | INVALID_STATE_TRANSITION | 不正な状態遷移 |
| 404 | NOT_FOUND | リソースが見つからない |
| 422 | REJECT_COMMENT_REQUIRED | 却下理由が必須 |
| 500 | INTERNAL_ERROR | サーバーエラー |

#### エラーレスポンス例

```json
// バリデーションエラー（400）
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "入力内容に誤りがあります",
    "details": {
      "title": ["件名は必須です"],
      "content": ["内容は必須です"]
    }
  }
}

// 不正な状態遷移（403）
{
  "error": {
    "code": "INVALID_STATE_TRANSITION",
    "message": "この申請は既に承認済みのため、再度承認できません",
    "details": {
      "current_status": "approved",
      "attempted_action": "approve"
    }
  }
}

// 却下理由必須（422）
{
  "error": {
    "code": "REJECT_COMMENT_REQUIRED",
    "message": "却下する場合は理由を入力してください",
    "details": {}
  }
}
```

---

## 11. 機能単位（バックエンド）

| サービス層メソッド | 役割 |
|---------------------|------|
| `WorkflowService::submit()` | draft → pending |
| `WorkflowService::approve()` | pending → approved |
| `WorkflowService::reject()` | pending → rejected（理由必須） |
| `WorkflowService::cancel()` | draft/pending → cancelled |
| `AuthorizationService::canView()` | 閲覧権限判定 |
| `AuthorizationService::canSubmit()` | submit権限判定 |
| `AuthorizationService::canApprove()` | approve権限判定 |
| `AuthorizationService::canReject()` | reject権限判定 |
| `AuthorizationService::canCancel()` | cancel権限判定 |

---

## 12. 機能単位（フロントエンド）

### 12.1 Auth Store（Pinia）

| 関数 | 概要 |
|------|------|
| `login(email, password)` | ログイン処理 |
| `logout()` | ログアウト処理 |
| `fetchUser()` | ログインユーザー取得 |
| `isAuthenticated` | 認証状態（computed） |
| `isApprover` | 承認権限有無（computed） |

### 12.2 Requests Store（Pinia）

| 関数 | 概要 |
|------|------|
| `fetchList(status?)` | 申請一覧を取得 |
| `fetchDetail(id)` | 詳細＋履歴を取得 |
| `createDraft(title, content)` | 新規申請 |
| `updateDraft(id, patch)` | 編集 |
| `submit(id)` | 提出 |
| `cancel(id)` | 取消 |
| `approve(id, comment?)` | 承認 |
| `reject(id, comment)` | 却下 |

---

## 13. テストケース設計

### 13.1 Unit Test: WorkflowServiceTest

| ケース | 入力状態 | 操作 | 期待結果 |
|--------|-----------|------|-----------|
| 正常系1 | draft | submit | status=pending, event=submitted |
| 正常系2 | pending | approve | status=approved, event=approved |
| 正常系3 | pending | reject("理由") | status=rejected, event.comment="理由" |
| 正常系4 | draft | cancel | status=cancelled |
| 正常系5 | pending | cancel | status=cancelled |
| 異常系1 | approved | approve | INVALID_STATE_TRANSITION |
| 異常系2 | rejected | approve | INVALID_STATE_TRANSITION |
| 異常系3 | cancelled | submit | INVALID_STATE_TRANSITION |
| 異常系4 | pending | reject("") | REJECT_COMMENT_REQUIRED |

### 13.2 Unit Test: AuthorizationServiceTest

| ロール | 対象 | アクション | 結果 |
|--------|------|-------------|------|
| applicant | 自分の申請 | view | ✅ OK |
| applicant | 他人の申請 | view | ❌ NG |
| applicant | 自分の申請 | submit/cancel | ✅ OK |
| applicant | 他人の申請 | submit/cancel | ❌ NG |
| applicant | 任意 | approve/reject | ❌ NG |
| approver | 任意 | view | ✅ OK |
| approver | 任意 | approve/reject | ✅ OK |
| admin | 任意 | 全操作 | ✅ OK |

### 13.3 Feature Test: AuthApiTest

| ケース | 操作 | 期待結果 |
|--------|------|----------|
| 正常系1 | 正しい認証情報でログイン | 200, ユーザー情報取得可能 |
| 正常系2 | ログアウト | 200, 以降のAPIで401 |
| 異常系1 | 誤ったパスワード | 401 |
| 異常系2 | 存在しないメール | 401 |
| 異常系3 | 未認証でAPI呼び出し | 401 |

### 13.4 Feature Test: ApprovalFlowApiTest

| ケース | 操作 | 期待結果 |
|--------|------|----------|
| 正常系1 | draft → submit → approve | 各ステップで正常遷移 |
| 正常系2 | draft → submit → reject("理由") | rejected, コメント保存 |
| 正常系3 | pending → cancel | cancelled |
| 正常系4 | 一覧API status=pending | pending のみ取得 |
| 正常系5 | 一覧API status指定なし | 全件取得 |
| 異常系1 | applicantがapprove | 403 FORBIDDEN |
| 異常系2 | 他人の申請を編集 | 403 FORBIDDEN |
| 異常系3 | reject時コメント空 | 422 REJECT_COMMENT_REQUIRED |
| 異常系4 | 不正なstatus指定 | 400 or 空配列 |

---

## 14. 実装順（開発手順）

| ステップ | 内容 | 備考 |
|-----------|------|------|
| ① | Laravel Sanctum セットアップ | 認証基盤 |
| ② | DBマイグレーション作成 | users, approval_requests, approval_events |
| ③ | Eloquentモデル定義・リレーション追加 | User, ApprovalRequest, ApprovalEvent |
| ④ | AuthController + LoginRequest 実装 | ログイン/ログアウト |
| ⑤ | AuthorizationService 実装 | 権限判定ロジック |
| ⑥ | WorkflowService 実装 | 状態遷移ロジック |
| ⑦ | ApprovalRequestController + FormRequest 実装 | CRUD + アクションAPI |
| ⑧ | Unitテスト実装 | WorkflowServiceTest, AuthorizationServiceTest |
| ⑨ | Featureテスト実装 | AuthApiTest, ApprovalFlowApiTest |
| ⑩ | Seeder作成 | テスト用ユーザー・申請データ |
| ⑪ | Vue + TypeScript + Pinia 環境構築 | フロントエンド基盤 |
| ⑫ | APIクライアント作成（axios + 型定義） | http.ts, auth.ts, approval.ts |
| ⑬ | Auth Store + Login画面 実装 | 認証UI |
| ⑭ | Requests Store + 一覧/詳細/編集画面 実装 | 申請UI |
| ⑮ | JSON接続確認・動作通し | E2E確認 |
| ⑯ | README作成 | 環境構築手順、状態図、curl例 |

---

## 15. 評価ポイント

- 状態遷移と権限チェックをロジック層で明確に分離している
- イベント履歴を別テーブルに保持して正規化を維持
- RESTful API + JSON通信でフロント分離
- 統一的なエラーレスポンス設計
- Laravel Sanctum による適切な認証実装
- テスト（単体・結合）で業務ロジックの正当性を担保
- TypeScript + Pinia で型安全なフロントエンド
- 権限に応じた閲覧範囲の制御

---

## 16. 追加拡張案（提出後の発展）

| 機能 | 説明 |
|------|------|
| 多段承認 | approval_steps テーブルを追加して順次承認 |
| 承認者指定 | 申請ごとに特定の承認者を指定 |
| 通知連携 | Slackやメール通知 |
| コメントスレッド | 承認時にコメント履歴を表示 |
| PDF出力 | 承認済み申請の帳票生成 |
| 申請テンプレート | 定型申請のテンプレート機能 |

---

## 17. 環境構築手順

```bash
# 1. リポジトリクローン
git clone <repository-url>
cd backend_code_sample

# 2. PHP依存パッケージインストール
composer install

# 3. Node.js依存パッケージインストール
npm install

# 4. 環境設定
cp .env.example .env
php artisan key:generate

# 5. データベース作成・マイグレーション
php artisan migrate

# 6. シードデータ投入（オプション）
php artisan db:seed

# 7. 開発サーバー起動
php artisan serve    # バックエンド（http://localhost:8000）
npm run dev          # フロントエンド（Vite）
```

### テスト用アカウント（Seeder実行後）

| ロール | メール | パスワード |
|--------|--------|------------|
| admin | admin@example.com | password |
| approver | approver@example.com | password |
| applicant | applicant@example.com | password |

---

## 18. API動作確認例（curl）

```bash
# CSRFトークン取得
curl -c cookies.txt http://localhost:8000/sanctum/csrf-cookie

# ログイン
curl -b cookies.txt -c cookies.txt \
  -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email": "applicant@example.com", "password": "password"}'

# 申請作成
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"title": "備品購入申請", "content": "モニター2台の購入"}'

# 申請一覧取得
curl -b cookies.txt \
  http://localhost:8000/api/approval-requests

# 申請提出
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests/1/submit

# ログアウト
curl -b cookies.txt \
  -X POST http://localhost:8000/api/logout
```

---

**このアプリは「状態管理・承認ロジック・権限分離・認証」をテーマにした軽量業務システムです。**
適切なセキュリティ設計と明確なAPI仕様により、企業の提出課題として十分な完成度を持っています。
