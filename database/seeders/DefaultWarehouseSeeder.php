<?php

namespace Database\Seeders;

use App\Models\StorageLocation;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class DefaultWarehouseSeeder extends Seeder
{
    public function run(): void
    {
        $warehouse = Warehouse::query()->firstOrCreate(
            ['code' => 'GDG-KLINIK'],
            [
                'name' => 'Gudang Utama Klinik Pabrik',
                'address' => 'Klinik Internal Pabrik',
                'is_default' => true,
                'is_active' => true,
            ]
        );

        $locations = [
            [
                'code' => 'RAK-OBAT',
                'name' => 'Rak Obat-obatan',
                'zone_type' => 'medicine',
                'description' => 'Penyimpanan obat bebas, bebas terbatas, dan obat keras.',
            ],
            [
                'code' => 'RAK-BMHP',
                'name' => 'Rak BMHP',
                'zone_type' => 'bmhp',
                'description' => 'Penyimpanan bahan medis habis pakai.',
            ],
            [
                'code' => 'RAK-ALKES',
                'name' => 'Rak Alat Kesehatan',
                'zone_type' => 'equipment',
                'description' => 'Penyimpanan alat kesehatan dan instrumen klinik.',
            ],
            [
                'code' => 'LEMARI-DINGIN',
                'name' => 'Lemari Pendingin',
                'zone_type' => 'cold_chain',
                'description' => 'Penyimpanan suhu dingin (2–8°C).',
            ],
            [
                'code' => 'KARANTINA-EXPIRED',
                'name' => 'Area Karantina / Expired',
                'zone_type' => 'quarantine',
                'description' => 'Area terpisah untuk barang kedaluwarsa atau rusak.',
            ],
        ];

        foreach ($locations as $location) {
            StorageLocation::query()->firstOrCreate(
                [
                    'warehouse_id' => $warehouse->id,
                    'code' => $location['code'],
                ],
                [
                    'name' => $location['name'],
                    'zone_type' => $location['zone_type'],
                    'description' => $location['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
