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

    // ==================== 定数 ====================

    public const ROLE_APPLICANT = 'applicant';
    public const ROLE_APPROVER = 'approver';
    public const ROLE_ADMIN = 'admin';

    public const ROLES = [
        self::ROLE_APPLICANT,
        self::ROLE_APPROVER,
        self::ROLE_ADMIN,
    ];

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
        return $this->role === self::ROLE_APPLICANT;
    }

    public function isApprover(): bool
    {
        return $this->role === self::ROLE_APPROVER;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function canApprove(): bool
    {
        return in_array($this->role, [self::ROLE_APPROVER, self::ROLE_ADMIN], true);
    }
}
