<?php

namespace App\Http\Middleware;

use App\Models\SystemSetting;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $authz = $user
            ? $user->cachedAuthz()
            : ['roles' => [], 'permissions' => []];

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'job_title' => $user->job_title,
                    'is_active' => $user->is_active,
                    'preferences' => array_merge(
                        [
                            'theme' => 'light',
                            'sidebar_collapsed' => false,
                            'kpi_period' => today()->format('Y-m'),
                        ],
                        $user->preferences ?? [],
                    ),
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                ] : null,
                'roles' => $authz['roles'],
                'permissions' => $authz['permissions'],
            ],
            'activeWarehouse' => function () use ($user) {
                $warehouse = $user ? Warehouse::defaultActive() : null;

                return $warehouse ? [
                    'id' => $warehouse->id,
                    'code' => $warehouse->code,
                    'name' => $warehouse->name,
                    'address' => $warehouse->address,
                    'is_default' => $warehouse->is_default,
                ] : null;
            },
            'clinicSettings' => function (): array {
                $settings = SystemSetting::allCached();

                return [
                    'clinic_name' => (string) ($settings['clinic_name'] ?? 'Klinik Pabrik'),
                    'expiry_critical_days' => (int) ($settings['expiry_critical_days'] ?? 30),
                    'expiry_warning_days' => (int) ($settings['expiry_warning_days'] ?? 60),
                    'expiry_notice_days' => (int) ($settings['expiry_notice_days'] ?? 90),
                ];
            },
            'session' => [
                'idle_timeout_minutes' => max(1, (int) config('session.idle_timeout', 360)),
                'warning_seconds' => max(10, (int) config('session.idle_warning_seconds', 120)),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
        ];
    }
}
