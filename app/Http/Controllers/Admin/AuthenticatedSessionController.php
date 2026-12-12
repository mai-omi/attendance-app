<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminLoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Fortify\LoginRateLimiter;

class AuthenticatedSessionController extends Controller
{
    public function __construct(protected LoginRateLimiter $limiter) {}

    /**
     * @return View the admin login screen.
     */
    public function create(): View
    {
        return view('admin.admin-login');
    }

    /**
     * Authenticates an admin against the `admin` guard, rate-limiting failed
     * attempts via Fortify's LoginRateLimiter.
     *
     * @param  AdminLoginRequest  $request  validated email/password credentials.
     * @return RedirectResponse to the admin attendance list on success.
     *
     * @throws ValidationException when throttled or the credentials are invalid.
     */
    public function store(AdminLoginRequest $request): RedirectResponse
    {
        if ($this->limiter->tooManyAttempts($request)) {
            throw ValidationException::withMessages([
                'email' => [trans('auth.throttle', [
                    'seconds' => $this->limiter->availableIn($request),
                ])],
            ]);
        }

        if (! Auth::guard('admin')->attempt([
            'email' => $request->string('email'),
            'password' => $request->string('password'),
            'role' => User::ROLE_ADMIN,
        ])) {
            $this->limiter->increment($request);

            throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]);
        }

        $this->limiter->clear($request);
        $request->session()->regenerate();

        return redirect('/admin/attendance/list');
    }

    /**
     * Logs the admin out of the `admin` guard and invalidates the session.
     *
     * @param  Request  $request  the current HTTP request/session.
     * @return RedirectResponse to the admin login screen.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
