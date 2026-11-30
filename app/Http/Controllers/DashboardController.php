<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show the home page. Every user sees it, so it gets no dollar amounts.
     */
    public function __invoke(#[CurrentUser] User $user, AiQuota $quota, AiSpend $spend): Response
    {
        return Inertia::render('Dashboard', [
            'quota' => $quota->summaryFor($user),
            'budgetExhausted' => $spend->budgetExhausted(),
        ]);
    }
}
