# 実装フェーズ3: WorkflowService・ApprovalRequestController

## 概要

| ステップ | 内容 | 成果物 |
|----------|------|--------|
| ⑥ | WorkflowService 実装 | 状態遷移ロジック |
| ⑦ | ApprovalRequestController + FormRequest 実装 | CRUD + アクションAPI |

---

## ⑥ WorkflowService 実装

### 6.1 設計方針

WorkflowService は **状態遷移のロジック** を担当するサービスクラスです。

**責務：**
- 申請の状態を変更する（draft → pending → approved/rejected/cancelled）
- 状態変更時に ApprovalEvent（履歴）を記録する
- トランザクションで整合性を保証する

**責務外：**
- 権限チェック（AuthorizationService が担当）
- バリデーション（FormRequest が担当）

### 6.2 状態遷移図

```
          submit()        approve()
[draft] ─────────► [pending] ─────────► [approved]
   │                   │
   │ cancel()          │ reject()
   ▼                   ▼
[cancelled] ◄───── [pending]
                       │
                       │ cancel()
                       ▼
                 [cancelled]
```

### 6.3 サービスクラス作成

**ファイル**: `app/Services/WorkflowService.php`

```php
<?php

namespace App\Services;

use App\Models\ApprovalEvent;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkflowService
{
    /**
     * 申請を提出する（draft → pending）
     *
     * @param ApprovalRequest $approvalRequest 対象の申請
     * @param User $actor 実行者（申請者本人）
     * @return ApprovalRequest 更新後の申請
     */
    public function submit(ApprovalRequest $approvalRequest, User $actor): ApprovalRequest
    {
        return DB::transaction(function () use ($approvalRequest, $actor) {
            $approvalRequest->update([
                'status' => ApprovalRequest::STATUS_PENDING,
            ]);

            $this->recordEvent(
                $approvalRequest,
                $actor,
                ApprovalEvent::ACTION_SUBMITTED
            );

            return $approvalRequest->fresh();
        });
    }

    /**
     * 申請を承認する（pending → approved）
     *
     * @param ApprovalRequest $approvalRequest 対象の申請
     * @param User $actor 実行者（承認者）
     * @param string|null $comment 承認コメント（任意）
     * @return ApprovalRequest 更新後の申請
     */
    public function approve(
        ApprovalRequest $approvalRequest,
        User $actor,
        ?string $comment = null
    ): ApprovalRequest {
        return DB::transaction(function () use ($approvalRequest, $actor, $comment) {
            $approvalRequest->update([
                'status' => ApprovalRequest::STATUS_APPROVED,
            ]);

            $this->recordEvent(
                $approvalRequest,
                $actor,
                ApprovalEvent::ACTION_APPROVED,
                $comment
            );

            return $approvalRequest->fresh();
        });
    }

    /**
     * 申請を却下する（pending → rejected）
     *
     * @param ApprovalRequest $approvalRequest 対象の申請
     * @param User $actor 実行者（承認者）
     * @param string $comment 却下理由（必須）
     * @return ApprovalRequest 更新後の申請
     */
    public function reject(
        ApprovalRequest $approvalRequest,
        User $actor,
        string $comment
    ): ApprovalRequest {
        return DB::transaction(function () use ($approvalRequest, $actor, $comment) {
            $approvalRequest->update([
                'status' => ApprovalRequest::STATUS_REJECTED,
            ]);

            $this->recordEvent(
                $approvalRequest,
                $actor,
                ApprovalEvent::ACTION_REJECTED,
                $comment
            );

            return $approvalRequest->fresh();
        });
    }

    /**
     * 申請をキャンセルする（draft/pending → cancelled）
     *
     * @param ApprovalRequest $approvalRequest 対象の申請
     * @param User $actor 実行者（申請者本人）
     * @param string|null $comment キャンセル理由（任意）
     * @return ApprovalRequest 更新後の申請
     */
    public function cancel(
        ApprovalRequest $approvalRequest,
        User $actor,
        ?string $comment = null
    ): ApprovalRequest {
        return DB::transaction(function () use ($approvalRequest, $actor, $comment) {
            $approvalRequest->update([
                'status' => ApprovalRequest::STATUS_CANCELLED,
            ]);

            $this->recordEvent(
                $approvalRequest,
                $actor,
                ApprovalEvent::ACTION_CANCELLED,
                $comment
            );

            return $approvalRequest->fresh();
        });
    }

    /**
     * イベント（履歴）を記録する
     *
     * @param ApprovalRequest $approvalRequest 対象の申請
     * @param User $actor 実行者
     * @param string $action アクション種別
     * @param string|null $comment コメント
     * @return ApprovalEvent 作成されたイベント
     */
    private function recordEvent(
        ApprovalRequest $approvalRequest,
        User $actor,
        string $action,
        ?string $comment = null
    ): ApprovalEvent {
        return ApprovalEvent::create([
            'request_id' => $approvalRequest->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'comment' => $comment,
            'created_at' => now(),
        ]);
    }
}
```

