<?php

declare(strict_types=1);

namespace App\Actions\Movements;

use Carbon\CarbonImmutable;

final readonly class PersonalMovementItem
{
    public function __construct(
        public int $id,
        public int $revision,
        public ?string $name,
        public array $payload,
        public CarbonImmutable $updatedAt,
    ) {}

    public static function fromRow(object $row): self
    {
        return new self(
            $row->id, $row->revision, $row->name ?? null,
            json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR),
            CarbonImmutable::parse($row->updated_at),
        );
    }
}
