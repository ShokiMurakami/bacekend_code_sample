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
