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
