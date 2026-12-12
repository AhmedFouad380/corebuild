<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Project;
use App\Services\Statements\StatementDocument;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Account statements on their own page, for printing (the browser's "Save as PDF" gives the
 * PDF with proper Arabic shaping), or as an Excel file with ?format=xlsx.
 */
class StatementPrintController extends Controller
{
    public function project(Request $request, Project $project)
    {
        abort_unless(StatementDocument::canViewStatements($request->user()) && $request->user()->canAccessProject($project), 403);

        $document = StatementDocument::project($project->load('client'), $this->date($request, 'from'), $this->date($request, 'to'));

        return $request->query('format') === 'xlsx'
            ? $document->excel('كشف حساب مشروع '.$project->name)
            : view('statements.print', ['document' => $document]);
    }

    public function client(Request $request, Client $client)
    {
        $projects = Project::query()->visibleTo($request->user())->where('client_id', $client->id)->orderBy('name')->pluck('name', 'id')->all();

        abort_unless(StatementDocument::canViewStatements($request->user()) && $projects !== [], 403);

        $document = StatementDocument::client($client, $projects, $request->integer('project') ?: null, $this->date($request, 'from'), $this->date($request, 'to'));

        return $request->query('format') === 'xlsx'
            ? $document->excel('كشف حساب عميل '.$client->name)
            : view('statements.print', ['document' => $document]);
    }

    private function date(Request $request, string $key): ?CarbonImmutable
    {
        $value = $request->query($key);

        return is_string($value) && filled($value) ? rescue(fn () => CarbonImmutable::parse($value)->startOfDay(), null, false) : null;
    }
}
