<?php

namespace App\Http\Requests\Settings;

use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama bagian/departemen wajib diisi.',
            'name.max' => 'Nama bagian/departemen maksimal 120 karakter.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $name = trim((string) $this->input('name', ''));
            if ($name === '') {
                return;
            }

            /** @var Department|null $current */
            $current = $this->route('department');

            $query = Department::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);

            if ($current instanceof Department) {
                $query->where('id', '!=', $current->id);
            }

            if ($query->exists()) {
                $validator->errors()->add('name', 'Nama bagian/departemen sudah ada.');
            }
        });
    }
}
