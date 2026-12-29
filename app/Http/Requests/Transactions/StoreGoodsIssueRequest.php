<?php

namespace App\Http\Requests\Transactions;

use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\GoodsIssue;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGoodsIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', GoodsIssue::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'issue_date' => ['required', 'date'],
            'issue_type' => ['required', Rule::enum(IssueType::class)],
            'first_aid_kit_id' => ['nullable', 'integer', 'exists:first_aid_kits,id'],
            'recipient_unit' => ['nullable', 'string', 'max:150'],
            'reference_code' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'post_now' => ['sometimes', 'boolean'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.batch_id' => ['nullable', 'integer', 'exists:item_batches,id'],
            'items.*.input_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.input_qty' => ['required', 'numeric', 'gt:0'],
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
            'issue_date.required' => 'Tanggal pengeluaran wajib diisi.',
            'issue_type.required' => 'Jenis pengeluaran wajib dipilih.',
            'items.required' => 'Minimal satu barang wajib ditambahkan.',
            'items.min' => 'Minimal satu barang wajib ditambahkan.',
            'items.*.item_id.required' => 'Barang wajib dipilih.',
            'items.*.input_unit_id.required' => 'Satuan wajib dipilih.',
            'items.*.input_qty.gt' => 'Jumlah harus lebih besar dari nol.',
        ];
    }
}
