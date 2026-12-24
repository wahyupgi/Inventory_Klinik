<?php

namespace App\Enums;

enum OpnameStatus: string
{
    case DRAFT = 'draft';
    case COUNTING = 'counting';
    case REVIEWED = 'reviewed';
    case POSTED = 'posted';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::COUNTING => 'Penghitungan',
            self::REVIEWED => 'Ditinjau',
            self::POSTED => 'Terposting',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}
