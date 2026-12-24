<?php

namespace App\Services\Inventory;

use App\Models\Item;
use App\Models\ItemUnitConversion;
use App\Models\Unit;
use Illuminate\Validation\ValidationException;

class UnitConversionService
{
    public function resolveFactor(Item $item, int $inputUnitId): string
    {
        if ($inputUnitId === (int) $item->base_unit_id) {
            return '1.0000';
        }

        $conversion = ItemUnitConversion::query()
            ->where('item_id', $item->id)
            ->where('from_unit_id', $inputUnitId)
            ->where('to_unit_id', $item->base_unit_id)
            ->where('is_active', true)
            ->first();

        if (! $conversion) {
            throw ValidationException::withMessages([
                'input_unit_id' => 'Konversi satuan untuk barang ini tidak ditemukan atau tidak aktif.',
            ]);
        }

        return number_format((float) $conversion->conversion_factor, 4, '.', '');
    }

    /**
     * Convert an input quantity to the item's base unit quantity using bcmath precision.
     *
     * @return array{conversion_factor: string, base_qty: string}
     */
    public function toBaseQty(Item $item, Unit $inputUnit, string|int|float $inputQty): array
    {
        if (! is_numeric($inputQty)) {
            throw ValidationException::withMessages([
                'input_qty' => 'Kuantitas harus berupa angka yang valid.',
            ]);
        }

        $normalizedQty = number_format((float) $inputQty, 4, '.', '');

        if (bccomp($normalizedQty, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages([
                'input_qty' => 'Kuantitas harus lebih besar dari nol.',
            ]);
        }

        if (! $inputUnit->allow_decimal) {
            $integerPart = bcadd($normalizedQty, '0', 0);
            if (bccomp($normalizedQty, $integerPart, 4) !== 0) {
                throw ValidationException::withMessages([
                    'input_qty' => "Satuan {$inputUnit->code} tidak mengizinkan angka desimal.",
                ]);
            }
        }

        $factor = $this->resolveFactor($item, (int) $inputUnit->id);
        $baseQty = bcmul($normalizedQty, $factor, 4);

        return [
            'conversion_factor' => $factor,
            'base_qty' => $baseQty,
        ];
    }
}
