<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_page_renders(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_valid_login_with_username_authenticates_and_writes_audit_log(): void
    {
        $user = User::factory()->create([
            'username' => 'perawat1',
            'password' => 'SecretPass123',
            'is_active' => true,
        ]);
        $user->assignRole('perawat');

        $response = $this->post('/login', [
            'username' => 'PERAWAT1',
            'password' => 'SecretPass123',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login',
            'user_id' => $user->id,
        ]);
    }

    public function test_invalid_login_fails_and_logs_audit_event(): void
    {
        $user = User::factory()->create([
            'username' => 'perawat1',
            'password' => 'SecretPass123',
        ]);
        $user->assignRole('perawat');

        $response = $this->from('/login')->post('/login', [
            'username' => 'perawat1',
            'password' => 'WrongPassword',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHasErrors('username');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.failed',
            'reason' => 'Invalid credentials',
        ]);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'username' => 'nonaktif1',
            'password' => 'SecretPass123',
            'is_active' => false,
        ]);
        $user->assignRole('perawat');

        $response = $this->from('/login')->post('/login', [
            'username' => 'nonaktif1',
            'password' => 'SecretPass123',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHasErrors('username');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.failed',
            'user_id' => $user->id,
            'reason' => 'Inactive user attempted login',
        ]);
    }

    public function test_deactivated_authenticated_user_is_logged_out_by_middleware(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole('perawat');

        $response = $this->actingAs($user)->get('/dashboard');

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHas('error');
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $username = 'bruteforce1';
        User::factory()->create([
            'username' => $username,
            'password' => 'CorrectPassword123',
        ]);

        $throttleKey = strtolower($username).'|127.0.0.1';
        RateLimiter::clear($throttleKey);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', [
                'username' => $username,
                'password' => 'WrongPassword',
            ])->assertSessionHasErrors('username');
        }

        $response = $this->from('/login')->post('/login', [
            'username' => $username,
            'password' => 'WrongPassword',
        ]);

        $response->assertSessionHasErrors('username');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan login',
            (string) session('errors')->first('username')
        );
        $this->assertSame(5, AuditLog::query()->where('event', 'auth.failed')->count());
    }

    public function test_logout_invalidates_session_and_writes_audit_log(): void
    {
        $user = User::factory()->create();
        $user->assignRole('perawat');

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/login');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'user_id' => $user->id,
        ]);
    }
}
