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
