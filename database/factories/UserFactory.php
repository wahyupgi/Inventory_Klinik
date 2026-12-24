<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rawUsername = Str::lower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', fake()->unique()->userName()));
        if (strlen($rawUsername) < 3) {
            $rawUsername = 'user'.fake()->unique()->numberBetween(100, 99999);
        }

        return [
            'name' => fake()->name(),
            'username' => $rawUsername,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone' => null,
            'job_title' => 'Perawat Klinik',
            'is_active' => true,
            'preferences' => ['theme' => 'light', 'sidebar_collapsed' => false],
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
