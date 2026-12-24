<?php

namespace App\Enums;

enum IssueType: string
{
    case CLINIC_USE = 'clinic_use';
    case P3K_REFILL = 'p3k_refill';
    case UNIT_DISTRIBUTION = 'unit_distribution';
    case DAMAGED = 'damaged';
    case EXPIRED_DISPOSAL = 'expired_disposal';
    case RETURN_SUPPLIER = 'return_supplier';

    public function label(): string
    {
        return match ($this) {
            self::CLINIC_USE => 'Pemakaian Klinik',
            self::P3K_REFILL => 'Isi Ulang Kotak P3K',
            self::UNIT_DISTRIBUTION => 'Distribusi Unit',
            self::DAMAGED => 'Barang Rusak',
            self::EXPIRED_DISPOSAL => 'Buang Kadaluarsa',
            self::RETURN_SUPPLIER => 'Retur ke Supplier',
        };
    }

    public function allowsExpiredBatch(): bool
    {
        return match ($this) {
            self::EXPIRED_DISPOSAL, self::RETURN_SUPPLIER => true,
            default => false,
        };
    }
}
