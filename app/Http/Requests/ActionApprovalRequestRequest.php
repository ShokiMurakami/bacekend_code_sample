<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActionApprovalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.max' => 'コメントは1000文字以内で入力してください',
        ];
    }
}
