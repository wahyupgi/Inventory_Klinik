<?php

namespace App\Http\Requests\Master;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ItemCategory::class) ?? false;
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
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', 'unique:item_categories,code'],
            'name' => ['required', 'string', 'max:150'],
            'item_type' => ['required', Rule::enum(ItemType::class)],
            'parent_id' => ['nullable', 'integer', 'exists:item_categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $parentId = $this->input('parent_id');
                if (! $parentId) {
                    return;
                }

                $parent = ItemCategory::query()->find($parentId);
                if ($parent && $parent->item_type->value !== (string) $this->input('item_type')) {
                    $validator->errors()->add('parent_id', 'Tipe barang kategori induk harus sama dengan tipe kategori ini.');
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
            'code.required' => 'Kode kategori wajib diisi.',
            'code.regex' => 'Kode kategori hanya boleh berisi huruf kapital, angka, strip (-), atau garis bawah (_).',
            'code.unique' => 'Kode kategori sudah digunakan.',
            'name.required' => 'Nama kategori wajib diisi.',
            'item_type.required' => 'Tipe barang wajib dipilih.',
        ];
    }
}
