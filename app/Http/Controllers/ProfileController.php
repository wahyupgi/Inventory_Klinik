<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdatePreferencesRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit');
    }

    public function update(UpdateProfileRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $oldValues = $user->only(['name', 'username', 'email', 'phone', 'job_title']);
        $validated = $request->validated();

        $user->fill($validated)->save();

        $auditLogger->log(
            event: 'profile.updated',
            auditable: $user,
            oldValues: $oldValues,
            newValues: $user->only(['name', 'username', 'email', 'phone', 'job_title']),
            actor: $user,
        );

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(UpdatePasswordRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => $request->validated('password'),
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        $sessionTable = (string) config('session.table', 'sessions');
        if (config('session.driver') === 'database' && Schema::hasTable($sessionTable)) {
            DB::connection(config('session.connection'))
                ->table($sessionTable)
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $auditLogger->log(
            event: 'profile.password_changed',
            auditable: $user,
            reason: 'User changed own password',
            actor: $user,
        );

        return back()->with('success', 'Password berhasil diperbarui.');
    }

    public function updatePreferences(UpdatePreferencesRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $preferences = array_merge(
            [
                'theme' => 'light',
                'sidebar_collapsed' => false,
                'kpi_period' => today()->format('Y-m'),
            ],
            $user->preferences ?? [],
            $request->validated(),
        );

        $user->forceFill([
            'preferences' => $preferences,
        ])->save();

        return back();
    }
}
