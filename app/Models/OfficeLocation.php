<?php

namespace App\Models;

use Database\Factories\OfficeLocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'address',
    'latitude',
    'longitude',
    'radius_meters',
    'is_active',
])]
class OfficeLocation extends Model
{
    /** @use HasFactory<OfficeLocationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'radius_meters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'default_office_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function secondaryUsers(): HasMany
    {
        return $this->hasMany(User::class, 'secondary_office_id');
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'office_id');
    }

    /**
     * @param  Builder<OfficeLocation>  $query
     * @return Builder<OfficeLocation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
