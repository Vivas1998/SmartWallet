<?php

declare(strict_types=1);

namespace App\Actions\Reports\Statistics;

use App\Enums\CategoryType;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialIndicator;
use App\Enums\MovementType;
use App\Models\Project;
use App\Models\StatisticsPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class StatisticsPreferences
{
    public const DEFAULTS = [
        'targets' => [],
        'fixed_category_ids' => [],
        'fixed_recurrence_ids' => [],
        'liquid_account_ids' => null,
    ];

    /** La consulta no crea preferencias. El modo automático incorpora las cuentas nuevas. */
    public function read(Project $project, User $user): array
    {
        Gate::forUser($user)->authorize('view', $project);
        $stored = StatisticsPreference::query()->where('project_id', $project->id)->where('user_id', $user->id)->first();
        $settings = $stored?->only(array_keys(self::DEFAULTS)) ?? self::DEFAULTS;

        return [
            ...$this->resolve($project, $settings),
            'automatic_liquidity' => $settings['liquid_account_ids'] === null,
        ];
    }

    /** Reemplazo completo. Las identidades siempre proceden del contexto autorizado. */
    public function save(Project $project, User $user, array $settings): void
    {
        DB::transaction(function () use ($project, $user, $settings) {
            $current = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::forUser($user)->authorize('view', $current);
            if ($current->isArchived()) {
                throw ValidationException::withMessages(['project' => 'El proyecto está archivado.']);
            }

            $this->validate($settings);
            $resolved = $this->resolve($current, $settings);
            foreach (['fixed_category_ids', 'fixed_recurrence_ids', 'liquid_account_ids'] as $key) {
                if ($settings[$key] !== null && count($resolved[$key]) !== count($settings[$key])) {
                    throw ValidationException::withMessages([$key => 'La selección contiene elementos no disponibles en este proyecto.']);
                }
            }

            $identity = ['project_id' => $current->id, 'user_id' => $user->id];
            if (array_replace(self::DEFAULTS, $settings) === self::DEFAULTS) {
                StatisticsPreference::query()->where($identity)->delete();

                return;
            }

            StatisticsPreference::query()->updateOrCreate($identity, $settings);
        }, 3);
    }

    private function validate(array $settings): void
    {
        foreach (self::DEFAULTS as $field => $default) {
            $value = $settings[$field] ?? $default;
            if ($value !== null && ! is_array($value)) {
                throw ValidationException::withMessages([$field => 'La selección no es válida.']);
            }
        }

        $indicators = implode(',', array_column(FinancialIndicator::cases(), 'value'));
        Validator::make(['settings' => $settings], [
            'settings' => 'array:'.implode(',', array_keys(self::DEFAULTS)),
            'settings.targets' => 'present|array:'.$indicators,
            'settings.targets.*' => 'required|array:direction,value',
            'settings.targets.*.direction' => 'required|string|in:min,max',
            'settings.targets.*.value' => 'required|integer:strict',
            'settings.fixed_category_ids' => 'present|list',
            'settings.fixed_recurrence_ids' => 'present|list',
            'settings.liquid_account_ids' => 'present|nullable|list',
            'settings.fixed_category_ids.*' => 'required|integer:strict|min:1|distinct',
            'settings.fixed_recurrence_ids.*' => 'required|integer:strict|min:1|distinct',
            'settings.liquid_account_ids.*' => 'required|integer:strict|min:1|distinct',
        ])->validate();

        foreach ($settings['targets'] as $key => $target) {
            if (! FinancialIndicator::from($key)->validTarget($target['value'])) {
                throw ValidationException::withMessages(['targets.'.$key => 'El objetivo está fuera del intervalo válido.']);
            }
        }
    }

    /** Las categorías archivadas y las series pausadas siguen clasificando el histórico. */
    private function resolve(Project $project, array $settings): array
    {
        $categories = $project->categories()->where('type', CategoryType::Expense);
        $recurrences = $project->recurrenceTemplates()->where('type', MovementType::Expense);
        $accounts = $project->financialAccounts()->whereNull('archived_at')
            ->whereIn('type', [FinancialAccountType::Checking, FinancialAccountType::Savings, FinancialAccountType::Cash]);

        return [
            'targets' => $settings['targets'],
            'fixed_category_ids' => $this->ids($categories, $settings['fixed_category_ids']),
            'fixed_recurrence_ids' => $this->ids($recurrences, $settings['fixed_recurrence_ids']),
            'liquid_account_ids' => $this->ids($accounts, $settings['liquid_account_ids']),
        ];
    }

    private function ids(HasMany $query, ?array $selection): array
    {
        if ($selection === []) {
            return [];
        }

        return $query->when($selection !== null, fn ($q) => $q->whereIn('id', $selection))
            ->orderBy('id')->pluck('id')->all();
    }
}
