<?php

namespace App\Http\Requests\Clinic;

use App\Enums\ItemType;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePatientVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('patient_visits.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'visit_date' => ['required', 'date'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'employee_name' => ['required', 'string', 'max:150'],
            'employee_id_number' => ['nullable', 'string', 'max:60'],
            'department' => ['nullable', 'string', 'max:120'],
            'complaint' => ['required', 'string', 'max:2000'],
            'treatment_notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['sometimes', 'array'],
            'items.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'items.*.input_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.dosage_notes' => ['nullable', 'string', 'max:150'],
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
                            'Barang Klinik tidak dapat diberikan melalui Kunjungan Pasien.'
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
            'visit_date.required' => 'Tanggal kunjungan wajib diisi.',
            'check_in_time.date_format' => 'Format jam masuk harus HH:MM (contoh: 08:30).',
            'check_out_time.date_format' => 'Format jam keluar harus HH:MM (contoh: 09:15).',
            'employee_name.required' => 'Nama karyawan wajib diisi.',
            'complaint.required' => 'Keluhan wajib diisi.',
            'items.*.item_id.required' => 'Obat/barang wajib dipilih.',
            'items.*.qty.gt' => 'Jumlah obat harus lebih besar dari nol.',
        ];
    }
}
