<?php

namespace App\Http\Requests\Master;

use App\Models\StorageLocation;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStorageLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageLocations', Warehouse::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var StorageLocation $location */
        $location = $this->route('location');

        return [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('storage_locations', 'code')
                    ->where('warehouse_id', $this->input('warehouse_id'))
                    ->ignore($location->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'zone_type' => ['nullable', 'string', Rule::in(['medicine', 'bmhp', 'equipment', 'clinic_supply', 'cold_chain', 'quarantine', 'general'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode rak/lokasi wajib diisi.',
            'code.regex' => 'Kode lokasi hanya boleh berisi huruf kapital, angka, strip (-), atau garis bawah (_).',
            'code.unique' => 'Kode lokasi sudah digunakan di gudang ini.',
            'name.required' => 'Nama lokasi wajib diisi.',
        ];
    }
}
