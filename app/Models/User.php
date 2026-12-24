<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'username',
    'email',
    'password',
    'phone',
    'job_title',
    'is_active',
    'preferences',
    'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'preferences' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (empty($user->username)) {
                $rawBase = ! empty($user->email)
                    ? (string) Str::before((string) $user->email, '@')
                    : Str::slug((string) $user->name, '_');

                $base = Str::lower((string) preg_replace('/[^a-zA-Z0-9._-]/', '', $rawBase));
                if (strlen($base) < 3) {
                    $base = 'user';
                }
                $base = substr($base, 0, 50);

                $candidate = $base;
                $suffix = 2;
                while (static::query()->where('username', $candidate)->exists()) {
                    $candidate = substr($base, 0, 50).$suffix;
                    $suffix++;
                }

                $user->username = $candidate;
            }
        });

        static::saving(function (User $user): void {
            if (is_string($user->username)) {
                $user->username = Str::lower(trim($user->username));
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'created_by');
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'created_by');
    }

    public function goodsIssues(): HasMany
    {
        return $this->hasMany(GoodsIssue::class, 'created_by');
    }

    public function stockOpnames(): HasMany
    {
        return $this->hasMany(StockOpname::class, 'created_by');
    }

    public function purchaseRequests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class, 'requested_by');
    }

    public function exportJobs(): HasMany
    {
        return $this->hasMany(ExportJob::class);
    }

    public function preferredTheme(): string
    {
        $theme = $this->preferences['theme'] ?? 'light';

        return in_array($theme, ['light', 'dark'], true) ? $theme : 'light';
    }

    public function authzCacheKey(): string
    {
        return "user.{$this->id}.authz";
    }

    /**
     * @return array{roles: array<int, string>, permissions: array<int, string>}
     */
    public function cachedAuthz(): array
    {
        return Cache::remember($this->authzCacheKey(), 300, fn (): array => [
            'roles' => $this->getRoleNames()->values()->all(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values()->all(),
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function cachedRoles(): array
    {
        return $this->cachedAuthz()['roles'];
    }

    /**
     * @return array<int, string>
     */
    public function cachedPermissions(): array
    {
        return $this->cachedAuthz()['permissions'];
    }

    public function clearAuthzCache(): void
    {
        Cache::forget($this->authzCacheKey());
    }
}
