<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Movements\BulkMovementSelection;
use App\Actions\Movements\ConfirmMovementBatch;
use App\Actions\Movements\MovementBatchReview;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MovementBatchController extends Controller
{
    public function __construct(private readonly BulkMovementSelection $selection) {}

    public function edit(Request $request, Project $project): View
    {
        $rows = $this->selection->rows($project, $request->user(), $request->all());

        return view('movements.batch.edit', [
            'rows' => $rows,
            ...$this->selection->options($project, $rows),
        ]);
    }

    public function preview(Request $request, Project $project, MovementBatchReview $reviews): View
    {
        return DB::transaction(function () use ($request, $project, $reviews) {
            $input = $request->only(['page_token', 'ids', 'changes']);
            $review = $reviews->build($project, $request->user(), $input);

            return view('movements.batch.preview', $review + [
                'project' => $project,
                'reviewToken' => $reviews->seal($project, $request->user(), $input, $review),
            ]);
        });
    }

    public function confirm(Request $request, Project $project, ConfirmMovementBatch $confirm): JsonResponse
    {
        if (array_diff(array_keys($request->all()), ['_token', 'review', 'accept_duplicates'])) {
            throw ValidationException::withMessages(['review' => 'Los cambios deben revisarse antes de confirmar.']);
        }
        $data = $request->validate([
            'review' => ['required', 'string'],
            'accept_duplicates' => ['sometimes', 'boolean'],
        ]);
        $result = $confirm->handle($project, $request->user(), $data['review'], $request->boolean('accept_duplicates'));

        $request->session()->flash('movement_batch', $result + ['project' => $project->id]);

        return response()->json($result);
    }
}
