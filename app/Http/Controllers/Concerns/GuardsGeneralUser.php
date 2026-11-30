<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait GuardsGeneralUser
{
    private function generalUser(Request $request): User
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            throw new HttpException(403, 'この操作を実行する権限がありません。');
        }

        return $user;
    }
}
