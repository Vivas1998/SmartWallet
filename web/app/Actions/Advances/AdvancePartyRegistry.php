<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Actions\Audit\RecordProjectAudit;
use App\Models\AdvanceParty;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdvancePartyRegistry
{
    public function __construct(private RecordProjectAudit $audit) {}

    public function create(Project $project, User $actor, mixed $name, string $field = 'name'): AdvanceParty
    {
        return DB::transaction(function () use ($project, $actor, $name, $field) {
            $current = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($actor)->authorize('recordMovements', $current);
            $party = $current->advanceParties()->create([
                'name' => $this->validatedName($name, $current, field: $field),
                'created_by_user_id' => $actor->id,
            ]);
            $this->audit->handle($current, $actor, 'advance_party', $party->id, 'created', null, $party->auditSnapshot());

            return $party;
        }, 3);
    }

    public function validatedName(mixed $value, Project $project, ?AdvanceParty $current = null, string $field = 'name'): string
    {
        $data = Validator::make([$field => $value], [$field => ['bail', 'required', 'string', 'max:120']], [
            $field.'.required' => 'Escribe el nombre de la persona o entidad.',
            $field.'.string' => 'El nombre debe ser un texto.',
            $field.'.max' => 'El nombre admite hasta 120 caracteres.',
        ])->validate();
        $name = Str::squish($data[$field]);
        if ($name === '') {
            throw ValidationException::withMessages([$field => 'Escribe el nombre de la persona o entidad.']);
        }
        $duplicate = $project->advanceParties()->where('name', $name)
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))->first();
        if ($duplicate) {
            throw ValidationException::withMessages([$field => $duplicate->archived_at
                ? 'Ya hay una ficha archivada con ese nombre. Un propietario o administrador puede reactivarla.'
                : 'Ya existe una persona o entidad con este nombre en el proyecto.']);
        }

        return $name;
    }
}
