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

    public function test_idle_user_is_automatically_logged_out_after_timeout(): void
    {
        $user = User::factory()->create([
            'username' => 'perawatidle',
            'password' => 'SecretPass123',
            'is_active' => true,
        ]);
        $user->assignRole('perawat');

        $this->post('/login', [
            'username' => 'perawatidle',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        $this->travel(361)->minutes();

        $response = $this->get('/dashboard');

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHas('warning');
        $this->assertStringContainsString('6 jam', (string) session('warning'));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'user_id' => $user->id,
            'reason' => 'Session idle timeout',
        ]);
    }

    public function test_active_user_within_timeout_stays_authenticated_and_refreshes_activity(): void
    {
        $user = User::factory()->create([
            'username' => 'perawataktif',
            'password' => 'SecretPass123',
            'is_active' => true,
        ]);
        $user->assignRole('perawat');

        $this->post('/login', [
            'username' => 'perawataktif',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        $this->travel(200)->minutes();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($user);

        $this->travel(200)->minutes();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_session_keep_alive_refreshes_idle_timer_and_returns_401_when_expired(): void
    {
        $user = User::factory()->create([
            'username' => 'perawatping',
            'password' => 'SecretPass123',
            'is_active' => true,
        ]);
        $user->assignRole('perawat');

        $this->post('/login', [
            'username' => 'perawatping',
            'password' => 'SecretPass123',
        ])->assertRedirect(route('dashboard'));

        $this->travel(300)->minutes();
        $this->postJson(route('session.keep-alive'))->assertNoContent();

        $this->travel(300)->minutes();
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($user);

        $this->travel(361)->minutes();
        $this->postJson(route('session.keep-alive'))
            ->assertUnauthorized()
            ->assertJson(['expired' => true]);
        $this->assertGuest();
    }

    public function test_logout_with_idle_reason_logs_idle_timeout_and_flashes_warning(): void
    {
        $user = User::factory()->create();
        $user->assignRole('perawat');

        $response = $this->actingAs($user)->post('/logout', [
            'reason' => 'idle',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'user_id' => $user->id,
            'reason' => 'Session idle timeout',
        ]);
    }

    public function test_login_page_passes_expired_message_when_expired_query_is_present(): void
    {
        $response = $this->get('/login?expired=1');

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('expiredMessage', fn ($value) => is_string($value) && str_contains($value, '6 jam'))
            );
    }

    public function test_security_headers_are_set_and_inactive_json_request_returns_403(): void
    {
        $loginResponse = $this->get('/login');
        $loginResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy');

        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole('perawat');

        $this->actingAs($inactive)
            ->getJson('/search/global?q=para')
            ->assertForbidden()
            ->assertJsonStructure(['message']);
        $this->assertGuest();
    }
}
