# 実装フェーズ1: 認証基盤・DB・モデル

## 環境情報

| 項目 | バージョン |
|------|-----------|
| Laravel | 12.x |
| Sanctum | 4.2 |
| PHP | 8.2+ |

---

## 概要

| ステップ | 内容 | 成果物 |
|----------|------|--------|
| ① | Laravel Sanctum セットアップ | 認証基盤の設定完了 |
| ② | DBマイグレーション作成 | 3つのマイグレーションファイル |
| ③ | Eloquentモデル定義 | User, ApprovalRequest, ApprovalEvent モデル |

---

## ① Laravel Sanctum セットアップ

### 現在の状態（確認済み）

- ✅ `laravel/sanctum` インストール済み（composer.json）
- ✅ `config/sanctum.php` 存在
- ✅ `.env` に `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` 設定済み

### 1.1 CORS 設定ファイル公開

```bash
php artisan config:publish cors
```

生成された `config/cors.php` を編集：

```php
<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,  // ← 必須：Cookie認証に必要
];
```

### 1.2 API ルートファイル作成

`routes/api.php` を新規作成：

```php
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
```

### 1.3 bootstrap/app.php 設定

`bootstrap/app.php` を編集：

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',       // ← 追加
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();               // ← 追加：Sanctum SPA認証
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
```

### 1.4 確認コマンド

```bash
php artisan config:clear
php artisan route:list --path=sanctum
php artisan route:list --path=api
```

期待される出力：
```
GET|HEAD  sanctum/csrf-cookie
GET|HEAD  api/user
```

---

## ② DBマイグレーション作成

### 2.1 既存マイグレーション確認

```bash
ls database/migrations/
```

Laravel 12 のデフォルト：
- `0001_01_01_000000_create_users_table.php`
- `0001_01_01_000001_create_cache_table.php`
- `0001_01_01_000002_create_jobs_table.php`

### 2.2 users テーブル修正

**ファイル**: `database/migrations/0001_01_01_000000_create_users_table.php`

`users` テーブル部分を修正（`role` カラム追加）：

```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('name', 120);
    $table->string('email')->unique();
    $table->timestamp('email_verified_at')->nullable();
    $table->string('password');
    $table->enum('role', ['applicant', 'approver', 'admin'])->default('applicant');  // ← 追加
    $table->rememberToken();
    $table->timestamps();
});
```

### 2.3 approval_requests テーブル作成

```bash
php artisan make:migration create_approval_requests_table
```

**ファイル**: `database/migrations/xxxx_xx_xx_xxxxxx_create_approval_requests_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')
                  ->constrained('users')
                  ->onDelete('cascade');
            $table->string('title', 200);
            $table->text('content');
            $table->enum('status', ['draft', 'pending', 'approved', 'rejected', 'cancelled'])
                  ->default('draft');
            $table->timestamps();

            // インデックス
            $table->index('status');
            $table->index(['applicant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
```

### 2.4 approval_events テーブル作成

```bash
php artisan make:migration create_approval_events_table
```

**ファイル**: `database/migrations/xxxx_xx_xx_xxxxxx_create_approval_events_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')
                  ->constrained('approval_requests')
                  ->onDelete('cascade');
            $table->foreignId('actor_id')
                  ->constrained('users')
                  ->onDelete('cascade');
            $table->enum('action', ['submitted', 'approved', 'rejected', 'cancelled', 'edited']);
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // インデックス
            $table->index('request_id');
            $table->index(['request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_events');
    }
};
```

### 2.5 マイグレーション実行

```bash
# 全テーブル再作成（開発環境）
php artisan migrate:fresh

# 確認
php artisan migrate:status
```

---

## ③ Eloquentモデル定義

### 3.1 User モデル修正

**ファイル**: `app/Models/User.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ==================== リレーション ====================

    public function approvalRequests(): HasMany
    {
        return $this->hasMany(ApprovalRequest::class, 'applicant_id');
    }

    public function approvalEvents(): HasMany
    {
        return $this->hasMany(ApprovalEvent::class, 'actor_id');
    }

    // ==================== ロール判定 ====================

    public function isApplicant(): bool
    {
        return $this->role === 'applicant';
    }

    public function isApprover(): bool
    {
        return $this->role === 'approver';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canApprove(): bool
    {
        return in_array($this->role, ['approver', 'admin'], true);
    }
}
```

### 3.2 ApprovalRequest モデル作成

```bash
php artisan make:model ApprovalRequest
```

**ファイル**: `app/Models/ApprovalRequest.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApprovalRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'applicant_id',
        'title',
        'content',
        'status',
    ];

    // ==================== 定数 ====================

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    // ==================== リレーション ====================

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ApprovalEvent::class, 'request_id')
                    ->orderBy('created_at', 'asc');
    }

    // ==================== 状態判定 ====================

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function isEditable(): bool
    {
        return $this->isDraft();
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_PENDING], true);
    }

    // ==================== スコープ ====================

    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByApplicant($query, int $userId)
    {
        return $query->where('applicant_id', $userId);
    }
}
```

### 3.3 ApprovalEvent モデル作成

```bash
php artisan make:model ApprovalEvent
```

**ファイル**: `app/Models/ApprovalEvent.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalEvent extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'actor_id',
        'action',
        'comment',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    // ==================== 定数 ====================

    public const ACTION_SUBMITTED = 'submitted';
    public const ACTION_APPROVED = 'approved';
    public const ACTION_REJECTED = 'rejected';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_EDITED = 'edited';

    public const ACTIONS = [
        self::ACTION_SUBMITTED,
        self::ACTION_APPROVED,
        self::ACTION_REJECTED,
        self::ACTION_CANCELLED,
        self::ACTION_EDITED,
    ];

    // ==================== リレーション ====================

    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
