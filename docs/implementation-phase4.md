# 実装フェーズ4: Unit テスト

## 概要

| ステップ | 内容 | 成果物 |
|----------|------|--------|
| ⑧ | Unit テスト実装 | WorkflowServiceTest, AuthorizationServiceTest |

---

## ⑧ Unit テスト実装

### 8.1 テスト環境確認

```bash
# PHPUnit がインストールされていることを確認
php artisan test --version

# テスト実行（既存テスト）
php artisan test
```

### 8.2 WorkflowServiceTest

**ファイル**: `tests/Unit/WorkflowServiceTest.php`

```php
<?php

namespace Tests\Unit;

use App\Models\ApprovalEvent;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowServiceTest extends TestCase
{
    use RefreshDatabase;

    private WorkflowService $workflowService;
    private User $applicant;
    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workflowService = new WorkflowService();

        $this->applicant = User::factory()->create([
            'role' => User::ROLE_APPLICANT,
        ]);

        $this->approver = User::factory()->create([
            'role' => User::ROLE_APPROVER,
        ]);
    }

    /**
     * ヘルパー: 指定ステータスの申請を作成
     */
    private function createRequest(string $status): ApprovalRequest
    {
        return ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => $status,
        ]);
    }

    // ==================== submit() テスト ====================

    public function test_submit_changes_status_from_draft_to_pending(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_DRAFT);

        $result = $this->workflowService->submit($request, $this->applicant);

        $this->assertEquals(ApprovalRequest::STATUS_PENDING, $result->status);
    }

    public function test_submit_creates_submitted_event(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_DRAFT);

        $this->workflowService->submit($request, $this->applicant);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'actor_id' => $this->applicant->id,
            'action' => ApprovalEvent::ACTION_SUBMITTED,
        ]);
    }

    // ==================== approve() テスト ====================

    public function test_approve_changes_status_from_pending_to_approved(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_PENDING);

        $result = $this->workflowService->approve($request, $this->approver);

        $this->assertEquals(ApprovalRequest::STATUS_APPROVED, $result->status);
    }

    public function test_approve_creates_approved_event_with_comment(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_PENDING);
        $comment = '承認します';

        $this->workflowService->approve($request, $this->approver, $comment);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'actor_id' => $this->approver->id,
            'action' => ApprovalEvent::ACTION_APPROVED,
            'comment' => $comment,
        ]);
    }

    // ==================== reject() テスト ====================

    public function test_reject_changes_status_from_pending_to_rejected(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_PENDING);

        $result = $this->workflowService->reject($request, $this->approver, '予算オーバー');

        $this->assertEquals(ApprovalRequest::STATUS_REJECTED, $result->status);
    }

    public function test_reject_creates_rejected_event_with_comment(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_PENDING);
        $comment = '予算オーバーのため却下';

        $this->workflowService->reject($request, $this->approver, $comment);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'actor_id' => $this->approver->id,
            'action' => ApprovalEvent::ACTION_REJECTED,
            'comment' => $comment,
        ]);
    }

    // ==================== cancel() テスト ====================

    public function test_cancel_changes_status_from_draft_to_cancelled(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_DRAFT);

        $result = $this->workflowService->cancel($request, $this->applicant);

        $this->assertEquals(ApprovalRequest::STATUS_CANCELLED, $result->status);
    }

    public function test_cancel_changes_status_from_pending_to_cancelled(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_PENDING);

        $result = $this->workflowService->cancel($request, $this->applicant);

        $this->assertEquals(ApprovalRequest::STATUS_CANCELLED, $result->status);
    }

    public function test_cancel_creates_cancelled_event(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_DRAFT);

        $this->workflowService->cancel($request, $this->applicant, 'キャンセル理由');

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'actor_id' => $this->applicant->id,
            'action' => ApprovalEvent::ACTION_CANCELLED,
            'comment' => 'キャンセル理由',
        ]);
    }

    // ==================== トランザクション テスト ====================

    public function test_submit_is_atomic(): void
    {
        $request = $this->createRequest(ApprovalRequest::STATUS_DRAFT);

        $this->workflowService->submit($request, $this->applicant);

        // 状態とイベントが両方更新されていること
        $this->assertEquals(ApprovalRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertEquals(1, $request->events()->count());
    }
}
```

### 8.3 AuthorizationServiceTest

**ファイル**: `tests/Unit/AuthorizationServiceTest.php`

