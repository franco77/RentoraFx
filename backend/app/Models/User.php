<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'organization_id',
        'created_by',
        'email',
        'role',
        'phone',
        'legal_name',
        'tax_id',
        'billing_address',
        'billing_country',
        'electronic_address',
        'invoice_series',
        'avatar_data_url',
        'status',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'token_version',
        'created_by',
        'legal_name',
        'tax_id',
        'billing_address',
        'billing_country',
        'electronic_address',
        'invoice_series',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_last_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'tax_id' => 'encrypted',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    /**
     * Inquilinos que puede ver cada rol. Un propietario solo alcanza a quienes
     * tienen contrato en sus inmuebles o a quienes dio de alta.
     */
    public function scopeTenantsVisibleTo(Builder $query, User $viewer): Builder
    {
        return $query
            ->where('organization_id', $viewer->organization_id)
            ->where('role', 'tenant')
            ->when($viewer->role === 'owner', fn (Builder $tenants) => $tenants->where(fn (Builder $nested) => $nested
                ->where('created_by', $viewer->id)
                ->orWhereHas('leases.property', fn (Builder $property) => $property->where('owner_id', $viewer->id))))
            ->when($viewer->role === 'tenant', fn (Builder $tenants) => $tenants->whereKey($viewer->id));
    }

    /** Invalida todas las sesiones abiertas de la cuenta. */
    public function revokeSessions(): void
    {
        $this->forceFill(['token_version' => (int) $this->token_version + 1])->save();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function recoveryCodesLeft(): int
    {
        return count($this->two_factor_recovery_codes ?? []);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function ownedProperties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class, 'tenant_id');
    }

    public function tenantProfile(): HasOne
    {
        return $this->hasOne(TenantProfile::class);
    }
}
