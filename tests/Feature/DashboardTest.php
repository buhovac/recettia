<?php

namespace Tests\Feature;

use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-30 12:00:00');
        config([
            'services.openrouter.budget_usd' => 0.5,
            'services.openrouter.quota_monthly' => 3,
        ]);
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_the_dashboard_shows_the_remaining_analyses_and_the_reset_date(): void
    {
        $user = User::factory()->create();
        $this->logCall($user);
        // Another user's call does not count.
        $this->logCall(User::factory()->create());

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('budgetExhausted', false)
                ->where('quota', [
                    'unlimited' => false,
                    'limit' => 3,
                    'used' => 1,
                    'remaining' => 2,
                    'resets_at' => '2026-12-01T00:00:00+00:00',
                    'resets_on' => '1er décembre 2026',
                    'tier' => ['value' => 'free', 'label' => 'Free'],
                ]));
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function customQuotas(): array
    {
        return [
            'custom limit' => [5, 1, 4],
            'used up' => [1, 1, 0],
            'limit of zero' => [0, 0, 0],
        ];
    }

    #[DataProvider('customQuotas')]
    public function test_the_dashboard_uses_the_limit_of_the_user(int $limit, int $calls, int $remaining): void
    {
        $user = User::factory()->create(['ai_quota_monthly' => $limit]);

        for ($i = 0; $i < $calls; $i++) {
            $this->logCall($user);
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('budgetExhausted', false)
                ->where('quota.unlimited', false)
                ->where('quota.limit', $limit)
                ->where('quota.used', $calls)
                ->where('quota.remaining', $remaining));
    }

    public function test_admins_are_unlimited(): void
    {
        // The stored limit is ignored for admins.
        $admin = User::factory()->create(['is_admin' => true, 'ai_quota_monthly' => 0]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.is_admin', true)
                ->where('budgetExhausted', false)
                ->where('quota.unlimited', true)
                ->where('quota.limit', null)
                ->where('quota.remaining', null));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function roles(): array
    {
        return ['user' => [false], 'admin' => [true]];
    }

    #[DataProvider('roles')]
    public function test_an_exhausted_budget_is_reported_to_everyone_without_amounts(bool $isAdmin): void
    {
        $this->logCall(null, '0.50000000');
        $user = User::factory()->create(['is_admin' => $isAdmin]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(function (AssertableInertia $page) {
                $page->where('budgetExhausted', true);

                // No other page prop, so no dollar amount: only the shared props remain.
                $this->assertEqualsCanonicalizing(
                    ['quota', 'budgetExhausted'],
                    array_values(array_diff(
                        array_keys($page->toArray()['props']),
                        ['errors', 'name', 'auth', 'aiDemoMode', 'sidebarOpen'],
                    )),
                );
                $this->assertEqualsCanonicalizing(
                    ['unlimited', 'limit', 'used', 'remaining', 'resets_at', 'resets_on', 'tier'],
                    array_keys($page->toArray()['props']['quota']),
                );
            });
    }

    public function test_the_budget_is_not_exhausted_just_below_the_cap(): void
    {
        $this->logCall(null, '0.49999999');

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('budgetExhausted', false));
    }

    private function logCall(?User $user, string $cost = '0.00100000'): void
    {
        AiCallLog::factory()->create([
            'user_id' => $user?->id,
            'cost_usd' => $cost,
            'outcome' => AiCallOutcome::Success,
            'error' => null,
        ]);
    }
}