```php
<?php

namespace Tests\Unit;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuthorizationService $authorizationService;
    private User $applicant;
    private User $otherApplicant;
    private User $approver;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->authorizationService = new AuthorizationService();

        $this->applicant = User::factory()->create([
            'role' => User::ROLE_APPLICANT,
        ]);

        $this->otherApplicant = User::factory()->create([
            'role' => User::ROLE_APPLICANT,
        ]);

        $this->approver = User::factory()->create([
            'role' => User::ROLE_APPROVER,
        ]);

        $this->admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
    }

    /**
     * ヘルパー: 指定ユーザー・ステータスの申請を作成
     */
    private function createRequest(User $applicant, string $status): ApprovalRequest
    {
        return ApprovalRequest::factory()->create([
            'applicant_id' => $applicant->id,
            'status' => $status,
        ]);
    }

    // ==================== canView() テスト ====================

    public function test_applicant_can_view_own_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertTrue($this->authorizationService->canView($this->applicant, $request));
    }

    public function test_applicant_cannot_view_others_request(): void
    {
        $request = $this->createRequest($this->otherApplicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canView($this->applicant, $request));
    }

    public function test_approver_can_view_any_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertTrue($this->authorizationService->canView($this->approver, $request));
    }

    public function test_admin_can_view_any_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertTrue($this->authorizationService->canView($this->admin, $request));
    }

    // ==================== canEdit() テスト ====================

    public function test_applicant_can_edit_own_draft_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertTrue($this->authorizationService->canEdit($this->applicant, $request));
    }

    public function test_applicant_cannot_edit_own_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertFalse($this->authorizationService->canEdit($this->applicant, $request));
    }

    public function test_applicant_cannot_edit_others_request(): void
    {
        $request = $this->createRequest($this->otherApplicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canEdit($this->applicant, $request));
    }

    // ==================== canSubmit() テスト ====================

    public function test_applicant_can_submit_own_draft_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertTrue($this->authorizationService->canSubmit($this->applicant, $request));
    }

    public function test_applicant_cannot_submit_own_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertFalse($this->authorizationService->canSubmit($this->applicant, $request));
    }

    public function test_applicant_cannot_submit_others_request(): void
    {
        $request = $this->createRequest($this->otherApplicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canSubmit($this->applicant, $request));
    }

    // ==================== canApprove() テスト ====================

    public function test_approver_can_approve_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertTrue($this->authorizationService->canApprove($this->approver, $request));
    }

    public function test_approver_cannot_approve_draft_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canApprove($this->approver, $request));
    }

    public function test_approver_cannot_approve_already_approved_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_APPROVED);

        $this->assertFalse($this->authorizationService->canApprove($this->approver, $request));
    }

    public function test_applicant_cannot_approve_any_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertFalse($this->authorizationService->canApprove($this->applicant, $request));
    }

    public function test_admin_can_approve_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertTrue($this->authorizationService->canApprove($this->admin, $request));
    }

    // ==================== canReject() テスト ====================

    public function test_approver_can_reject_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertTrue($this->authorizationService->canReject($this->approver, $request));
    }

    public function test_approver_cannot_reject_draft_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canReject($this->approver, $request));
    }

    public function test_applicant_cannot_reject_any_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertFalse($this->authorizationService->canReject($this->applicant, $request));
    }

    // ==================== canCancel() テスト ====================

    public function test_applicant_can_cancel_own_draft_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertTrue($this->authorizationService->canCancel($this->applicant, $request));
    }

    public function test_applicant_can_cancel_own_pending_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_PENDING);

        $this->assertTrue($this->authorizationService->canCancel($this->applicant, $request));
    }

    public function test_applicant_cannot_cancel_own_approved_request(): void
    {
        $request = $this->createRequest($this->applicant, ApprovalRequest::STATUS_APPROVED);

        $this->assertFalse($this->authorizationService->canCancel($this->applicant, $request));
    }

    public function test_applicant_cannot_cancel_others_request(): void
    {
        $request = $this->createRequest($this->otherApplicant, ApprovalRequest::STATUS_DRAFT);

        $this->assertFalse($this->authorizationService->canCancel($this->applicant, $request));
    }
}
```

### 8.4 Factory 作成

テストで使用する Factory を作成します。

#### ApprovalRequestFactory

```bash
php artisan make:factory ApprovalRequestFactory
```

**ファイル**: `database/factories/ApprovalRequestFactory.php`

```php
<?php

namespace Database\Factories;

use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ApprovalRequest>
 */
class ApprovalRequestFactory extends Factory
{
    protected $model = ApprovalRequest::class;

    public function definition(): array
    {
        return [
            'applicant_id' => User::factory(),
            'title' => fake()->sentence(3),
            'content' => fake()->paragraph(),
            'status' => ApprovalRequest::STATUS_DRAFT,
        ];
    }

    /**
     * 下書き状態
     */
    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);
    }

    /**
     * 申請中状態
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);
    }

    /**
     * 承認済み状態
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ApprovalRequest::STATUS_APPROVED,
        ]);
    }

    /**
     * 却下状態
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ApprovalRequest::STATUS_REJECTED,
        ]);
    }

    /**
     * キャンセル状態
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ApprovalRequest::STATUS_CANCELLED,
        ]);
    }
}
```

