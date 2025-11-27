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
