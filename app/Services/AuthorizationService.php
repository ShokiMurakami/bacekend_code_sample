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
