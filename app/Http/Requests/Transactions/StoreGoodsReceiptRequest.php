<?php

namespace App\Http\Requests\Transactions;

use App\Enums\ItemType;
use App\Models\GoodsReceipt;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreGoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', GoodsReceipt::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'source_name' => ['nullable', 'string', 'max:150'],
            'receipt_date' => ['required', 'date'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'post_now' => ['sometimes', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.input_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.input_qty' => ['required', 'numeric', 'gt:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:100'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.storage_location_id' => ['nullable', 'integer', 'exists:storage_locations,id'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rawItems = $this->input('items', []);
                if (! is_array($rawItems) || $rawItems === []) {
                    return;
                }

                $itemIds = collect($rawItems)
                    ->pluck('item_id')
                    ->filter(fn ($id) => is_numeric($id))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if ($itemIds === []) {
                    return;
                }

                $clinicSupplyIds = Item::query()
                    ->whereIn('id', $itemIds)
                    ->where('item_type', ItemType::CLINIC_SUPPLY->value)
                    ->pluck('id')
                    ->all();

                foreach ($rawItems as $index => $line) {
                    if (is_array($line) && isset($line['item_id']) && in_array((int) $line['item_id'], $clinicSupplyIds, true)) {
                        $validator->errors()->add(
                            "items.{$index}.item_id",
                            'Barang Klinik harus dicatat melalui menu Barang Klinik.'
                        );
                    }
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
            'supplier_id.required' => 'Supplier wajib dipilih.',
            'receipt_date.required' => 'Tanggal penerimaan wajib diisi.',
            'items.required' => 'Minimal satu barang wajib ditambahkan.',
            'items.min' => 'Minimal satu barang wajib ditambahkan.',
            'items.*.item_id.required' => 'Barang wajib dipilih.',
            'items.*.input_unit_id.required' => 'Satuan wajib dipilih.',
            'items.*.input_qty.gt' => 'Jumlah harus lebih besar dari nol.',
            'items.*.unit_cost.min' => 'Harga satuan tidak boleh negatif.',
            'attachment.mimes' => 'Lampiran hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ];
    }
}
