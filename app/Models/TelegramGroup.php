<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'telegram_chat_id',
    'telegram_message_thread_id',
    'is_active',
])]
class TelegramGroup extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<TelegramGroupDivision, $this>
     */
    public function divisions(): HasMany
    {
        return $this->hasMany(TelegramGroupDivision::class)->orderBy('division');
    }

    /**
     * @param  Builder<TelegramGroup>  $query
     * @return Builder<TelegramGroup>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return list<string>
     */
    public function divisionNames(): array
    {
        return $this->divisions->pluck('division')->values()->all();
    }

    /**
     * Replace all mapped divisions for this group with normalized unique division entries.
     *
     * @param  array<int, string>  $divisions
     */
    public function syncDivisions(array $divisions): void
    {
        $normalized = [];

        foreach ($divisions as $division) {
            $clean = trim((string) $division);
            if ($clean === '') {
                continue;
            }
            $key = Str::lower($clean);
            if (! isset($normalized[$key])) {
                $normalized[$key] = $clean;
            }
        }

        $this->divisions()->delete();

        $now = now();
        $rows = [];
        foreach ($normalized as $key => $label) {
            $rows[] = [
                'telegram_group_id' => $this->id,
                'division' => $label,
                'division_key' => $key,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            TelegramGroupDivision::query()->insert($rows);
        }
    }

    public static function findActiveForDivision(?string $division): ?self
    {
        $key = Str::lower(trim((string) $division));

        if ($key === '') {
            return null;
        }

        return self::query()
            ->active()
            ->whereHas('divisions', fn (Builder $query): Builder => $query->where('division_key', $key))
            ->first();
    }
}
