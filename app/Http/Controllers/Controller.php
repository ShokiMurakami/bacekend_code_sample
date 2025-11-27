<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * 権限エラーレスポンス
     */
    protected function forbiddenResponse(string $message = 'この操作を行う権限がありません'): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'FORBIDDEN',
                'message' => $message,
                'details' => [],
            ],
        ], 403);
    }
}
