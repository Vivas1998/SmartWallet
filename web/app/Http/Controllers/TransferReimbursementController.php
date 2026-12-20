<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Advances\TransferReimbursements;
use App\Models\Movement;
use App\Models\Project;
use App\Support\Money;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TransferReimbursementController extends Controller
{
    public function __construct(private readonly TransferReimbursements $refunds) {}

    /** Se recibe el formulario ya validado por ProjectTransferController. */
    public function start(Request $request, Project $project, array $data): View
    {
        return $this->form($request, $project, $data + ['request_id' => (string) Str::uuid()]);
    }

    public function existing(Request $request, Project $project, Movement $movement): View|RedirectResponse
    {
        $this->authorize('recordMovements', $project);
        abort_unless($movement->project_id === $project->id && $movement->transfer_pair, 404);

        try {
            return $this->start($request, $project, ['movement_id' => $movement->id]);
        } catch (ValidationException $exception) {
            return to_route('project-transfers.index', $project)->withErrors($exception->errors());
        }
    }

    private function form(Request $request, Project $project, array $seed, ?ValidationException $error = null): View
    {
        $state = $this->refunds->prepare($project, $request->user(), $seed);
        if ($state['charge']) {
            return $this->preview($request, $project, $seed, [], $state);
        }

        return view('movements.reimbursement', [
            'project' => $project, ...$state, 'token' => $this->seal($request, $project, 'review', $seed),
            'values' => $error ? $request->except(['token', '_token']) : [],
            'errors' => $error ? (new ViewErrorBag)->put('default', $error->validator->errors()) : new ViewErrorBag,
        ]);
    }

    public function review(Request $request, Project $project): View|RedirectResponse
    {
        $seed = $this->open($request, $project, 'review');
        try {
            $data = $request->validate([
                'party_id' => ['required', 'integer', 'min:1'],
                'distribution' => ['required', 'in:auto,manual'],
                'parts' => ['exclude_unless:distribution,manual', 'required', 'array'],
                'parts.*' => ['nullable', 'string', Money::POSITIVE_AMOUNT_RULE],
                'consume_budget' => ['sometimes', 'boolean'],
                'budget_month' => ['exclude_unless:consume_budget,1', 'required', 'date_format:Y-m', 'after_or_equal:1000-01'],
                'category_id' => ['exclude_unless:consume_budget,1', 'required', 'integer', 'min:1'],
                'subcategory_id' => ['exclude_unless:consume_budget,1', 'nullable', 'integer', 'min:1'],
            ]);
            $state = $this->refunds->review($project, $request->user(), $seed, $data);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['movement']) || isset($exception->errors()['start_on'])) {
                return to_route('project-transfers.index', $project)->withErrors($exception->errors());
            }

            return $this->form($request, $project, $seed, $exception);
        }

        return $this->preview($request, $project, $seed, $data, $state);
    }

    private function preview(Request $request, Project $project, array $seed, array $data, array $state): View
    {
        $unlink = $state['charge'] !== null;
        $token = $this->seal($request, $project, 'confirm', [
            'seed' => $seed, 'data' => $data, 'snapshot' => $state['snapshot'], 'unlink' => $unlink,
        ]);

        return view('movements.reimbursement-review', compact('project', 'token', 'unlink') + $state);
    }

    public function confirm(Request $request, Project $project): RedirectResponse
    {
        $review = $this->open($request, $project, 'confirm');
        try {
            $date = $this->refunds->confirm($project, $request->user(), $review);
        } catch (ValidationException $exception) {
            return to_route('project-transfers.index', $project)->withErrors($exception->errors());
        }

        return to_route('project-transfers.index', [$project, 'from' => $date, 'to' => $date])
            ->with('status', $review['unlink'] ? 'Reembolso desvinculado. Se conservan ambos apuntes de la transferencia.'
                : 'Reembolso aplicado. Puedes consultar el reparto en Adelantos del proyecto de destino.');
    }

    /** El formulario de confirmación solo puede ejecutar la propuesta revisada por esta persona. */
    private function seal(Request $request, Project $project, string $step, array $data): string
    {
        return Crypt::encryptString(json_encode([
            'step' => $step, 'user' => $request->user()->id, 'project' => $project->id,
            'expires' => now()->addMinutes(30)->timestamp, 'data' => $data,
        ], JSON_THROW_ON_ERROR));
    }

    private function open(Request $request, Project $project, string $step): array
    {
        $this->authorize('recordMovements', $project);
        abort_unless(is_string($request->input('token')), 419);
        try {
            $payload = json_decode(Crypt::decryptString($request->input('token')), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(419);
        }
        abort_unless(($payload['step'] ?? null) === $step && $payload['user'] === $request->user()->id
            && $payload['project'] === $project->id && $payload['expires'] >= now()->timestamp, 419);

        return $payload['data'];
    }
}
