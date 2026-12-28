<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionNotIdle
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public static function formatDuration(int $minutes): string
    {
        $minutes = max(1, $minutes);

        if ($minutes < 60) {
            return "{$minutes} menit";
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($remainingMinutes === 0) {
            return "{$hours} jam";
        }

        return "{$hours} jam {$remainingMinutes} menit";
    }

    public static function expiredMessage(?int $minutes = null): string
    {
        $resolvedMinutes = max(1, $minutes ?? (int) config('session.idle_timeout', 360));
        $duration = self::formatDuration($resolvedMinutes);

        return "Sesi Anda berakhir otomatis karena tidak ada aktivitas selama {$duration}. Silakan masuk kembali.";
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $timeoutMinutes = max(1, (int) config('session.idle_timeout', 360));
        $timeoutSeconds = $timeoutMinutes * 60;
        $lastActivity = $request->session()->get('auth.last_activity_at');
        $now = now()->timestamp;

        if (is_numeric($lastActivity) && ($now - (int) $lastActivity) >= $timeoutSeconds) {
            $user->clearAuthzCache();

            $this->auditLogger->log(
                event: 'auth.logout',
                auditable: $user,
                reason: 'Session idle timeout',
                actor: $user,
            );

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = self::expiredMessage($timeoutMinutes);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'expired' => true,
                ], 401);
            }

            return redirect()
                ->route('login')
                ->with('warning', $message);
        }

        $request->session()->put('auth.last_activity_at', $now);

        return $next($request);
    }
}
