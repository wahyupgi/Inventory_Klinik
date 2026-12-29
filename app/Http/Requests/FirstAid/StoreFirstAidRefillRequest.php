<?php

namespace App\Http\Requests\FirstAid;

use App\Enums\ItemType;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFirstAidRefillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('first_aid_kits.refill') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'refilled_at' => ['required', 'date'],
            'inspection_id' => ['nullable', 'integer', 'exists:first_aid_kit_inspections,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.input_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rawItems = $this->input('items', []);
                if (! is_array($rawItems) || $rawItems === []) {
                    return;
                }

                $itemIds = collect($rawItems)
                    ->pluck('item_id')
                    ->filter(fn ($id) => is_numeric($id))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if ($itemIds === []) {
                    return;
                }

                $clinicSupplyIds = Item::query()
                    ->whereIn('id', $itemIds)
                    ->where('item_type', ItemType::CLINIC_SUPPLY->value)
                    ->pluck('id')
                    ->all();

                foreach ($rawItems as $index => $line) {
                    if (is_array($line) && isset($line['item_id']) && in_array((int) $line['item_id'], $clinicSupplyIds, true)) {
                        $validator->errors()->add(
                            "items.{$index}.item_id",
                            'Barang Klinik tidak dapat dimasukkan ke Kotak P3K.'
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'refilled_at.required' => 'Tanggal isi ulang wajib diisi.',
            'items.required' => 'Minimal satu barang isi ulang wajib diisi.',
            'items.min' => 'Minimal satu barang isi ulang wajib diisi.',
            'items.*.item_id.required' => 'Barang wajib dipilih.',
            'items.*.qty.gt' => 'Jumlah isi ulang harus lebih besar dari nol.',
        ];
    }
}
