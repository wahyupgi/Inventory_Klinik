<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdatePreferencesRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ])->save();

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
