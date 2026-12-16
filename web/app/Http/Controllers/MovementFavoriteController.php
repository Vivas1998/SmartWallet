<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\MovementFavorites;
use App\Actions\Movements\MovementFormOptions;
use App\Actions\Movements\PersonalMovementItem;
use App\Actions\Movements\PersonalMovementItems;
use App\Enums\PersonalMovementKind as Kind;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MovementFavoriteController extends Controller
{
    public function __construct(
        private readonly PersonalMovementItems $items,
        private readonly MovementFavorites $favorites,
        private readonly MovementFormOptions $options,
    ) {}

    public function index(Request $request, Project $project): View
    {
        $favorites = $this->items->list($project, $request->user(), Kind::Favorite);
        $options = $this->options->handle($project);

        return view('movements.favorites.index', [
            'project' => $project,
            'favorites' => $favorites,
            'reviews' => $favorites->mapWithKeys(fn ($item) => [$item->id => $this->options->review($item->payload, $options)]),
            'accounts' => $options['accounts']->keyBy('id'),
            'categories' => $options['categories']->keyBy('id'),
        ]);
    }

    public function create(Request $request, Project $project): View
    {
        $this->authorize('manageMovementFavorites', $project);
        $request->validate(['movement' => ['sometimes', 'integer', 'min:1']]);
        $seed = match (true) {
            $request->isMethod('post') => $this->favorites->fromForm($request),
            $request->has('movement') => $this->favorites->fromMovement($project, $request->integer('movement')),
            default => [],
        };

        return $this->editor($project, $seed);
    }

    public function edit(Request $request, Project $project, int $favorite): View
    {
        $item = $this->items->find($project, $request->user(), Kind::Favorite, $favorite);

        return $this->editor($project, $item->payload, $item);
    }

    private function editor(Project $project, array $seed, ?PersonalMovementItem $favorite = null): View
    {
        $options = $this->options->handle($project);

        return view('movements.favorites.form', [
            'project' => $project,
            'favorite' => $favorite,
            ...$options,
            ...$this->options->review($seed, $options),
        ]);
    }

    public function save(Request $request, Project $project, ?int $favorite = null): RedirectResponse
    {
        $this->authorize('manageMovementFavorites', $project);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'revision' => [$favorite !== null ? 'required' : 'prohibited', 'integer', 'min:1'],
        ], ['name.required' => 'Ponle un nombre al favorito.']);
        $payload = $this->favorites->payload($request, $project);
        if ($favorite === null) {
            $this->items->create($project, $request->user(), Kind::Favorite, $payload, $data['name']);
        } else {
            $this->items->update($project, $request->user(), Kind::Favorite, $favorite, (int) $data['revision'], $payload, $data['name']);
        }

        return to_route('movements.favorites.index', $project)->with('status', $favorite ? 'Favorito actualizado.' : 'Favorito guardado. Puedes usarlo cuando quieras.');
    }

    public function destroy(Request $request, Project $project, int $favorite): RedirectResponse
    {
        $this->authorize('manageMovementFavorites', $project);
        $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->items->delete($project, $request->user(), Kind::Favorite, $favorite, $request->integer('revision'));

        return to_route('movements.favorites.index', $project)->with('status', 'Favorito eliminado. Tus movimientos se conservan.');
    }
}
