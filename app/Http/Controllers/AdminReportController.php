<?php

namespace App\Http\Controllers;

use App\Generations\AdminReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function __invoke(Request $request, AdminReport $report): Response
    {
        Gate::authorize('view-admin-report');

        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        $end = Date::parse($validated['end'] ?? now('UTC')->toDateString(), 'UTC');
        $start = Date::parse($validated['start'] ?? $end->subDays(13)->toDateString(), 'UTC');

        // Pixelforge's usage endpoint covers at most 92 days.
        if ($start->diffInDays($end) > 91) {
            $start = $end->subDays(91);
        }

        return Inertia::render('admin/Report', $report->build($start, $end));
    }
}
