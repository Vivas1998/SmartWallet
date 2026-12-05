<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildNetWorth;
use App\Models\Project;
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
            'worth' => $calculator->handle($project, $request->boolean('archived')),
        ]);
    }
}
