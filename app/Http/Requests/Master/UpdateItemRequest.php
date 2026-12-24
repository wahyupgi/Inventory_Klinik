<?php

namespace App\Http\Requests\Master;

use App\Enums\ItemType;
use App\Models\Item;
use App\Models\ItemCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Item|null $item */
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }

    protected function prepareForValidation(): void
    {
        /** @var Item|null $item */
        $item = $this->route('item');
        $barcode = $this->input('barcode');
        $itemType = $this->input('item_type');
        $categoryId = $this->input('category_id');

        if (($itemType === null || trim((string) $itemType) === '') && $categoryId) {
            $category = ItemCategory::query()->find((int) $categoryId);
            if ($category) {
                $itemType = $category->item_type->value;
            }
        }

        $sku = strtoupper(trim((string) $this->input('sku', '')));
        if ($sku === '' && $item !== null) {
            $sku = $item->sku;
        }

        $merged = [
            'sku' => $sku,
            'barcode' => ($barcode !== null && trim((string) $barcode) !== '') ? trim((string) $barcode) : null,
            'item_type' => $itemType ?: ($item?->item_type?->value),
        ];

        if (! $this->has('track_batch') && $item !== null) {
            $merged['track_batch'] = $item->batches()->exists()
                ? $item->track_batch
                : $this->boolean('track_expiry');
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Item $item */
        $item = $this->route('item');

        return [
            'sku' => [
                'required',
                'string',
                'max:60',
                'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('items', 'sku')->ignore($item->id),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('items', 'barcode')->ignore($item->id),
            ],
            'name' => ['required', 'string', 'max:200'],
            'generic_name' => ['nullable', 'string', 'max:200'],
            'category_id' => ['required', 'integer', 'exists:item_categories,id'],
            'base_unit_id' => ['required', 'integer', 'exists:units,id'],
            'item_type' => ['required', Rule::enum(ItemType::class)],
            'track_batch' => ['sometimes', 'boolean'],
            'track_expiry' => ['sometimes', 'boolean'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'max_stock' => ['nullable', 'numeric', 'gte:min_stock'],
            'storage_requirement' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'unit_conversions' => ['sometimes', 'array'],
            'unit_conversions.*.from_unit_id' => [
                'required',
                'integer',
                'distinct',
                'exists:units,id',
                'different:base_unit_id',
            ],
            'unit_conversions.*.conversion_factor' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $categoryId = $this->input('category_id');
                if (! $categoryId) {
                    return;
                }

                $category = ItemCategory::query()->find($categoryId);
                if ($category && $category->item_type->value !== (string) $this->input('item_type')) {
                    $validator->errors()->add('category_id', 'Kategori harus sesuai dengan tipe barang yang dipilih.');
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
            'sku.required' => 'SKU wajib diisi.',
            'sku.regex' => 'SKU hanya boleh berisi huruf kapital, angka, strip (-), atau garis bawah (_).',
            'sku.unique' => 'SKU sudah digunakan.',
            'barcode.unique' => 'Barcode sudah digunakan barang lain.',
            'name.required' => 'Nama barang wajib diisi.',
            'category_id.required' => 'Kategori wajib dipilih.',
            'base_unit_id.required' => 'Satuan dasar wajib dipilih.',
            'item_type.required' => 'Tipe barang wajib dipilih.',
            'min_stock.required' => 'Stok minimum wajib diisi.',
            'max_stock.gte' => 'Stok maksimum harus lebih besar atau sama dengan stok minimum.',
            'unit_conversions.*.from_unit_id.distinct' => 'Satuan konversi tidak boleh duplikat.',
            'unit_conversions.*.from_unit_id.different' => 'Satuan konversi tidak boleh sama dengan satuan dasar.',
            'unit_conversions.*.conversion_factor.gt' => 'Faktor konversi harus lebih besar dari nol.',
        ];
    }
}
