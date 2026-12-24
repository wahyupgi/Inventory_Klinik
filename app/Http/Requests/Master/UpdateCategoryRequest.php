<?php

namespace App\Http\Requests\Master;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ItemCategory|null $category */
        $category = $this->route('category');

        return $category !== null && ($this->user()?->can('update', $category) ?? false);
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
        /** @var ItemCategory $category */
        $category = $this->route('category');

        return [
            'code' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('item_categories', 'code')->ignore($category->id),
            ],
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
                /** @var ItemCategory $category */
                $category = $this->route('category');
                $parentId = $this->input('parent_id');

                if (! $parentId) {
                    return;
                }

                if ((int) $parentId === (int) $category->id) {
                    $validator->errors()->add('parent_id', 'Kategori tidak boleh menjadi induk dari dirinya sendiri.');

                    return;
                }

                // Walk ancestors to prevent circular hierarchy
                $ancestor = ItemCategory::query()->find($parentId);
                if (! $ancestor) {
                    return;
                }

                if ($ancestor->item_type->value !== (string) $this->input('item_type')) {
                    $validator->errors()->add('parent_id', 'Tipe barang kategori induk harus sama dengan tipe kategori ini.');
                }

                $visited = [$category->id];
                $current = $ancestor;
                while ($current !== null) {
                    if (in_array($current->id, $visited, true)) {
                        $validator->errors()->add('parent_id', 'Hierarki kategori tidak boleh melingkar (circular).');
                        break;
                    }
                    $visited[] = $current->id;
                    $current = $current->parent_id ? ItemCategory::query()->find($current->parent_id) : null;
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
