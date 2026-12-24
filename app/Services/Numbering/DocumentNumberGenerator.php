<?php

namespace App\Services\Numbering;

use App\Models\DocumentSequence;
use App\Models\SystemSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class DocumentNumberGenerator
{
    public function next(string $settingKey, string $defaultPrefix, ?CarbonInterface $date = null): string
    {
        $prefix = strtoupper(trim((string) SystemSetting::getValue($settingKey, $defaultPrefix)));
        $periodKey = ($date ?? now())->format('Ym');

        return DB::transaction(function () use ($prefix, $periodKey): string {
            $sequence = DocumentSequence::query()
                ->where('prefix', $prefix)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                DocumentSequence::query()->insertOrIgnore([
                    'prefix' => $prefix,
                    'period_key' => $periodKey,
                    'last_number' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $sequence = DocumentSequence::query()
                    ->where('prefix', $prefix)
                    ->where('period_key', $periodKey)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $nextNumber = $sequence->last_number + 1;
            $sequence->forceFill(['last_number' => $nextNumber])->save();

            return sprintf('%s-%s-%04d', $prefix, $periodKey, $nextNumber);
        });
    }
}
