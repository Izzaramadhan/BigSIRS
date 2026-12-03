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
     * Standard users fail closed with no Master Data permissions by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'username' => fake()->unique()->userName(),
            'role' => User::ROLE_USER,
            'permissions' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Grant administrator role and full Master Data permissions.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_ADMIN,
            'permissions' => User::ADMIN_DEFAULT_PERMISSIONS,
        ]);
    }

    /**
     * Grant clinical role with Master Data lookup/options access only.
     */
    public function clinical(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_CLINICAL,
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
        ]);
    }

    /**
     * Grant an explicit list of permissions to the user.
     *
     * @param  array<int, string>  $permissions
     */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_USER,
            'permissions' => $permissions,
        ]);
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
