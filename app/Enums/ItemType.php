<?php

namespace App\Enums;

enum ItemType: string
{
    case MEDICINE = 'medicine';
    case BMHP = 'bmhp';
    case EQUIPMENT = 'equipment';
    case CLINIC_SUPPLY = 'clinic_supply';

    public function label(): string
    {
        return match ($this) {
            self::MEDICINE => 'Obat-obatan',
            self::BMHP => 'BMHP',
            self::EQUIPMENT => 'Alat Kesehatan',
            self::CLINIC_SUPPLY => 'Barang Klinik',
        };
    }
}
