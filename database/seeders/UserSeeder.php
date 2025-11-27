<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 管理者
        User::create([
            'name' => '管理者',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        // 承認者
        User::create([
            'name' => '承認者',
            'email' => 'approver@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_APPROVER,
        ]);

        // 申請者
        User::create([
            'name' => '申請者',
            'email' => 'applicant@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_APPLICANT,
        ]);
    }
}
