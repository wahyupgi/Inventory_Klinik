<?php

namespace App\Http\Requests\FirstAid;

use Illuminate\Foundation\Http\FormRequest;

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
