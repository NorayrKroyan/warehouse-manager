<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Company extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'registration_number',
        'email',
        'phone',
        'address',
        'status',
        'self_registered',
        'approved_at',
        'approved_by',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'self_registered' => 'boolean',
            'approved_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /** Legacy relation for old records. Use memberships/members for access. */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUserMembership::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user_memberships')
            ->withPivot(['role', 'status', 'business_customer_id'])
            ->withTimestamps();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(StockLocation::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(BusinessCustomer::class);
    }
}
