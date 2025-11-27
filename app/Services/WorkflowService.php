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
