<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalFlowApiTest extends TestCase
{
    use RefreshDatabase;

    private User $applicant;
    private User $otherApplicant;
    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicant = User::factory()->create([
            'role' => User::ROLE_APPLICANT,
        ]);

        $this->otherApplicant = User::factory()->create([
            'role' => User::ROLE_APPLICANT,
        ]);

        $this->approver = User::factory()->create([
            'role' => User::ROLE_APPROVER,
        ]);
    }

    // ==================== 申請作成 テスト ====================

    public function test_user_can_create_approval_request(): void
    {
        $response = $this->actingAs($this->applicant)
            ->postJson('/api/approval-requests', [
                'title' => '備品購入申請',
                'content' => 'モニター2台の購入申請です。',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'message' => '申請を作成しました',
                'data' => [
                    'title' => '備品購入申請',
                    'status' => 'draft',
                ],
            ]);

        $this->assertDatabaseHas('approval_requests', [
            'title' => '備品購入申請',
            'applicant_id' => $this->applicant->id,
            'status' => 'draft',
        ]);
    }

    public function test_create_validation_requires_title_and_content(): void
    {
        $response = $this->actingAs($this->applicant)
            ->postJson('/api/approval-requests', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'content']);
    }

    // ==================== 申請一覧 テスト ====================

    public function test_applicant_can_only_see_own_requests(): void
    {
        ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'title' => '自分の申請',
        ]);

        ApprovalRequest::factory()->create([
            'applicant_id' => $this->otherApplicant->id,
            'title' => '他人の申請',
        ]);

        $response = $this->actingAs($this->applicant)
            ->getJson('/api/approval-requests');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('自分の申請', $response->json('data.0.title'));
    }

    public function test_approver_can_see_all_requests(): void
    {
        ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
        ]);

        ApprovalRequest::factory()->create([
            'applicant_id' => $this->otherApplicant->id,
        ]);

        $response = $this->actingAs($this->approver)
            ->getJson('/api/approval-requests');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_can_filter_requests_by_status(): void
    {
        ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->applicant)
            ->getJson('/api/approval-requests?status=pending');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('pending', $response->json('data.0.status'));
    }

    // ==================== 申請詳細 テスト ====================

    public function test_applicant_can_view_own_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
        ]);

        $response = $this->actingAs($this->applicant)
            ->getJson("/api/approval-requests/{$request->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['id', 'title', 'content', 'status', 'applicant'],
            ]);
    }

    public function test_applicant_cannot_view_others_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->otherApplicant->id,
        ]);

        $response = $this->actingAs($this->applicant)
            ->getJson("/api/approval-requests/{$request->id}");

        $response->assertStatus(403);
    }

    // ==================== 申請更新 テスト ====================

    public function test_applicant_can_update_own_draft_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($this->applicant)
            ->putJson("/api/approval-requests/{$request->id}", [
                'title' => '更新後のタイトル',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'title' => '更新後のタイトル',
                ],
            ]);
    }

    public function test_applicant_cannot_update_pending_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->applicant)
            ->putJson("/api/approval-requests/{$request->id}", [
                'title' => '更新後のタイトル',
            ]);

        $response->assertStatus(403);
    }

    // ==================== 申請提出 テスト ====================

    public function test_applicant_can_submit_own_draft_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$request->id}/submit");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'status' => 'pending',
                ],
            ]);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'action' => 'submitted',
        ]);
    }

    public function test_applicant_cannot_submit_others_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->otherApplicant->id,
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        $response = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$request->id}/submit");

        $response->assertStatus(403);
    }

    // ==================== 承認 テスト ====================

    public function test_approver_can_approve_pending_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->approver)
            ->postJson("/api/approval-requests/{$request->id}/approve", [
                'comment' => '承認します',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'status' => 'approved',
                ],
            ]);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'action' => 'approved',
            'comment' => '承認します',
        ]);
    }

    public function test_applicant_cannot_approve_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$request->id}/approve");

        $response->assertStatus(403);
    }

    // ==================== 却下 テスト ====================

    public function test_approver_can_reject_pending_request_with_comment(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->approver)
            ->postJson("/api/approval-requests/{$request->id}/reject", [
                'comment' => '予算オーバーのため却下',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'status' => 'rejected',
                ],
            ]);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $request->id,
            'action' => 'rejected',
            'comment' => '予算オーバーのため却下',
        ]);
    }

    public function test_reject_requires_comment(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->approver)
            ->postJson("/api/approval-requests/{$request->id}/reject", []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['comment']);
    }

    // ==================== キャンセル テスト ====================

    public function test_applicant_can_cancel_own_pending_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$request->id}/cancel");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'status' => 'cancelled',
                ],
            ]);
    }

    public function test_applicant_cannot_cancel_approved_request(): void
    {
        $request = ApprovalRequest::factory()->create([
            'applicant_id' => $this->applicant->id,
            'status' => ApprovalRequest::STATUS_APPROVED,
        ]);

        $response = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$request->id}/cancel");

        $response->assertStatus(403);
    }

    // ==================== 完全フロー テスト ====================

    public function test_complete_approval_flow(): void
    {
        // 1. 申請作成
        $createResponse = $this->actingAs($this->applicant)
            ->postJson('/api/approval-requests', [
                'title' => 'テスト申請',
                'content' => 'テスト内容',
            ]);

        $createResponse->assertStatus(201);
        $requestId = $createResponse->json('data.id');

        // 2. 申請提出
        $submitResponse = $this->actingAs($this->applicant)
            ->postJson("/api/approval-requests/{$requestId}/submit");

        $submitResponse->assertStatus(200)
            ->assertJson(['data' => ['status' => 'pending']]);

        // 3. 承認
        $approveResponse = $this->actingAs($this->approver)
            ->postJson("/api/approval-requests/{$requestId}/approve", [
                'comment' => '承認します',
            ]);

        $approveResponse->assertStatus(200)
            ->assertJson(['data' => ['status' => 'approved']]);

        // イベント履歴確認
        $this->assertDatabaseHas('approval_events', [
            'request_id' => $requestId,
            'action' => 'submitted',
        ]);

        $this->assertDatabaseHas('approval_events', [
            'request_id' => $requestId,
            'action' => 'approved',
        ]);
    }
}
