<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AiUsagePeriod;
use App\Http\Controllers\Controller;
use App\Services\AiUsage\AiUsageReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiUsageController extends Controller
{
    /**
     * Show what the model calls cost over the selected period.
     */
    public function __invoke(Request $request, AiUsageReport $report): Response
    {
        $request->validate(['period' => ['sometimes', Rule::enum(AiUsagePeriod::class)]]);

        $period = $request->enum('period', AiUsagePeriod::class) ?? AiUsagePeriod::Month;

        return Inertia::render('admin/AiUsage', [
            'period' => $period->value,
            ...$report->build($period),
        ]);
    }
}
