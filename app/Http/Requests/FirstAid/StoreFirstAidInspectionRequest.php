<?php

namespace App\Http\Requests\FirstAid;

use Illuminate\Foundation\Http\FormRequest;

class StoreFirstAidInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('first_aid_kits.inspect') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'inspected_at' => ['required', 'date'],
            'box_condition' => ['nullable', 'string', 'in:good,needs_refill,damaged'],
            'seal_intact' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.standard_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.actual_qty' => ['required', 'numeric', 'min:0'],
            'items.*.expired_or_damaged_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.nearest_expiry_date' => ['nullable', 'date'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inspected_at.required' => 'Tanggal cek rutin wajib diisi.',
            'items.required' => 'Daftar barang pengecekan wajib diisi.',
            'items.min' => 'Minimal satu barang harus dicek.',
            'items.*.actual_qty.required' => 'Jumlah aktual wajib diisi.',
            'items.*.actual_qty.min' => 'Jumlah aktual tidak boleh negatif.',
        ];
    }
}
