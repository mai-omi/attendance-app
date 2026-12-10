<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Force a JSON response for every exception on api/* paths, not just
     * ones the client explicitly asked for via an Accept header — an external
     * API client that omits Accept: application/json would otherwise get an
     * HTML redirect for a ValidationException or AuthenticationException.
     */
    protected function shouldReturnJson($request, Throwable $e)
    {
        return $request->is('api/*') || parent::shouldReturnJson($request, $e);
    }

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (NotFoundHttpException $e, Request $request): ?JsonResponse {
            // Route-model-binding failures surface here as a NotFoundHttpException
            // wrapping the original ModelNotFoundException (Laravel's
            // prepareException() converts it before renderable callbacks run) — only
            // handle that case, not a genuinely unmatched route.
            if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['error' => '勤怠情報が見つかりませんでした。'], 404);
            }

            return null;
        });

        $this->renderable(function (AccessDeniedHttpException $e, Request $request): ?JsonResponse {
            // $this->authorize() throws AuthorizationException, which
            // prepareException() converts to this (status-less) exception,
            // wrapping the original as $e->getPrevious(), before renderable
            // callbacks run — same pattern as the ModelNotFoundException case above.
            if ($request->is('api/*') && $e->getPrevious() instanceof AuthorizationException) {
                return response()->json(['error' => 'この操作を実行する権限がありません。'], 403);
            }

            return null;
        });
    }
}
