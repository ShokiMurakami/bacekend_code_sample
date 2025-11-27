# 実装フェーズ2: 認証コントローラー・権限サービス

## 概要

| ステップ | 内容 | 成果物 |
|----------|------|--------|
| ④ | AuthController + LoginRequest 実装 | ログイン/ログアウトAPI |
| ⑤ | AuthorizationService 実装 | 権限判定ロジック |

---

## ④ AuthController + LoginRequest 実装

### 4.1 LoginRequest 作成

```bash
php artisan make:request LoginRequest
```

**ファイル**: `app/Http/Requests/LoginRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'メールアドレスは必須です',
            'email.email' => 'メールアドレスの形式が正しくありません',
            'password.required' => 'パスワードは必須です',
        ];
    }
}
```

### 4.2 AuthController 作成

```bash
php artisan make:controller AuthController
```

**ファイル**: `app/Http/Controllers/AuthController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * ログイン
     * POST /api/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'メールアドレスまたはパスワードが正しくありません',
                    'details' => [],
                ],
            ], 401);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'ログインしました',
            'user' => Auth::user(),
        ]);
    }

    /**
     * ログアウト
     * POST /api/logout
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'ログアウトしました',
        ]);
    }

    /**
     * 認証ユーザー取得
     * GET /api/user
     */
    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }
}
```

### 4.3 API ルート設定

**ファイル**: `routes/api.php`

```php
<?php

use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// 認証不要
Route::post('/login', [AuthController::class, 'login']);

// 認証必要
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
});
```

### 4.4 確認コマンド

```bash
php artisan route:list --path=api
```

期待される出力：
```
POST   api/login        AuthController@login
POST   api/logout       AuthController@logout
GET    api/user         AuthController@user
```

---

## ⑤ AuthorizationService 実装

### 5.1 サービスクラス作成

**ファイル**: `app/Services/AuthorizationService.php`

```php
<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\User;

class AuthorizationService
{
    /**
     * 申請を閲覧できるか
     */
    public function canView(User $user, ApprovalRequest $approvalRequest): bool
    {
        // approver/admin は全て閲覧可能
        if ($user->canApprove()) {
            return true;
        }

        // applicant は自分の申請のみ
        return $approvalRequest->applicant_id === $user->id;
    }

    /**
     * 申請を編集できるか（draft のみ、申請者本人のみ）
     */
    public function canEdit(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $approvalRequest->applicant_id === $user->id
            && $approvalRequest->isEditable();
    }

    /**
     * 申請を提出できるか（draft のみ、申請者本人のみ）
     */
    public function canSubmit(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $approvalRequest->applicant_id === $user->id
            && $approvalRequest->isDraft();
    }

    /**
     * 申請を承認できるか（pending のみ、approver/admin のみ）
     */
    public function canApprove(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $user->canApprove()
            && $approvalRequest->isPending();
    }

    /**
     * 申請を却下できるか（pending のみ、approver/admin のみ）
     */
    public function canReject(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $user->canApprove()
            && $approvalRequest->isPending();
    }

    /**
     * 申請をキャンセルできるか（draft/pending のみ、申請者本人のみ）
     */
    public function canCancel(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $approvalRequest->applicant_id === $user->id
            && $approvalRequest->isCancellable();
    }
}
```

### 5.2 サービスプロバイダー登録（任意）

シンプルにコントローラーで直接 `new` しても良いですが、DI する場合は `AppServiceProvider` に登録：

**ファイル**: `app/Providers/AppServiceProvider.php`

```php
use App\Services\AuthorizationService;

public function register(): void
{
    $this->app->singleton(AuthorizationService::class, function ($app) {
        return new AuthorizationService();
    });
}
```

---

## 実装チェックリスト

### ④ AuthController + LoginRequest
- [ ] `php artisan make:request LoginRequest` 実行
- [ ] `LoginRequest.php` にバリデーションルール記述
- [ ] `php artisan make:controller AuthController` 実行
- [ ] `AuthController.php` に login/logout/user メソッド記述
- [ ] `routes/api.php` にルート追加
- [ ] `php artisan route:list --path=api` で確認

### ⑤ AuthorizationService
- [ ] `app/Services/` ディレクトリ作成
- [ ] `AuthorizationService.php` 作成
- [ ] 各権限判定メソッド実装（canView, canEdit, canSubmit, canApprove, canReject, canCancel）

---

## 動作確認（curl）

### ログイン
```bash
# 1. CSRF トークン取得
curl -c cookies.txt http://localhost:8000/sanctum/csrf-cookie

# 2. ログイン
curl -b cookies.txt -c cookies.txt \
  -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email": "test@example.com", "password": "password"}'
```

### ユーザー情報取得
```bash
curl -b cookies.txt \
  -H "Accept: application/json" \
  http://localhost:8000/api/user
```

### ログアウト
```bash
curl -b cookies.txt \
  -X POST http://localhost:8000/api/logout \
  -H "Accept: application/json"
```

---

## 動作確認（Tinker）

```php
// AuthorizationService のテスト
$service = new \App\Services\AuthorizationService();

$applicant = \App\Models\User::where('role', 'applicant')->first();
$approver = \App\Models\User::where('role', 'approver')->first();

$request = \App\Models\ApprovalRequest::first();

// 閲覧権限
$service->canView($applicant, $request);  // 自分の申請なら true
$service->canView($approver, $request);   // true（approver は全て閲覧可）

// 承認権限
$service->canApprove($applicant, $request);  // false
$service->canApprove($approver, $request);   // pending なら true
```

---

## 次のステップ（フェーズ3）

| ステップ | 内容 |
|----------|------|
| ⑥ | WorkflowService 実装 |
| ⑦ | ApprovalRequestController + FormRequest 実装 |
