<?php

namespace App\Http\Requests\Master;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        return $warehouse !== null && ($this->user()?->can('update', $warehouse) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama gudang wajib diisi.',
        ];
    }
}
