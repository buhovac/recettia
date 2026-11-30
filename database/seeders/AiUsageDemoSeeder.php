<?php

namespace Database\Seeders;

use App\Models\AiCallLog;
use App\Models\User;
use Database\Factories\AiCallLogFactory;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fake data for screenshots of the AI cost dashboard. Never runs in production.
 *
 *     php artisan db:seed --class=AiUsageDemoSeeder
 *
 * Admin login: demo-admin@example.test / demo-password-not-secret
 *
 * The fake calls land in the same table as real ones, so they count in the
 * totals and in the budget of the database they are added to.
 */
class AiUsageDemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'demo-admin@example.test';

    public const PASSWORD = 'demo-password-not-secret';

    public const CALLS = 150;

    private const USERS = ['Camille Démo', 'Sacha Démo', 'Noa Démo', 'Charlie Démo'];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('AiUsageDemoSeeder must never run in production.');
        }

        if (User::query()->where('email', self::ADMIN_EMAIL)->exists()) {
            $this->command->warn('The demo admin already exists: nothing was added.');

            return;
        }

        $users = [$this->createUser('Admin Démo', self::ADMIN_EMAIL, isAdmin: true)];

        foreach (self::USERS as $index => $name) {
            $users[] = $this->createUser($name, 'demo-user-'.($index + 1).'@example.test');
        }

        // The null entry stands for calls of a deleted user.
        $userIds = [...array_column($users, 'id'), null];

        for ($call = 0; $call < self::CALLS; $call++) {
            // Between now and 29 days ago, so every row is in the 30-day view.
            $createdAt = now()->subSeconds(fake()->numberBetween(0, 29 * 24 * 3600));

            AiCallLog::factory()->create([
                'user_id' => fake()->randomElement($userIds),
                // Lower than the factory range, to keep the total under the 0.50 USD budget.
                'cost_usd' => AiCallLogFactory::cost(0.0005, 0.004),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }

    private function createUser(string $name, string $email, bool $isAdmin = false): User
    {
        return User::factory()->create([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD,
            'is_admin' => $isAdmin,
        ]);
    }
}
