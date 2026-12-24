<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'group' => 'clinic',
                'key' => 'clinic_name',
                'value' => 'Klinik Pabrik',
                'type' => 'string',
                'description' => 'Nama klinik yang tampil pada aplikasi dan header laporan.',
            ],
            [
                'group' => 'clinic',
                'key' => 'clinic_timezone',
                'value' => 'Asia/Jakarta',
                'type' => 'string',
                'description' => 'Zona waktu operasional klinik.',
            ],
            [
                'group' => 'inventory',
                'key' => 'expiry_critical_days',
                'value' => '30',
                'type' => 'int',
                'description' => 'Batas hari peringatan kedaluwarsa tingkat kritis.',
            ],
            [
                'group' => 'inventory',
                'key' => 'expiry_warning_days',
                'value' => '60',
                'type' => 'int',
                'description' => 'Batas hari peringatan utama mendekati kedaluwarsa.',
            ],
            [
                'group' => 'inventory',
                'key' => 'expiry_notice_days',
                'value' => '90',
                'type' => 'int',
                'description' => 'Batas hari pemantauan awal kedaluwarsa.',
            ],
            [
                'group' => 'inventory',
                'key' => 'dead_stock_days',
                'value' => '90',
                'type' => 'int',
                'description' => 'Ambang jumlah hari tanpa pengeluaran untuk klasifikasi dead stock.',
            ],
            [
                'group' => 'inventory',
                'key' => 'unit_cost_optional',
                'value' => 'true',
                'type' => 'bool',
                'description' => 'Mengizinkan harga satuan dikosongkan pada Goods Receipt.',
            ],
            [
                'group' => 'inventory',
                'key' => 'currency',
                'value' => 'IDR',
                'type' => 'string',
                'description' => 'Mata uang default untuk laporan nilai stok.',
            ],
            [
                'group' => 'numbering',
                'key' => 'prefix_goods_receipt',
                'value' => 'GR',
                'type' => 'string',
                'description' => 'Prefix nomor dokumen barang masuk.',
            ],
            [
                'group' => 'numbering',
                'key' => 'prefix_goods_issue',
                'value' => 'GI',
                'type' => 'string',
                'description' => 'Prefix nomor dokumen barang keluar.',
            ],
            [
                'group' => 'numbering',
                'key' => 'prefix_stock_opname',
                'value' => 'SO',
                'type' => 'string',
                'description' => 'Prefix nomor dokumen stock opname.',
            ],
            [
                'group' => 'numbering',
                'key' => 'prefix_purchase_request',
                'value' => 'PR',
                'type' => 'string',
                'description' => 'Prefix nomor dokumen purchase request.',
            ],
            [
                'group' => 'p3k',
                'key' => 'p3k_check_interval_days',
                'value' => '30',
                'type' => 'int',
                'description' => 'Interval default pengecekan rutin Kotak P3K pabrik (dalam hari).',
            ],
        ];

        foreach ($settings as $setting) {
            SystemSetting::query()->firstOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
