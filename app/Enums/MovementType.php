<?php

namespace App\Enums;

enum MovementType: string
{
    case RECEIPT = 'receipt';
    case ISSUE = 'issue';
    case OPNAME_ADJ = 'opname_adj';
    case RETURN_IN = 'return_in';
    case RETURN_OUT = 'return_out';
    case REVERSAL = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::RECEIPT => 'Barang Masuk',
            self::ISSUE => 'Barang Keluar',
            self::OPNAME_ADJ => 'Penyesuaian Opname',
            self::RETURN_IN => 'Retur Masuk',
            self::RETURN_OUT => 'Retur Keluar',
            self::REVERSAL => 'Pembatalan (Reversal)',
        };
    }
}
