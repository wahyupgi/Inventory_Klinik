<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PurgeHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cutoff_date' => ['required', 'date', 'before_or_equal:today'],
            'include_transactions' => ['required', 'boolean'],
            'include_logs' => ['required', 'boolean'],
            'backup_confirmed' => ['accepted'],
            'current_password' => ['required', 'current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cutoff_date.required' => 'Batas tanggal pembersihan wajib dipilih.',
            'cutoff_date.date' => 'Format batas tanggal tidak valid.',
            'cutoff_date.before_or_equal' => 'Batas tanggal tidak boleh melebihi hari ini.',
            'backup_confirmed.accepted' => 'Harap centang konfirmasi bahwa backup laporan (PDF/Excel) sudah diunduh.',
            'current_password.required' => 'Password akun saat ini wajib diisi untuk konfirmasi pembersihan.',
            'current_password.current_password' => 'Password yang Anda masukkan tidak sesuai.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->boolean('include_transactions') && ! $this->boolean('include_logs')) {
                $validator->errors()->add(
                    'include_transactions',
                    'Pilih minimal satu jenis data yang ingin dibersihkan (Riwayat Transaksi atau Log Aktivitas).'
                );
            }
        });
    }
}
