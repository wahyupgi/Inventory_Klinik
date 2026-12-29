<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateClinicUserCommand extends Command
{
    protected $signature = 'clinic:create-user
        {--name= : Nama lengkap pengguna}
        {--username= : Username unik untuk login}
        {--email= : Alamat email (opsional)}
        {--password= : Password pengguna (minimal 8 karakter)}
        {--role=perawat : Role Spatie (default: perawat)}
        {--job-title=Perawat Klinik : Jabatan pengguna}';

    protected $description = 'Membuat akun pengguna klinik secara aman dengan username, role, dan pencatatan audit trail';

    public function handle(AuditLogger $auditLogger): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Nama lengkap pengguna'));
        $emailOption = $this->option('email');
        $email = $emailOption !== null && trim((string) $emailOption) !== '' ? trim((string) $emailOption) : null;

        $usernameOption = $this->option('username');
        if ($usernameOption !== null && trim((string) $usernameOption) !== '') {
            $username = Str::lower(trim((string) $usernameOption));
        } elseif ($email !== null) {
            $derived = Str::lower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', Str::before($email, '@')));
            $username = strlen($derived) >= 3 ? $derived : (string) $this->ask('Username untuk login');
        } else {
            $username = Str::lower(trim((string) $this->ask('Username untuk login')));
        }

        $password = (string) ($this->option('password') ?: $this->secret('Password (minimal 8 karakter)'));
        $roleName = (string) ($this->option('role') ?: 'perawat');
        $jobTitle = (string) ($this->option('job-title') ?: 'Perawat Klinik');

        $validator = Validator::make([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'role' => $roleName,
            'job_title' => $jobTitle,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()],
            'role' => ['required', 'string', 'exists:roles,name'],
            'job_title' => ['required', 'string', 'max:100'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'username.regex' => 'Username hanya boleh huruf kecil, angka, titik (.), garis bawah (_), atau strip (-).',
            'username.unique' => 'Username sudah terdaftar.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.min' => 'Password minimal 8 karakter.',
            'role.exists' => 'Role tidak ditemukan. Pastikan RolePermissionSeeder sudah dijalankan.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::query()->where('name', $roleName)->firstOrFail();

        $user = User::query()->create([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'job_title' => $jobTitle,
            'is_active' => true,
            'preferences' => ['theme' => 'light', 'sidebar_collapsed' => false],
        ]);

        $user->assignRole($role);

        $auditLogger->log(
            event: 'user.created',
            auditable: $user,
            newValues: [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'job_title' => $user->job_title,
                'role' => $role->name,
                'is_active' => $user->is_active,
            ],
            reason: 'Created via clinic:create-user CLI command',
        );

        $this->info("Akun klinik berhasil dibuat: {$user->username} (role: {$role->name}).");

        return self::SUCCESS;
    }
}
