<?php

declare(strict_types=1);

namespace App\Actions\Advances;

use App\Enums\AdvanceOperationKind;
use Carbon\CarbonImmutable;

final readonly class AdvancePosting
{
    /**
     * El importe de una aportación es su total, no solo el importe compensado.
     * Un pago posterior se enlaza mediante contributionId y no vuelve a repartir el total.
     *
     * @param  array<int,int>|null  $allocations  Adelanto => céntimos, o null para aplicar por antigüedad.
     */
    public function __construct(
        public AdvanceOperationKind $kind,
        public int $amountCents,
        public CarbonImmutable $date,
        public string $concept,
        public string $requestId,
        public ?array $allocations = null,
        public ?int $movementId = null,
        public ?int $contributionId = null,
        public ?CarbonImmutable $budgetMonth = null,
        public ?int $categoryId = null,
        public ?int $subcategoryId = null,
    ) {}
}