### 6.4 設計ポイント

| ポイント | 説明 |
|----------|------|
| トランザクション | `DB::transaction()` で状態変更とイベント記録をアトミックに |
| 単一責任 | 状態遷移のみを担当、権限チェックはしない |
| イベント記録 | 全ての状態変更で履歴を残す（監査対応） |
| 却下理由必須 | `reject()` は `$comment` を必須引数に |
| fresh() 返却 | 更新後の最新データを返す |

---

## ⑦ ApprovalRequestController + FormRequest 実装

### 7.1 FormRequest 作成

#### 7.1.1 StoreApprovalRequestRequest（新規作成用）

```bash
php artisan make:request StoreApprovalRequestRequest
```

**ファイル**: `app/Http/Requests/StoreApprovalRequestRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 認証済みユーザーなら誰でも申請作成可能
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です',
            'title.max' => 'タイトルは200文字以内で入力してください',
            'content.required' => '内容は必須です',
        ];
    }
}
```

#### 7.1.2 UpdateApprovalRequestRequest（更新用）

```bash
php artisan make:request UpdateApprovalRequestRequest
```

**ファイル**: `app/Http/Requests/UpdateApprovalRequestRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'content' => ['sometimes', 'required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です',
            'title.max' => 'タイトルは200文字以内で入力してください',
            'content.required' => '内容は必須です',
        ];
    }
}
```

#### 7.1.3 RejectApprovalRequestRequest（却下用）

```bash
php artisan make:request RejectApprovalRequestRequest
```

**ファイル**: `app/Http/Requests/RejectApprovalRequestRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'comment' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.required' => '却下理由は必須です',
            'comment.max' => 'コメントは1000文字以内で入力してください',
        ];
    }
}
```

#### 7.1.4 ActionApprovalRequestRequest（承認・キャンセル用）

```bash
php artisan make:request ActionApprovalRequestRequest
```

**ファイル**: `app/Http/Requests/ActionApprovalRequestRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActionApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.max' => 'コメントは1000文字以内で入力してください',
        ];
    }
}
```

### 7.2 ベースコントローラー修正

**ファイル**: `app/Http/Controllers/Controller.php`

