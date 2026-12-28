<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionNotIdle;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'expiredMessage' => $request->boolean('expired')
                ? EnsureSessionNotIdle::expiredMessage()
                : null,
        ]);
    }

    public function store(LoginRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $user = $request->authenticate($auditLogger);

        $request->session()->regenerate();
        $request->session()->put('auth.last_activity_at', now()->timestamp);
        $user->clearAuthzCache();

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $auditLogger->log(
            event: 'auth.login',
            auditable: $user,
            newValues: ['username' => $user->username],
            actor: $user,
        );

        return redirect()->intended(route('dashboard'));
    }

    public function keepAlive(): HttpResponse
    {
        return response()->noContent();
    }

    public function destroy(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $user = $request->user();
        $isIdle = $request->input('reason') === 'idle';

        if ($user) {
            $user->clearAuthzCache();
            $auditLogger->log(
                event: 'auth.logout',
                auditable: $user,
                reason: $isIdle ? 'Session idle timeout' : null,
                actor: $user,
            );
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($isIdle) {
            return redirect()
                ->route('login')
                ->with('warning', EnsureSessionNotIdle::expiredMessage());
        }

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar.');
    }
}
