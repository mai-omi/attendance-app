<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * メール認証機能は一般ユーザーの会員登録フローだけが対象（管理者はダミーデータで
 * 直接作成され、Fortifyの/registerを経由しない）。PreferAdminGuardがデフォルトの
 * ガードをadminに切り替えている状態だと、素のEnsureEmailIsVerifiedはガードを
 * 指定できず管理者も対象にしてしまい、email_verified_atが未設定の管理者アカウント
 * を復帰不能にロックアウトしてしまうため、role判定で管理者だけ先に素通りさせる。
 */
class EnsureGeneralUserEmailIsVerified
{
    /**
     * @param  Request  $request  the current HTTP request.
     * @param  Closure  $next  the next middleware/handler in the pipeline.
     * @return Response the next handler's response, or a redirect to the email-verification notice.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isAdmin()) {
            return $next($request);
        }

        return app(EnsureEmailIsVerified::class)->handle($request, $next);
    }
}
