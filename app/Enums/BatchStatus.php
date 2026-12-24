<?php

namespace App\Enums;

enum BatchStatus: string
{
    case ACTIVE = 'active';
    case DEPLETED = 'depleted';
    case EXPIRED = 'expired';
    case QUARANTINED = 'quarantined';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Aktif',
            self::DEPLETED => 'Habis',
            self::EXPIRED => 'Kedaluwarsa',
            self::QUARANTINED => 'Karantina',
        };
    }
}
