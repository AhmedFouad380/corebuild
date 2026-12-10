<?php

namespace App\Http\Controllers;

use App\Models\Estimate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Printable estimate (the browser's "Save as PDF" gives the PDF, with proper Arabic shaping).
 * ?internal=1 adds the risk breakdown, for users who can issue estimates.
 */
class EstimatePrintController extends Controller
{
    public function __invoke(Request $request, Estimate $estimate): View
    {
        Gate::authorize('view', $estimate);

        $internal = $request->boolean('internal') && $request->user()->can('create_estimates');

        return view('estimates.print', [
            'estimate' => $estimate->load(['project.client', 'items.materials', 'issuer', 'decider']),
            'internal' => $internal,
        ]);
    }
}