```

---

## 実装チェックリスト

### ① Sanctum セットアップ
- [ ] `php artisan config:publish cors` 実行
- [ ] `config/cors.php` の `supports_credentials` を `true` に変更
- [ ] `routes/api.php` 作成
- [ ] `bootstrap/app.php` に `api` ルート追加
- [ ] `bootstrap/app.php` に `$middleware->statefulApi()` 追加
- [ ] `php artisan route:list --path=sanctum` で確認

### ② マイグレーション
- [ ] `0001_01_01_000000_create_users_table.php` に `role` カラム追加
- [ ] `php artisan make:migration create_approval_requests_table` 実行
- [ ] `php artisan make:migration create_approval_events_table` 実行
- [ ] 各マイグレーションファイルにコード記述
- [ ] `php artisan migrate:fresh` 実行
- [ ] `php artisan migrate:status` で確認

### ③ モデル
- [ ] `app/Models/User.php` 修正（HasApiTokens、リレーション、ロール判定）
- [ ] `php artisan make:model ApprovalRequest` 実行
- [ ] `php artisan make:model ApprovalEvent` 実行
- [ ] 各モデルにコード記述

---

## 動作確認（Tinker）

```bash
php artisan tinker
```

```php
// ユーザー作成
$user = \App\Models\User::create([
    'name' => 'テスト太郎',
    'email' => 'test@example.com',
    'password' => bcrypt('password'),
    'role' => 'applicant',
]);

// 申請作成
$request = \App\Models\ApprovalRequest::create([
    'applicant_id' => $user->id,
    'title' => 'テスト申請',
    'content' => '申請内容です',
    'status' => 'draft',
]);

// イベント作成
$event = \App\Models\ApprovalEvent::create([
    'request_id' => $request->id,
    'actor_id' => $user->id,
    'action' => 'submitted',
    'created_at' => now(),
]);

// リレーション確認
$request->applicant->name;  // "テスト太郎"
$request->events->count();  // 1
$user->approvalRequests->count();  // 1
```

---

## 次のステップ（フェーズ2）

| ステップ | 内容 |
|----------|------|
| ④ | AuthController + LoginRequest 実装 |
| ⑤ | AuthorizationService 実装 |
| ⑥ | WorkflowService 実装 |
