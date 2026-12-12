<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait GuardsGeneralUser
{
    /**
     * Asserts the logged-in user is a general user (not an admin), used by
     * shared routes that branch on role (e.g. `AttendanceController@show`/`@update`).
     *
     * @param  Request  $request  the current HTTP request.
     * @return User the authenticated general user.
     *
     * @throws HttpException (403) when the user is an admin.
     */
    private function generalUser(Request $request): User
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            throw new HttpException(403, 'この操作を実行する権限がありません。');
        }

        return $user;
    }

    /**
     * Asserts the logged-in user is a general user who owns the given model,
     * so one user cannot view or act on another user's record by guessing its ID.
     *
     * @param  Request  $request  the current HTTP request.
     * @param  Model  $model  the model expected to belong to the user (must expose `user_id`).
     * @return User the authenticated, owning general user.
     *
     * @throws HttpException (403) when the user is an admin, (404) when they don't own $model.
     */
    private function generalUserOwning(Request $request, Model $model): User
    {
        $user = $this->generalUser($request);

        if ($model->user_id !== $user->id) {
            throw new HttpException(404);
        }

        return $user;
    }
}
