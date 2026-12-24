<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_profile_page_renders(): void
    {
        $user = User::factory()->create();
        $user->assignRole('perawat');

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Profile/Edit'));
    }

    public function test_user_can_update_profile_and_audit_log_is_written(): void
    {
        $user = User::factory()->create([
            'name' => 'Perawat Lama',
            'username' => 'perawat_lama',
            'email' => 'lama@klinik.local',
            'job_title' => 'Perawat Klinik',
        ]);
        $user->assignRole('perawat');

        $response = $this->actingAs($user)
            ->from('/profile')
            ->put('/profile', [
                'name' => 'Perawat Baru',
                'username' => 'perawat_baru',
                'email' => 'baru@klinik.local',
                'phone' => '081234567890',
                'job_title' => 'Perawat Senior',
            ]);

        $response->assertRedirect('/profile')
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Perawat Baru', $user->name);
        $this->assertSame('perawat_baru', $user->username);
        $this->assertSame('baru@klinik.local', $user->email);
        $this->assertSame('081234567890', $user->phone);
        $this->assertSame('Perawat Senior', $user->job_title);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'profile.updated',
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_update_password_with_correct_current_password(): void
    {
        $user = User::factory()->create([
            'password' => 'OldPassword123',
        ]);
        $user->assignRole('perawat');

        $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'WrongOldPass',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->from('/profile')
            ->put('/profile/password', [
                'current_password' => 'OldPassword123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'profile.password_changed',
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_persist_theme_and_sidebar_preferences(): void
    {
        $user = User::factory()->create([
            'preferences' => ['theme' => 'light', 'sidebar_collapsed' => false],
        ]);
        $user->assignRole('perawat');

        $this->actingAs($user)
            ->patch('/profile/preferences', [
                'theme' => 'dark',
                'sidebar_collapsed' => true,
            ])
            ->assertRedirect();

        $freshPrefs = $user->fresh()->preferences;
        $this->assertSame('dark', $freshPrefs['theme']);
        $this->assertTrue($freshPrefs['sidebar_collapsed']);
    }
}
