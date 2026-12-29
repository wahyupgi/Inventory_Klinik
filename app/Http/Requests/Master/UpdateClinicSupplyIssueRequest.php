<?php

namespace App\Http\Requests\Master;

use App\Enums\IssueType;
use App\Enums\ItemType;
use App\Models\GoodsIssue;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateClinicSupplyIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var GoodsIssue|null $issue */
        $issue = $this->route('goodsIssue');

        return $issue !== null && ($this->user()?->can('update', $issue) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'issue_date' => ['required', 'date'],
            'issue_type' => [
                'required',
                Rule::in([
                    IssueType::CLINIC_USE->value,
                    IssueType::UNIT_DISTRIBUTION->value,
                    IssueType::DAMAGED->value,
                ]),
            ],
            'recipient_unit' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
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

                $validItems = Item::query()
                    ->whereIn('id', $itemIds)
                    ->get(['id', 'item_type', 'is_active'])
                    ->keyBy('id');

                foreach ($rawItems as $index => $line) {
                    if (! is_array($line) || ! isset($line['item_id']) || ! is_numeric($line['item_id'])) {
                        continue;
                    }

                    $item = $validItems->get((int) $line['item_id']);
                    if (! $item || ! $item->is_active || $item->item_type !== ItemType::CLINIC_SUPPLY) {
                        $validator->errors()->add(
                            "items.{$index}.item_id",
                            'Barang yang dipilih harus termasuk kategori Barang Klinik yang aktif.'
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
            'issue_date.required' => 'Tanggal barang keluar wajib diisi.',
            'issue_type.required' => 'Keperluan wajib dipilih.',
            'issue_type.in' => 'Keperluan barang keluar tidak valid.',
            'items.required' => 'Minimal satu barang wajib ditambahkan.',
            'items.min' => 'Minimal satu barang wajib ditambahkan.',
            'items.*.item_id.required' => 'Barang wajib dipilih.',
            'items.*.input_qty.required' => 'Jumlah wajib diisi.',
            'items.*.input_qty.gt' => 'Jumlah harus lebih besar dari nol.',
        ];
    }
}
