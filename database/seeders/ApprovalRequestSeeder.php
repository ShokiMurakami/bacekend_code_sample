<?php

namespace Database\Seeders;

use App\Models\ApprovalEvent;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

class ApprovalRequestSeeder extends Seeder
{
    public function run(): void
    {
        $applicant = User::where('email', 'applicant@example.com')->first();
        $approver = User::where('email', 'approver@example.com')->first();

        // 下書き申請
        ApprovalRequest::create([
            'applicant_id' => $applicant->id,
            'title' => '備品購入申請（下書き）',
            'content' => 'キーボードの購入申請です。',
            'status' => ApprovalRequest::STATUS_DRAFT,
        ]);

        // 申請中
        $pendingRequest = ApprovalRequest::create([
            'applicant_id' => $applicant->id,
            'title' => '出張申請',
            'content' => '大阪出張の申請です。',
            'status' => ApprovalRequest::STATUS_PENDING,
        ]);

        ApprovalEvent::create([
            'request_id' => $pendingRequest->id,
            'actor_id' => $applicant->id,
            'action' => ApprovalEvent::ACTION_SUBMITTED,
            'created_at' => now(),
        ]);

        // 承認済み
        $approvedRequest = ApprovalRequest::create([
            'applicant_id' => $applicant->id,
            'title' => '休暇申請',
            'content' => '有給休暇の申請です。',
            'status' => ApprovalRequest::STATUS_APPROVED,
        ]);

        ApprovalEvent::create([
            'request_id' => $approvedRequest->id,
            'actor_id' => $applicant->id,
            'action' => ApprovalEvent::ACTION_SUBMITTED,
            'created_at' => now()->subHour(),
        ]);

        ApprovalEvent::create([
            'request_id' => $approvedRequest->id,
            'actor_id' => $approver->id,
            'action' => ApprovalEvent::ACTION_APPROVED,
            'comment' => '承認します',
            'created_at' => now(),
        ]);

        // 却下
        $rejectedRequest = ApprovalRequest::create([
            'applicant_id' => $applicant->id,
            'title' => '備品購入申請（却下）',
            'content' => '高額モニターの購入申請です。',
            'status' => ApprovalRequest::STATUS_REJECTED,
        ]);

        ApprovalEvent::create([
            'request_id' => $rejectedRequest->id,
            'actor_id' => $applicant->id,
            'action' => ApprovalEvent::ACTION_SUBMITTED,
            'created_at' => now()->subHour(),
        ]);

        ApprovalEvent::create([
            'request_id' => $rejectedRequest->id,
            'actor_id' => $approver->id,
            'action' => ApprovalEvent::ACTION_REJECTED,
            'comment' => '予算オーバーのため却下',
            'created_at' => now(),
        ]);
    }
}
