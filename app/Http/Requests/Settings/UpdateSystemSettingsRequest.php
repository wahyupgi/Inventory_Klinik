<?php

namespace App\Http\Requests\Settings;

use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', SystemSetting::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $uppercaseFields = [
            'currency',
            'prefix_goods_receipt',
            'prefix_goods_issue',
            'prefix_stock_opname',
            'prefix_purchase_request',
        ];

        $merged = [];
        foreach ($uppercaseFields as $field) {
            if ($this->has($field)) {
                $merged[$field] = strtoupper(trim((string) $this->input($field)));
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'clinic_name' => ['required', 'string', 'max:150'],
            'clinic_timezone' => ['sometimes', 'string', 'timezone'],
            'expiry_critical_days' => ['required', 'integer', 'min:1', 'max:365'],
            'expiry_warning_days' => ['required', 'integer', 'gt:expiry_critical_days', 'max:730'],
            'expiry_notice_days' => ['sometimes', 'integer', 'gt:expiry_warning_days', 'max:1095'],
            'dead_stock_days' => ['sometimes', 'integer', 'min:7', 'max:1095'],
            'unit_cost_optional' => ['sometimes', 'boolean'],
            'currency' => ['sometimes', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'prefix_goods_receipt' => ['sometimes', 'string', 'regex:/^[A-Z0-9]{2,10}$/'],
            'prefix_goods_issue' => ['sometimes', 'string', 'regex:/^[A-Z0-9]{2,10}$/'],
            'prefix_stock_opname' => ['sometimes', 'string', 'regex:/^[A-Z0-9]{2,10}$/'],
            'prefix_purchase_request' => ['sometimes', 'string', 'regex:/^[A-Z0-9]{2,10}$/'],
            'p3k_check_interval_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'clinic_name.required' => 'Nama klinik wajib diisi.',
            'clinic_timezone.timezone' => 'Zona waktu tidak valid.',
            'expiry_warning_days.gt' => 'Ambang peringatan utama harus lebih besar dari ambang kritis.',
            'expiry_notice_days.gt' => 'Ambang pemantauan awal harus lebih besar dari ambang peringatan utama.',
            'currency.regex' => 'Kode mata uang harus 3 huruf kapital (contoh: IDR).',
            'prefix_goods_receipt.regex' => 'Prefix GR harus 2-10 huruf kapital/angka.',
            'prefix_goods_issue.regex' => 'Prefix GI harus 2-10 huruf kapital/angka.',
            'prefix_stock_opname.regex' => 'Prefix SO harus 2-10 huruf kapital/angka.',
            'prefix_purchase_request.regex' => 'Prefix PR harus 2-10 huruf kapital/angka.',
        ];
    }
}
