<?php

namespace App\Http\Requests\FirstAid;

use App\Models\FirstAidKit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFirstAidKitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('first_aid_kits.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var FirstAidKit|null $kit */
        $kit = $this->route('firstAidKit');

        return [
            'code' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('first_aid_kits', 'code')->ignore($kit?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'location' => ['required', 'string', 'max:150'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'kit_type' => ['nullable', 'string', 'max:30'],
            'check_interval_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => ['sometimes', 'array'],
            'items.*.item_id' => ['required', 'integer', 'distinct', 'exists:items,id'],
            'items.*.standard_qty' => ['required', 'numeric', 'gt:0'],
            'items.*.current_qty' => ['nullable', 'numeric', 'min:0'],
            'items.*.nearest_expiry_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kotak P3K wajib diisi.',
            'location.required' => 'Lokasi area pabrik wajib diisi.',
            'items.*.item_id.required' => 'Barang wajib dipilih.',
            'items.*.item_id.distinct' => 'Barang tidak boleh duplikat dalam satu kotak P3K.',
            'items.*.standard_qty.gt' => 'Jumlah standar harus lebih besar dari nol.',
            'items.*.current_qty.min' => 'Jumlah saat ini tidak boleh negatif.',
        ];
    }
}
