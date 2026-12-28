<?php

namespace Database\Seeders;

use App\Enums\ItemType;
use App\Models\ItemCategory;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class InitialMasterReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['code' => 'TAB', 'name' => 'Tablet', 'allow_decimal' => false],
            ['code' => 'KAP', 'name' => 'Kapsul', 'allow_decimal' => false],
            ['code' => 'BTL', 'name' => 'Botol', 'allow_decimal' => false],
            ['code' => 'AMP', 'name' => 'Ampul', 'allow_decimal' => false],
            ['code' => 'VIAL', 'name' => 'Vial', 'allow_decimal' => false],
            ['code' => 'TUBE', 'name' => 'Tube', 'allow_decimal' => false],
            ['code' => 'STRIP', 'name' => 'Strip', 'allow_decimal' => false],
            ['code' => 'BOX', 'name' => 'Box', 'allow_decimal' => false],
            ['code' => 'PCS', 'name' => 'Pcs', 'allow_decimal' => false],
            ['code' => 'PACK', 'name' => 'Pack', 'allow_decimal' => false],
            ['code' => 'ML', 'name' => 'Mililiter', 'allow_decimal' => true],
            ['code' => 'L', 'name' => 'Liter', 'allow_decimal' => true],
        ];

        foreach ($units as $unit) {
            Unit::query()->firstOrCreate(
                ['code' => $unit['code']],
                [
                    'name' => $unit['name'],
                    'allow_decimal' => $unit['allow_decimal'],
                    'is_active' => true,
                ]
            );
        }

        $categories = [
            [
                'code' => 'CAT-OBAT',
                'name' => 'Obat-obatan',
                'item_type' => ItemType::MEDICINE->value,
                'description' => 'Obat oral, topikal, injeksi, dan obat emergensi klinik.',
            ],
            [
                'code' => 'CAT-BMHP',
                'name' => 'BMHP',
                'item_type' => ItemType::BMHP->value,
                'description' => 'Bahan medis habis pakai seperti kassa, plester, spuit, dan handscoon.',
            ],
            [
                'code' => 'CAT-ALKES',
                'name' => 'Alat Kesehatan',
                'item_type' => ItemType::EQUIPMENT->value,
                'description' => 'Peralatan dan instrumen medis klinik.',
            ],
            [
                'code' => 'CAT-KLINIK',
                'name' => 'Barang Klinik',
                'item_type' => ItemType::CLINIC_SUPPLY->value,
                'description' => 'Perlengkapan dan barang penunjang operasional klinik (tisu, sabun, sprei bed, kantong sampah medis, ATK klinik, dll).',
            ],
        ];

        foreach ($categories as $category) {
            ItemCategory::query()->firstOrCreate(
                ['code' => $category['code']],
                [
                    'name' => $category['name'],
                    'item_type' => $category['item_type'],
                    'description' => $category['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
