<?php

declare(strict_types=1);

namespace App\Enums;

enum PersonalMovementKind: string
{
    case Favorite = 'movement_favorites';
    case Draft = 'movement_drafts';
    case Filter = 'saved_movement_filters';

    public function manageAbility(): string
    {
        return match ($this) {
            self::Favorite => 'manageMovementFavorites',
            self::Draft => 'manageMovementDrafts',
            self::Filter => 'manageMovementFilters',
        };
    }
}
