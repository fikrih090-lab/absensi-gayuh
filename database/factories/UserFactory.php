<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_code' => 'EMP-'.strtoupper(fake()->unique()->bothify('###??')),
            'nik' => fake()->unique()->numerify('3171############'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('0812########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Employee,
            'division' => fake()->randomElement(['Engineering', 'Finance', 'Operasional', 'Sales', 'Human Resources']),
            'base_salary' => 5500000.00,
            'default_office_id' => OfficeLocation::factory(),
            'is_flexible_location' => false,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => UserRole::Admin,
            'division' => 'IT & Sistem',
        ]);
    }

    public function hrd(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => UserRole::Hrd,
            'division' => 'Human Resources',
        ]);
    }

    public function adminFinance(): static
    {
        return $this->state(fn (array $attributes): array => [
            'employee_code' => 'FIN-'.strtoupper(fake()->unique()->bothify('###??')),
            'role' => UserRole::AdminFinance,
            'division' => 'Finance',
        ]);
    }

    public function intern(): static
    {
        return $this->state(fn (array $attributes): array => [
            'employee_code' => 'PKL-'.strtoupper(fake()->unique()->bothify('###??')),
            'role' => UserRole::Intern,
            'division' => 'Magang & PKL',
        ]);
    }

    public function flexibleLocation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_flexible_location' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }
}
