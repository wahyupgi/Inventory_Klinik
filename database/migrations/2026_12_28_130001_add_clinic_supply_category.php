<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORY_CODE = 'CAT-KLINIK';

    public function up(): void
    {
        if (
            Schema::hasTable('item_categories')
            && DB::table('item_categories')->where('code', self::CATEGORY_CODE)->doesntExist()
        ) {
            $now = now();

            DB::table('item_categories')->insert([
                'parent_id' => null,
                'code' => self::CATEGORY_CODE,
                'name' => 'Barang Klinik',
                'item_type' => 'clinic_supply',
                'description' => 'Perlengkapan dan barang penunjang operasional klinik (tisu, sabun, sprei bed, kantong sampah medis, ATK klinik, dll).',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Cache::forget('master.categories.active');
        Cache::forget('master.categories.parents');
    }

    public function down(): void
    {
        if (Schema::hasTable('item_categories')) {
            $category = DB::table('item_categories')
                ->where('code', self::CATEGORY_CODE)
                ->first(['id']);

            if ($category !== null) {
                $usedByItems = Schema::hasTable('items')
                    && DB::table('items')->where('category_id', $category->id)->exists();
                $usedByChildren = DB::table('item_categories')->where('parent_id', $category->id)->exists();

                if (! $usedByItems && ! $usedByChildren) {
                    DB::table('item_categories')->where('id', $category->id)->delete();
                }
            }
        }

        Cache::forget('master.categories.active');
        Cache::forget('master.categories.parents');
    }
};
