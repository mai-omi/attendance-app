<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait GuardsAdmin
{
    /**
     * Asserts the logged-in user is an admin, used by shared routes that
     * branch on role (e.g. `AttendanceController@show`/`@update`).
     *
     * @param  Request  $request  the current HTTP request.
     * @return User the authenticated admin user.
     *
     * @throws HttpException (403) when the user is not an admin.
     */
    private function adminOnly(Request $request): User
    {
        $user = $request->user();

        if (! $user->isAdmin()) {
            throw new HttpException(403, 'この操作を実行する権限がありません。');
        }

        return $user;
    }
}
