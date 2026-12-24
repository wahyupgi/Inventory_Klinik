<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 60)->nullable()->unique()->after('name');
            $table->string('email')->nullable()->change();
        });

        $users = DB::table('users')->orderBy('id')->get();
        $usedUsernames = [];

        foreach ($users as $user) {
            $rawBase = '';
            if (! empty($user->email)) {
                $rawBase = (string) Str::before((string) $user->email, '@');
            }
            if ($rawBase === '' && ! empty($user->name)) {
                $rawBase = Str::slug((string) $user->name, '_');
            }

            $base = Str::lower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', $rawBase));
            if (strlen($base) < 3) {
                $base = 'user'.$user->id;
            }
            $base = substr($base, 0, 50);

            $candidate = $base;
            $suffix = 2;
            while (in_array($candidate, $usedUsernames, true)) {
                $candidate = substr($base, 0, 50).$suffix;
                $suffix++;
            }

            $usedUsernames[] = $candidate;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $candidate]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 60)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
