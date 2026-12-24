<?php

namespace App\Enums;

enum ItemType: string
{
    case MEDICINE = 'medicine';
    case BMHP = 'bmhp';
    case EQUIPMENT = 'equipment';

    public function label(): string
    {
        return match ($this) {
            self::MEDICINE => 'Obat-obatan',
            self::BMHP => 'BMHP',
            self::EQUIPMENT => 'Alat Kesehatan',
        };
    }
}
