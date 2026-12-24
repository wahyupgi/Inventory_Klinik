<?php

namespace App\Http\Requests\Master;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Unit|null $unit */
        $unit = $this->route('unit');

        return $unit !== null && ($this->user()?->can('update', $unit) ?? false);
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
        /** @var Unit $unit */
        $unit = $this->route('unit');

        return [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('units', 'code')->ignore($unit->id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'allow_decimal' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode satuan wajib diisi.',
            'code.regex' => 'Kode satuan hanya boleh berisi huruf kapital, angka, strip (-), atau garis bawah (_).',
            'code.unique' => 'Kode satuan sudah digunakan.',
            'name.required' => 'Nama satuan wajib diisi.',
        ];
    }
}