403 レスポンスを共通化するため、ベースコントローラーにメソッドを追加します。

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * 権限エラーレスポンス
     */
    protected function forbiddenResponse(string $message = 'この操作を行う権限がありません'): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'FORBIDDEN',
                'message' => $message,
                'details' => [],
            ],
        ], 403);
    }
}
```

### 7.3 コントローラー作成

```bash
php artisan make:controller ApprovalRequestController
```

**ファイル**: `app/Http/Controllers/ApprovalRequestController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActionApprovalRequestRequest;
use App\Http\Requests\RejectApprovalRequestRequest;
use App\Http\Requests\StoreApprovalRequestRequest;
use App\Http\Requests\UpdateApprovalRequestRequest;
use App\Models\ApprovalRequest;
use App\Services\AuthorizationService;
use App\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApprovalRequestController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
        private WorkflowService $workflowService
    ) {}

    /**
     * 申請一覧取得
     * GET /api/approval-requests
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = ApprovalRequest::with('applicant');

        // applicant は自分の申請のみ、approver/admin は全件
        if ($user->isApplicant()) {
            $query->byApplicant($user->id);
        }

        // status フィルタ（任意）
        if ($request->has('status')) {
            $query->status($request->input('status'));
        }

        $requests = $query->orderBy('created_at', 'desc')->paginate(15);

        return response()->json([
            'data' => $requests->items(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    /**
     * 申請詳細取得
     * GET /api/approval-requests/{id}
     */
    public function show(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        $user = $request->user();

        if (!$this->authorizationService->canView($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $approvalRequest->load(['applicant', 'events.actor']);

        return response()->json([
            'data' => $approvalRequest,
        ]);
    }

    /**
     * 申請作成（下書き）
     * POST /api/approval-requests
     */
    public function store(StoreApprovalRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $approvalRequest = ApprovalRequest::create([
            'applicant_id' => $request->user()->id,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        return response()->json([
            'data' => $approvalRequest,
            'message' => '申請を作成しました',
        ], 201);
    }

    /**
     * 申請更新（下書きのみ）
     * PUT /api/approval-requests/{id}
     */
    public function update(
        UpdateApprovalRequestRequest $request,
        ApprovalRequest $approvalRequest
    ): JsonResponse {
        $user = $request->user();

        if (!$this->authorizationService->canEdit($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $approvalRequest->update($request->validated());

        return response()->json([
            'data' => $approvalRequest->fresh(),
            'message' => '申請を更新しました',
        ]);
    }

    /**
     * 申請提出
     * POST /api/approval-requests/{id}/submit
     */
    public function submit(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        $user = $request->user();

        if (!$this->authorizationService->canSubmit($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $approvalRequest = $this->workflowService->submit($approvalRequest, $user);

        return response()->json([
            'data' => $approvalRequest,
            'message' => '申請を提出しました',
        ]);
    }

    /**
     * 申請承認
     * POST /api/approval-requests/{id}/approve
     */
    public function approve(
        ActionApprovalRequestRequest $request,
        ApprovalRequest $approvalRequest
    ): JsonResponse {
        $user = $request->user();

        if (!$this->authorizationService->canApprove($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $validated = $request->validated();
        $comment = $validated['comment'] ?? null;
        $approvalRequest = $this->workflowService->approve($approvalRequest, $user, $comment);

        return response()->json([
            'data' => $approvalRequest,
            'message' => '申請を承認しました',
        ]);
    }

    /**
     * 申請却下
     * POST /api/approval-requests/{id}/reject
     */
    public function reject(
        RejectApprovalRequestRequest $request,
        ApprovalRequest $approvalRequest
    ): JsonResponse {
        $user = $request->user();

        if (!$this->authorizationService->canReject($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $validated = $request->validated();
        $approvalRequest = $this->workflowService->reject($approvalRequest, $user, $validated['comment']);

        return response()->json([
            'data' => $approvalRequest,
            'message' => '申請を却下しました',
        ]);
    }

    /**
     * 申請キャンセル
     * POST /api/approval-requests/{id}/cancel
     */
    public function cancel(
        ActionApprovalRequestRequest $request,
        ApprovalRequest $approvalRequest
    ): JsonResponse {
        $user = $request->user();

        if (!$this->authorizationService->canCancel($user, $approvalRequest)) {
            return $this->forbiddenResponse();
        }

        $validated = $request->validated();
        $comment = $validated['comment'] ?? null;
        $approvalRequest = $this->workflowService->cancel($approvalRequest, $user, $comment);

        return response()->json([
            'data' => $approvalRequest,
            'message' => '申請をキャンセルしました',
        ]);
    }
}
```

### 7.4 API ルート設定

**ファイル**: `routes/api.php`

```php
<?php

use App\Http\Controllers\ApprovalRequestController;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// 認証不要
Route::post('/login', [AuthController::class, 'login']);

// 認証必要
Route::middleware('auth:sanctum')->group(function () {
    // 認証
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // 申請 CRUD
    Route::apiResource('approval-requests', ApprovalRequestController::class)
        ->only(['index', 'show', 'store', 'update']);

    // 申請アクション
    Route::post('/approval-requests/{approval_request}/submit', [ApprovalRequestController::class, 'submit']);
    Route::post('/approval-requests/{approval_request}/approve', [ApprovalRequestController::class, 'approve']);
    Route::post('/approval-requests/{approval_request}/reject', [ApprovalRequestController::class, 'reject']);
    Route::post('/approval-requests/{approval_request}/cancel', [ApprovalRequestController::class, 'cancel']);
});
```

### 7.5 確認コマンド

```bash
php artisan route:list --path=api
```

期待される出力：
```
POST       api/login ................................................ AuthController@login
POST       api/logout ............................................... AuthController@logout
GET|HEAD   api/user ................................................. AuthController@user
GET|HEAD   api/approval-requests .................................... ApprovalRequestController@index
POST       api/approval-requests .................................... ApprovalRequestController@store
GET|HEAD   api/approval-requests/{approval_request} ................. ApprovalRequestController@show
PUT|PATCH  api/approval-requests/{approval_request} ................. ApprovalRequestController@update
POST       api/approval-requests/{approval_request}/submit .......... ApprovalRequestController@submit
POST       api/approval-requests/{approval_request}/approve ......... ApprovalRequestController@approve
POST       api/approval-requests/{approval_request}/reject .......... ApprovalRequestController@reject
POST       api/approval-requests/{approval_request}/cancel .......... ApprovalRequestController@cancel
```

---

## 実装チェックリスト

### ⑥ WorkflowService
- [ ] `app/Services/WorkflowService.php` 作成
- [ ] `submit()` メソッド実装（draft → pending）
- [ ] `approve()` メソッド実装（pending → approved）
- [ ] `reject()` メソッド実装（pending → rejected、理由必須）
- [ ] `cancel()` メソッド実装（draft/pending → cancelled）
- [ ] `recordEvent()` プライベートメソッド実装

### ⑦ ApprovalRequestController + FormRequest
- [ ] `app/Http/Controllers/Controller.php` に `forbiddenResponse()` 追加
- [ ] `php artisan make:request StoreApprovalRequestRequest` 実行
- [ ] `php artisan make:request UpdateApprovalRequestRequest` 実行
- [ ] `php artisan make:request RejectApprovalRequestRequest` 実行
- [ ] `php artisan make:request ActionApprovalRequestRequest` 実行
- [ ] 各 FormRequest にバリデーションルール記述
- [ ] `php artisan make:controller ApprovalRequestController` 実行
- [ ] コントローラーに DI（AuthorizationService, WorkflowService）
- [ ] CRUD メソッド実装（index, show, store, update）
- [ ] アクションメソッド実装（submit, approve, reject, cancel）
- [ ] `routes/api.php` にルート追加
- [ ] `php artisan route:list --path=api` で確認

---

## 動作確認（curl）

### 申請作成
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"title": "備品購入申請", "content": "モニター2台の購入申請です。"}'
```

### 申請一覧取得
```bash
curl -b cookies.txt \
  -H "Accept: application/json" \
  http://localhost:8000/api/approval-requests
```

### 申請一覧取得（status フィルタ）
```bash
curl -b cookies.txt \
  -H "Accept: application/json" \
  "http://localhost:8000/api/approval-requests?status=pending"
```

### 申請詳細取得
```bash
curl -b cookies.txt \
  -H "Accept: application/json" \
  http://localhost:8000/api/approval-requests/1
```

### 申請更新（下書きのみ）
```bash
curl -b cookies.txt \
  -X PUT http://localhost:8000/api/approval-requests/1 \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"title": "備品購入申請（修正）"}'
```

### 申請提出
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests/1/submit \
  -H "Accept: application/json"
```

### 申請承認
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests/1/approve \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"comment": "承認します"}'
```

### 申請却下
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests/1/reject \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"comment": "予算オーバーのため却下"}'
```

### 申請キャンセル
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/approval-requests/1/cancel \
  -H "Accept: application/json"
```

---

## 動作確認（Tinker）

```php
// WorkflowService のテスト
$workflowService = app(\App\Services\WorkflowService::class);

$applicant = \App\Models\User::where('role', 'applicant')->first();
$approver = \App\Models\User::where('role', 'approver')->first();

// 申請作成
$request = \App\Models\ApprovalRequest::create([
    'applicant_id' => $applicant->id,
    'title' => 'テスト申請',
    'content' => 'テスト内容',
    'status' => 'draft',
]);

// 提出
$request = $workflowService->submit($request, $applicant);
$request->status;  // 'pending'

// 承認
$request = $workflowService->approve($request, $approver, '承認します');
$request->status;  // 'approved'

// イベント確認
$request->events;  // submitted, approved の2件
```

---

## 設計ポイント

### 責務分離

| レイヤー | 責務 |
|----------|------|
| FormRequest | 入力バリデーション |
| Controller | リクエスト処理、レスポンス生成 |
| AuthorizationService | 権限チェック |
| WorkflowService | 状態遷移、イベント記録 |
| Model | データアクセス、リレーション |

### エラーハンドリング

| エラー種別 | 対応 |
|-----------|------|
| バリデーションエラー | FormRequest が自動で 422 を返す |
| 権限エラー | Controller で 403 FORBIDDEN を返す |
| 存在しないリソース | Laravel が自動で 404 を返す |

### DI（依存性注入）

コントローラーのコンストラクタで `AuthorizationService` と `WorkflowService` を注入：

```php
public function __construct(
    private AuthorizationService $authorizationService,
    private WorkflowService $workflowService
) {}
```

Laravel のサービスコンテナが自動解決するため、手動でのバインド登録は不要です。

---

## 次のステップ（フェーズ4）

| ステップ | 内容 |
|----------|------|
| ⑧ | Unit テスト実装（WorkflowServiceTest, AuthorizationServiceTest） |
| ⑨ | Feature テスト実装（AuthApiTest, ApprovalFlowApiTest） |
| ⑩ | Seeder 作成（テストデータ） |
