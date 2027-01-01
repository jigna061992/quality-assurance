<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\CurrentIndustry;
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
        return [
            'name' => fake()->name(),
            'industry_template_id' => fn () => app(CurrentIndustry::class)->id(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'approval_status' => 'approved',
            'account_status' => 'active',
        ];
    }

    /**
     * Registered, but not approved yet.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['approval_status' => 'pending', 'account_status' => 'pending']);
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