#### UserFactory 修正

**ファイル**: `database/factories/UserFactory.php`

既存の UserFactory に role 関連のメソッドを追加：

```php
<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => User::ROLE_APPLICANT,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * 申請者ロール
     */
    public function applicant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_APPLICANT,
        ]);
    }

    /**
     * 承認者ロール
     */
    public function approver(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_APPROVER,
        ]);
    }

    /**
     * 管理者ロール
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_ADMIN,
        ]);
    }
}
```

---

## 実装チェックリスト

### ⑧ Unit テスト
- [ ] `database/factories/ApprovalRequestFactory.php` 作成
- [ ] `database/factories/UserFactory.php` に role メソッド追加
- [ ] `tests/Unit/WorkflowServiceTest.php` 作成
- [ ] `tests/Unit/AuthorizationServiceTest.php` 作成
- [ ] `php artisan test --filter=WorkflowServiceTest` で確認
- [ ] `php artisan test --filter=AuthorizationServiceTest` で確認
- [ ] `php artisan test` で全テスト通過確認

---

## テスト実行コマンド

```bash
# 全テスト実行
php artisan test

# Unit テストのみ
php artisan test --testsuite=Unit

# 特定テストファイル
php artisan test --filter=WorkflowServiceTest
php artisan test --filter=AuthorizationServiceTest

# 特定テストメソッド
php artisan test --filter=test_submit_changes_status_from_draft_to_pending

# 詳細出力
php artisan test --verbose
```

---

## テストケース一覧

### WorkflowServiceTest（10件）

| メソッド | テスト内容 |
|----------|-----------|
| test_submit_changes_status_from_draft_to_pending | draft → pending |
| test_submit_creates_submitted_event | イベント記録確認 |
| test_approve_changes_status_from_pending_to_approved | pending → approved |
| test_approve_creates_approved_event_with_comment | コメント付きイベント |
| test_reject_changes_status_from_pending_to_rejected | pending → rejected |
| test_reject_creates_rejected_event_with_comment | 却下理由記録 |
| test_cancel_changes_status_from_draft_to_cancelled | draft → cancelled |
| test_cancel_changes_status_from_pending_to_cancelled | pending → cancelled |
| test_cancel_creates_cancelled_event | キャンセルイベント |
| test_submit_is_atomic | トランザクション確認 |

### AuthorizationServiceTest（18件）

| メソッド | テスト内容 |
|----------|-----------|
| test_applicant_can_view_own_request | 自分の申請閲覧可 |
| test_applicant_cannot_view_others_request | 他人の申請閲覧不可 |
| test_approver_can_view_any_request | 承認者は全件閲覧可 |
| test_admin_can_view_any_request | 管理者は全件閲覧可 |
| test_applicant_can_edit_own_draft_request | 自分のdraft編集可 |
| test_applicant_cannot_edit_own_pending_request | pending編集不可 |
| test_applicant_cannot_edit_others_request | 他人の申請編集不可 |
| test_applicant_can_submit_own_draft_request | 自分のdraft提出可 |
| test_applicant_cannot_submit_own_pending_request | pending提出不可 |
| test_applicant_cannot_submit_others_request | 他人の申請提出不可 |
| test_approver_can_approve_pending_request | 承認者はpending承認可 |
| test_approver_cannot_approve_draft_request | draft承認不可 |
| test_approver_cannot_approve_already_approved_request | 承認済み承認不可 |
| test_applicant_cannot_approve_any_request | 申請者は承認不可 |
| test_admin_can_approve_pending_request | 管理者はpending承認可 |
| test_approver_can_reject_pending_request | 承認者はpending却下可 |
| test_approver_cannot_reject_draft_request | draft却下不可 |
| test_applicant_cannot_reject_any_request | 申請者は却下不可 |
| test_applicant_can_cancel_own_draft_request | 自分のdraftキャンセル可 |
| test_applicant_can_cancel_own_pending_request | 自分のpendingキャンセル可 |
| test_applicant_cannot_cancel_own_approved_request | approved キャンセル不可 |
| test_applicant_cannot_cancel_others_request | 他人の申請キャンセル不可 |

---

## 次のステップ（フェーズ5）

| ステップ | 内容 |
|----------|------|
| ⑨ | Feature テスト実装（AuthApiTest, ApprovalFlowApiTest） |
| ⑩ | Seeder 作成（テストデータ） |
