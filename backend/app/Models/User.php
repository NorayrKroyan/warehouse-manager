<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'company_id',
        'business_customer_id',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'status',
        'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Legacy/default company retained for compatibility with existing data. */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Legacy/default customer retained for compatibility with existing data. */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(BusinessCustomer::class, 'business_customer_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUserMembership::class);
    }

    public function driverLocations(): HasMany
    {
        return $this->hasMany(StockLocation::class)->where('type', 'driver');
    }

    /** Legacy relation used by older code and old API responses. */
    public function driverLocation(): HasOne
    {
        return $this->hasOne(StockLocation::class)->where('type', 'driver');
    }

    public function membershipFor(int $companyId): ?CompanyUserMembership
    {
        if ($this->relationLoaded('memberships')) {
            return $this->memberships->firstWhere('company_id', $companyId);
        }

        return $this->memberships()->where('company_id', $companyId)->first();
    }

    public function roleForCompany(int $companyId): ?string
    {
        return $this->isSuperAdmin() ? 'super_admin' : $this->membershipFor($companyId)?->role;
    }

    public function customerIdForCompany(int $companyId): ?int
    {
        return $this->membershipFor($companyId)?->business_customer_id;
    }

    public function driverLocationFor(int $companyId): ?StockLocation
    {
        return $this->driverLocations()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->first();
    }

    public function firstActiveCompanyId(): ?int
    {
        return $this->memberships()
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'active'))
            ->orderBy('company_id')
            ->value('company_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
