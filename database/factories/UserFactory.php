<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->numerify('##########'),
            'curp' => strtoupper(fake()->bothify('????######???????#')),
            'rfc' => strtoupper(fake()->bothify('????######???')),
            'email' => fake()->unique()->safeEmail(),
            'role' => 'carrier',
            'active' => true,
            'password' => static::$password ??= Hash::make('password'),
            'address' => fake()->address(),
            'emergency_contact' => fake()->name(),
            'emergency_contact_phone' => fake()->numerify('##########'),
            'emergency_contact_relationship' => fake()->randomElement([
                'Esposa', 'Esposo', 'Madre', 'Padre', 'Hermano', 'Hermana', 'Hijo', 'Hija',
            ]),
            'remember_token' => Str::random(10),
            'last_login_at' => null,
            'last_login_ip' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin']);
    }

    public function coordinator(): static
    {
        return $this->state(fn () => ['role' => 'coordinator']);
    }

    public function carrier(): static
    {
        return $this->state(fn () => ['role' => 'carrier']);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }

    /**
     * Indicate that the user has logged in before.
     */
    public function loggedIn(): static
    {
        return $this->state(fn () => [
            'last_login_at' => now(),
            'last_login_ip' => fake()->ipv4(),
        ]);
    }
}
