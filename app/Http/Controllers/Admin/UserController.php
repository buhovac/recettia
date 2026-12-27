<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Tier;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateUserTierRequest;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    private const PER_PAGE = 50;

    /**
     * List the users with their tier and what they used this month.
     */
    public function index(AiQuota $quota): Response
    {
        $users = User::query()->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE);
        $used = $quota->usedByEach($users->getCollection());

        return Inertia::render('admin/Users', [
            'users' => $users->getCollection()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => $user->is_admin,
                'tier' => $user->tier->value,
                'used' => $used[$user->id] ?? 0,
                'limit' => $quota->limitFor($user),
                'has_custom_limit' => ! $user->is_admin && $user->ai_quota_monthly !== null,
            ])->values(),
            'pagination' => [
                'total' => $users->total(),
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
            ],
            'tiers' => array_map(fn (Tier $tier): array => [
                ...$tier->toOption(),
                'quota' => $tier->monthlyQuota(),
            ], Tier::cases()),
        ]);
    }

    /**
     * Change the tier only: the admin role is never touched here, so an admin
     * cannot lock themselves out.
     */
    public function updateTier(UpdateUserTierRequest $request, User $user): RedirectResponse
    {
        $old = $user->tier;
        $new = $request->tier();

        // Set by hand: tier is not mass assignable.
        $user->tier = $new;
        $user->save();

        // Warning, not info: production keeps nothing below (LOG_LEVEL=warning), and /legal promises this line.
        Log::warning('User tier changed', [
            'admin_id' => $request->user()?->id,
            'user_id' => $user->id,
            'old' => $old->value,
            'new' => $new->value,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Offre {$new->label()} enregistrée pour {$user->name}."]);

        return back(fallback: route('admin.users'));
    }
}
