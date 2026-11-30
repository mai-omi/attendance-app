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
    public function __construct(protected LoginRateLimiter $limiter)
    {
    }

    public function create(): View
    {
        return view('admin.admin-login');
    }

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

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
