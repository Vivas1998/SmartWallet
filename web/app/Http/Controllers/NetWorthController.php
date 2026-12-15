<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\AdvanceBalances;
use App\Actions\Reports\BuildNetWorth;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class NetWorthController extends Controller
{
    public function __invoke(Request $request, Project $project, BuildNetWorth $calculator): View
    {
        $this->authorize('view', $project);
        $request->validate(['archived' => ['sometimes', 'boolean']]);

        return view('projects.net-worth', [
            'project' => $project,
            'worth' => $calculator->handle($project, $request->boolean('archived'), $request->user()),
        ]);
    }

    public function advances(Request $request, Project $project, AdvanceBalances $balances): RedirectResponse
    {
        $this->authorize('view', $project);
        $request->validate(['include_advances' => ['required', 'boolean'], 'archived' => ['sometimes', 'boolean']]);
        $balances->setNetWorthPreference($project, $request->user(), $request->boolean('include_advances'));

        return to_route('net-worth.show', $request->boolean('archived') ? [$project, 'archived' => 1] : [$project])
            ->with('status', 'Preferencia de patrimonio guardada solo para ti en este proyecto.');
    }
}
