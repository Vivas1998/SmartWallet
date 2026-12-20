<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\MovementDrafts;
use App\Actions\Movements\MovementFormOptions;
use App\Actions\Movements\PersonalMovementItems;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\BudgetFundCycle;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MovementDraftController extends Controller
{
    public function __construct(
        private readonly PersonalMovementItems $items,
        private readonly MovementDrafts $drafts,
    ) {}

    public function index(Request $request, Project $project, MovementFormOptions $options): View
    {
        $drafts = $this->items->list($project, $request->user(), Kind::Draft);
        $selectors = $options->handle($project);
        $eventIds = $drafts->pluck('payload.event_id')->filter()->unique();
        if ($eventIds->isNotEmpty()) {
            $selectors['budgetEvents'] = $project->budgetEvents()->whereKey($eventIds->all())
                ->whereNull('archived_at')->whereNull('finished_at')->get(['id', 'name']);
        }
        $cycleIds = $drafts->pluck('payload.fund_cycle_id')->filter()->unique();
        if ($cycleIds->isNotEmpty()) {
            $selectors['fundCycles'] = BudgetFundCycle::query()->where('project_id', $project->id)->whereIn('id', $cycleIds)
                ->whereHas('fund', fn ($query) => $query->whereNull('archived_at'))->with('fund')->get(['id', 'fund_id']);
        }
        $reviews = $drafts->mapWithKeys(function ($draft) use ($options, $selectors) {
            $review = $options->review($draft->payload, $selectors);

            return [$draft->id => [
                'links' => collect([
                    ($selectors['budgetEvents'] ?? collect())->firstWhere('id', $draft->payload['event_id'] ?? null)?->name,
                    ($selectors['fundCycles'] ?? collect())->firstWhere('id', $draft->payload['fund_cycle_id'] ?? null)?->fund->name,
                ])->filter()->join(' · '),
                'missing' => $this->drafts->missing($review['defaults']),
                'unavailable' => $review['unavailable'],
            ]];
        });

        return view('movements.drafts.index', compact('project', 'drafts', 'reviews'));
    }

    public function save(Request $request, Project $project, ?int $draft = null): RedirectResponse
    {
        $payload = $this->drafts->payload($request);
        if ($draft === null) {
            $this->items->create($project, $request->user(), Kind::Draft, $payload);
        } else {
            $request->validate(['revision' => ['required', 'integer', 'min:1']]);
            $this->items->update($project, $request->user(), Kind::Draft, $draft, $request->integer('revision'), $payload);
        }

        return to_route('movements.drafts.index', $project)->with('status', 'Borrador guardado. Puedes retomarlo desde cualquier dispositivo.');
    }

    public function destroy(Request $request, Project $project, int $draft): RedirectResponse
    {
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->items->delete($project, $request->user(), Kind::Draft, $draft, $request->integer('revision'));

        return to_route('movements.drafts.index', $project)->with('status', 'Borrador descartado.');
    }
}
